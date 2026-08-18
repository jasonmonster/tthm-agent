<?php
/**
 * Spend tracking, budget alerts, and the over-budget cutoff.
 *
 * Cost is derived from the token counts already stored on every assistant
 * message, priced with rates from Settings. Nothing is called out to; this is
 * arithmetic over the messages table. That means the figures are the plugin's
 * own view of spend and will track, but not exactly equal, an Anthropic
 * invoice, which also covers anything else on the same key.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the money side: what has been spent, whether that is over a limit, and
 * who has already been told.
 */
class TTHM_Agent_Budget {

	/** Option recording the highest alert threshold already sent, per period. */
	const OPT_ALERTED = 'tthm_agent_budget_alerted';

	/**
	 * Sum token usage over a datetime range.
	 *
	 * Bounds are inclusive of the start and exclusive of the end, both in UTC,
	 * matching how the messages table stores created_at.
	 *
	 * @param string $start_utc 'Y-m-d H:i:s'.
	 * @param string $end_utc   'Y-m-d H:i:s'.
	 * @return array{input:int,output:int,cache_write:int,cache_read:int,messages:int}
	 */
	public static function usage_between( $start_utc, $end_utc ) {
		global $wpdb;
		$table = TTHM_Agent_Conversation::messages_table();

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT
					COALESCE( SUM( input_tokens ), 0 )       AS input_tokens,
					COALESCE( SUM( output_tokens ), 0 )      AS output_tokens,
					COALESCE( SUM( cache_write_tokens ), 0 ) AS cache_write_tokens,
					COALESCE( SUM( cache_read_tokens ), 0 )  AS cache_read_tokens,
					COUNT(*)                                 AS messages
				FROM {$table}
				WHERE role = 'assistant' AND created_at >= %s AND created_at < %s",
				$start_utc,
				$end_utc
			),
			ARRAY_A
		);

		return array(
			'input'       => isset( $row['input_tokens'] ) ? (int) $row['input_tokens'] : 0,
			'output'      => isset( $row['output_tokens'] ) ? (int) $row['output_tokens'] : 0,
			'cache_write' => isset( $row['cache_write_tokens'] ) ? (int) $row['cache_write_tokens'] : 0,
			'cache_read'  => isset( $row['cache_read_tokens'] ) ? (int) $row['cache_read_tokens'] : 0,
			'messages'    => isset( $row['messages'] ) ? (int) $row['messages'] : 0,
		);
	}

	/**
	 * Price a usage array.
	 *
	 * @param array $usage From usage_between().
	 * @return float Dollars.
	 */
	public static function cost_of( array $usage ) {
		$rates = TTHM_Agent_Settings::rates();
		$cost  = 0.0;
		foreach ( array( 'input', 'output', 'cache_write', 'cache_read' ) as $bucket ) {
			$tokens = isset( $usage[ $bucket ] ) ? (int) $usage[ $bucket ] : 0;
			$rate   = isset( $rates[ $bucket ] ) ? (float) $rates[ $bucket ] : 0.0;
			$cost  += ( $tokens / 1000000 ) * $rate;
		}
		return round( $cost, 6 );
	}

	/**
	 * Start of the current calendar month, in UTC, as stored.
	 *
	 * Deliberately UTC rather than site time, because created_at is written in
	 * UTC. A site far from UTC will see a period boundary that is a few hours
	 * off local midnight; matching the stored data matters more.
	 *
	 * @return array{start:string,end:string}
	 */
	public static function month_bounds() {
		$now = self::now();
		return array(
			'start' => gmdate( 'Y-m-01 00:00:00', $now ),
			'end'   => gmdate( 'Y-m-d H:i:s', strtotime( 'first day of next month 00:00:00', $now ) ),
		);
	}

	/**
	 * Start and end of the current UTC day.
	 *
	 * @return array{start:string,end:string}
	 */
	public static function day_bounds() {
		$now = self::now();
		return array(
			'start' => gmdate( 'Y-m-d 00:00:00', $now ),
			'end'   => gmdate( 'Y-m-d 00:00:00', $now + DAY_IN_SECONDS ),
		);
	}

	/**
	 * Current timestamp, filterable so tests can pin it.
	 *
	 * @return int
	 */
	public static function now() {
		/**
		 * Filter the timestamp the budget period is measured from.
		 *
		 * @param int $now Unix timestamp.
		 */
		return (int) apply_filters( 'tthm_agent_budget_now', time() );
	}

	/**
	 * Everything the admin screens and the cutoff need, in one call.
	 *
	 * @return array
	 */
	public static function state() {
		$month = self::month_bounds();
		$day   = self::day_bounds();

		$month_usage = self::usage_between( $month['start'], $month['end'] );
		$day_usage   = self::usage_between( $day['start'], $day['end'] );

		$month_cost = self::cost_of( $month_usage );
		$day_cost   = self::cost_of( $day_usage );

		$month_limit = TTHM_Agent_Settings::budget_monthly();
		$day_limit   = TTHM_Agent_Settings::budget_daily();

		$month_pct = $month_limit > 0 ? ( $month_cost / $month_limit ) * 100 : 0.0;
		$day_pct   = $day_limit > 0 ? ( $day_cost / $day_limit ) * 100 : 0.0;

		$over_month = ( $month_limit > 0 && $month_cost >= $month_limit );
		$over_day   = ( $day_limit > 0 && $day_cost >= $day_limit );

		return array(
			'month_usage' => $month_usage,
			'day_usage'   => $day_usage,
			'month_cost'  => $month_cost,
			'day_cost'    => $day_cost,
			'month_limit' => $month_limit,
			'day_limit'   => $day_limit,
			'month_pct'   => round( $month_pct, 1 ),
			'day_pct'     => round( $day_pct, 1 ),
			'over_month'  => $over_month,
			'over_day'    => $over_day,
			'over'        => ( $over_month || $over_day ),
			'period'      => $month,
		);
	}

	/**
	 * Whether the agent should refuse to call the API right now.
	 *
	 * Applies to both interfaces: a hard ceiling is a hard ceiling. With no
	 * limits configured this is always false, so the plugin behaves exactly as
	 * it did before budgets existed until someone sets a number.
	 *
	 * @param string $interface 'public' | 'internal'.
	 * @return bool
	 */
	public static function is_blocked( $interface = 'public' ) {
		$state = self::state();

		/**
		 * Filter the over-budget decision for an interface.
		 *
		 * @param bool   $blocked   Whether calls are blocked.
		 * @param string $interface Interface being checked.
		 * @param array  $state     Full budget state.
		 */
		return (bool) apply_filters( 'tthm_agent_budget_blocked', $state['over'], $interface, $state );
	}

	/**
	 * Which limit tripped, for logging and admin copy.
	 *
	 * @param array|null $state Optional pre-computed state.
	 * @return string 'monthly' | 'daily' | ''.
	 */
	public static function blocking_limit( $state = null ) {
		$state = is_array( $state ) ? $state : self::state();
		if ( ! empty( $state['over_month'] ) ) {
			return 'monthly';
		}
		if ( ! empty( $state['over_day'] ) ) {
			return 'daily';
		}
		return '';
	}

	/**
	 * Send a warning if spend has crossed a threshold not yet alerted on.
	 *
	 * Called after each successful API call. The highest threshold already sent
	 * is recorded against the current month, so crossing 50 percent mails once,
	 * not once per message, and the record resets when the month rolls over.
	 *
	 * @return int|false Threshold alerted on, or false.
	 */
	public static function maybe_alert() {
		$limit = TTHM_Agent_Settings::budget_monthly();
		if ( $limit <= 0 ) {
			return false;
		}

		$thresholds = TTHM_Agent_Settings::budget_alert_thresholds();
		if ( empty( $thresholds ) ) {
			return false;
		}

		$state = self::state();
		$pct   = $state['month_pct'];

		// Highest configured threshold at or below current spend.
		$crossed = 0;
		foreach ( $thresholds as $t ) {
			if ( $pct >= $t ) {
				$crossed = $t;
			}
		}
		if ( ! $crossed ) {
			return false;
		}

		$period = gmdate( 'Y-m', self::now() );
		$record = get_option( self::OPT_ALERTED, array() );
		if ( ! is_array( $record ) ) {
			$record = array();
		}
		$already = ( isset( $record['period'], $record['threshold'] ) && $record['period'] === $period )
			? (int) $record['threshold']
			: 0;

		if ( $crossed <= $already ) {
			return false;
		}

		self::send_alert( $crossed, $state );

		update_option(
			self::OPT_ALERTED,
			array(
				'period'    => $period,
				'threshold' => $crossed,
				'sent_at'   => current_time( 'mysql', true ),
			),
			false
		);

		return $crossed;
	}

	/**
	 * Compose and send the threshold warning.
	 *
	 * @param int   $threshold Percentage crossed.
	 * @param array $state     Budget state.
	 */
	private static function send_alert( $threshold, array $state ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: 1: percentage, 2: site name. */
			__( 'TTHM Agent: %1$d%% of the monthly API budget used on %2$s', 'tthm-agent' ),
			(int) $threshold,
			$site
		);

		$lines   = array();
		$lines[] = sprintf(
			/* translators: 1: spend, 2: budget, 3: percentage. */
			__( 'Spend so far this month is $%1$s of a $%2$s budget (%3$s%%).', 'tthm-agent' ),
			number_format( $state['month_cost'], 2 ),
			number_format( $state['month_limit'], 2 ),
			number_format( $state['month_pct'], 1 )
		);
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: spend today. */
			__( 'Today: $%s.', 'tthm-agent' ),
			number_format( $state['day_cost'], 2 )
		);

		if ( $state['month_limit'] > 0 && $state['month_cost'] >= $state['month_limit'] ) {
			$lines[] = '';
			$lines[] = __( 'The monthly budget is now spent. The agent has stopped calling the API and the public widget is capturing contact details only. It resumes automatically when the new month begins, or as soon as the budget is raised.', 'tthm-agent' );
		}

		$lines[] = '';
		$lines[] = __( 'Usage detail:', 'tthm-agent' );
		$lines[] = admin_url( 'admin.php?page=tthm-agent-usage' );

		wp_mail(
			TTHM_Agent_Settings::budget_recipients(),
			$subject,
			implode( "\n", $lines ),
			array( 'Content-Type: text/plain; charset=UTF-8' )
		);

		TTHM_Agent_Log::add(
			'budget_alert_sent',
			array(
				'threshold' => $threshold,
				'spend'     => number_format( $state['month_cost'], 2 ),
				'limit'     => number_format( $state['month_limit'], 2 ),
			),
			'warning'
		);
	}

	/**
	 * Daily cost series for the current month, for the usage screen.
	 *
	 * @return array<string,float> Date (Y-m-d) to dollars.
	 */
	public static function daily_series() {
		global $wpdb;
		$table  = TTHM_Agent_Conversation::messages_table();
		$bounds = self::month_bounds();

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT
					DATE( created_at ) AS day,
					COALESCE( SUM( input_tokens ), 0 )       AS input,
					COALESCE( SUM( output_tokens ), 0 )      AS output,
					COALESCE( SUM( cache_write_tokens ), 0 ) AS cache_write,
					COALESCE( SUM( cache_read_tokens ), 0 )  AS cache_read
				FROM {$table}
				WHERE role = 'assistant' AND created_at >= %s AND created_at < %s
				GROUP BY DATE( created_at )
				ORDER BY day ASC",
				$bounds['start'],
				$bounds['end']
			),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['day'] ] = self::cost_of(
				array(
					'input'       => (int) $r['input'],
					'output'      => (int) $r['output'],
					'cache_write' => (int) $r['cache_write'],
					'cache_read'  => (int) $r['cache_read'],
				)
			);
		}
		return $out;
	}

	/**
	 * What prompt caching has saved this month.
	 *
	 * Cached reads would otherwise have been billed as fresh input, so the
	 * saving is the difference between the two rates on those tokens, less what
	 * the cache writes cost.
	 *
	 * @return array{saved:float,spent_writing:float,read_tokens:int}
	 */
	public static function cache_savings() {
		$bounds = self::month_bounds();
		$usage  = self::usage_between( $bounds['start'], $bounds['end'] );
		$rates  = TTHM_Agent_Settings::rates();

		$would_have_cost = ( $usage['cache_read'] / 1000000 ) * $rates['input'];
		$actually_cost   = ( $usage['cache_read'] / 1000000 ) * $rates['cache_read'];
		$write_premium   = ( $usage['cache_write'] / 1000000 ) * max( 0, $rates['cache_write'] - $rates['input'] );

		return array(
			'saved'         => round( ( $would_have_cost - $actually_cost ) - $write_premium, 4 ),
			'spent_writing' => round( $write_premium, 4 ),
			'read_tokens'   => $usage['cache_read'],
		);
	}
}
