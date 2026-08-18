<?php
/**
 * Usage & Cost page view.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$state    = TTHM_Agent_Budget::state();
$savings  = TTHM_Agent_Budget::cache_savings();
$series   = TTHM_Agent_Budget::daily_series();
$rates    = TTHM_Agent_Settings::rates();
$settings = admin_url( 'admin.php?page=' . TTHM_Agent_Admin::PAGE_SETTINGS );

$month_label = gmdate( 'F Y', TTHM_Agent_Budget::now() );
$peak        = $series ? max( $series ) : 0;

/**
 * Progress bar against a limit.
 *
 * @param float $pct Percentage.
 * @return string Hex colour.
 */
function tthm_agent_bar_color( $pct ) {
	if ( $pct >= 100 ) {
		return '#d63638';
	}
	if ( $pct >= 80 ) {
		return '#dba617';
	}
	return '#2271b1';
}
?>
<div class="wrap tthm-agent-wrap">
	<h1><?php esc_html_e( 'TTHM Agent — Usage & Cost', 'tthm-agent' ); ?></h1>

	<p class="description" style="max-width:48em;">
		<?php
		printf(
			/* translators: %s: month name. */
			esc_html__( 'Spend for %s, calculated from the tokens this plugin recorded and priced with the rates in Settings. It tracks your Anthropic bill closely but will not match it exactly, since the same API key may be used elsewhere.', 'tthm-agent' ),
			esc_html( $month_label )
		);
		?>
	</p>

	<?php if ( $state['over'] ) : ?>
		<div class="notice notice-error inline" style="margin:16px 0;">
			<p>
				<strong><?php esc_html_e( 'The agent has stopped calling the API.', 'tthm-agent' ); ?></strong>
				<?php
				$which = TTHM_Agent_Budget::blocking_limit( $state );
				printf(
					/* translators: %s: monthly or daily. */
					esc_html__( 'The %s budget is spent. The public widget is taking contact details only, and the internal Sales Tool is paused. Raise the limit in Settings, or wait for the period to roll over.', 'tthm-agent' ),
					esc_html( $which )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<div style="display:flex; gap:16px; flex-wrap:wrap; margin:20px 0;">
		<?php
		$tiles = array(
			array(
				'label' => __( 'This month', 'tthm-agent' ),
				'value' => '$' . number_format( $state['month_cost'], 2 ),
				'sub'   => $state['month_limit'] > 0
					? sprintf( /* translators: 1: budget, 2: percentage. */ __( 'of $%1$s budget (%2$s%%)', 'tthm-agent' ), number_format( $state['month_limit'], 2 ), number_format( $state['month_pct'], 1 ) )
					: __( 'no monthly budget set', 'tthm-agent' ),
			),
			array(
				'label' => __( 'Today', 'tthm-agent' ),
				'value' => '$' . number_format( $state['day_cost'], 2 ),
				'sub'   => $state['day_limit'] > 0
					? sprintf( /* translators: 1: cap, 2: percentage. */ __( 'of $%1$s cap (%2$s%%)', 'tthm-agent' ), number_format( $state['day_limit'], 2 ), number_format( $state['day_pct'], 1 ) )
					: __( 'no daily cap set', 'tthm-agent' ),
			),
			array(
				'label' => __( 'Replies this month', 'tthm-agent' ),
				'value' => number_format( $state['month_usage']['messages'] ),
				'sub'   => $state['month_usage']['messages'] > 0
					? sprintf( /* translators: %s: cost. */ __( '$%s each on average', 'tthm-agent' ), number_format( $state['month_cost'] / $state['month_usage']['messages'], 4 ) )
					: __( 'nothing yet', 'tthm-agent' ),
			),
			array(
				'label' => __( 'Saved by caching', 'tthm-agent' ),
				'value' => '$' . number_format( max( 0, $savings['saved'] ), 2 ),
				'sub'   => $savings['read_tokens'] > 0
					? sprintf( /* translators: %s: token count. */ __( '%s tokens read from cache', 'tthm-agent' ), number_format( $savings['read_tokens'] ) )
					: __( 'no cache reads yet', 'tthm-agent' ),
			),
		);
		foreach ( $tiles as $tile ) :
			?>
			<div style="flex:1 1 200px; min-width:200px; background:#fff; border:1px solid #c3c4c7; border-radius:4px; padding:14px 16px;">
				<div style="font-size:12px; text-transform:uppercase; letter-spacing:.04em; color:#646970;"><?php echo esc_html( $tile['label'] ); ?></div>
				<div style="font-size:26px; font-weight:600; line-height:1.3; margin:4px 0;"><?php echo esc_html( $tile['value'] ); ?></div>
				<div style="font-size:12px; color:#646970;"><?php echo esc_html( $tile['sub'] ); ?></div>
			</div>
		<?php endforeach; ?>
	</div>

	<?php if ( $state['month_limit'] > 0 ) : ?>
		<h2><?php esc_html_e( 'Against the monthly budget', 'tthm-agent' ); ?></h2>
		<div style="background:#dcdcde; border-radius:3px; height:22px; max-width:640px; overflow:hidden;">
			<div style="height:100%; width:<?php echo esc_attr( (string) min( 100, $state['month_pct'] ) ); ?>%; background:<?php echo esc_attr( tthm_agent_bar_color( $state['month_pct'] ) ); ?>;"></div>
		</div>
		<p class="description">
			<?php
			printf(
				/* translators: 1: spend, 2: budget, 3: percentage. */
				esc_html__( '$%1$s of $%2$s used (%3$s%%).', 'tthm-agent' ),
				esc_html( number_format( $state['month_cost'], 2 ) ),
				esc_html( number_format( $state['month_limit'], 2 ) ),
				esc_html( number_format( $state['month_pct'], 1 ) )
			);
			?>
		</p>
	<?php else : ?>
		<div class="notice notice-info inline" style="margin:16px 0;">
			<p>
				<?php esc_html_e( 'No budget is set, so nothing will ever be capped and no warnings will be sent.', 'tthm-agent' ); ?>
				<a href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Set one in Settings', 'tthm-agent' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Daily spend this month', 'tthm-agent' ); ?></h2>
	<?php if ( empty( $series ) ) : ?>
		<p><em><?php esc_html_e( 'No usage recorded this month.', 'tthm-agent' ); ?></em></p>
	<?php else : ?>
		<table class="widefat striped" style="max-width:640px;">
			<thead>
				<tr>
					<th scope="col" style="width:9em;"><?php esc_html_e( 'Day', 'tthm-agent' ); ?></th>
					<th scope="col" style="width:7em;"><?php esc_html_e( 'Cost', 'tthm-agent' ); ?></th>
					<th scope="col"></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $series as $day => $cost ) : ?>
					<tr>
						<td><?php echo esc_html( $day ); ?></td>
						<td>$<?php echo esc_html( number_format( $cost, 2 ) ); ?></td>
						<td>
							<div style="background:#2271b1; height:12px; border-radius:2px; width:<?php echo esc_attr( (string) ( $peak > 0 ? max( 1, round( ( $cost / $peak ) * 100 ) ) : 0 ) ); ?>%;"></div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Tokens this month', 'tthm-agent' ); ?></h2>
	<table class="widefat striped" style="max-width:640px;">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Bucket', 'tthm-agent' ); ?></th>
				<th scope="col" style="width:10em;"><?php esc_html_e( 'Tokens', 'tthm-agent' ); ?></th>
				<th scope="col" style="width:9em;"><?php esc_html_e( 'Rate / 1M', 'tthm-agent' ); ?></th>
				<th scope="col" style="width:8em;"><?php esc_html_e( 'Cost', 'tthm-agent' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			$buckets = array(
				'input'       => __( 'Input (uncached)', 'tthm-agent' ),
				'cache_write' => __( 'Cache writes', 'tthm-agent' ),
				'cache_read'  => __( 'Cache reads', 'tthm-agent' ),
				'output'      => __( 'Output', 'tthm-agent' ),
			);
			foreach ( $buckets as $key => $label ) :
				$tokens = (int) $state['month_usage'][ $key ];
				$cost   = ( $tokens / 1000000 ) * $rates[ $key ];
				?>
				<tr>
					<td><?php echo esc_html( $label ); ?></td>
					<td><?php echo esc_html( number_format( $tokens ) ); ?></td>
					<td>$<?php echo esc_html( number_format( $rates[ $key ], 2 ) ); ?></td>
					<td>$<?php echo esc_html( number_format( $cost, 2 ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<td><strong><?php esc_html_e( 'Total', 'tthm-agent' ); ?></strong></td>
				<td colspan="2"></td>
				<td><strong>$<?php echo esc_html( number_format( $state['month_cost'], 2 ) ); ?></strong></td>
			</tr>
		</tbody>
	</table>

	<p class="description" style="max-width:48em; margin-top:12px;">
		<?php esc_html_e( 'Cache reads are billed at a fraction of the input rate, which is where the saving comes from. Editing a knowledge base entry or a persona invalidates the cache, so the next call pays a write. That is expected while the knowledge base is under review.', 'tthm-agent' ); ?>
		<a href="<?php echo esc_url( $settings ); ?>"><?php esc_html_e( 'Budget and rate settings', 'tthm-agent' ); ?></a>
	</p>
</div>
