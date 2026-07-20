<?php
/**
 * Transient-backed rate limiting.
 *
 * Protects TTHM's API bill from a bot hammering the public endpoint. Limits
 * are per session, per IP hash, and per day, plus a hard cap on conversation
 * length. All values are filterable.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sliding-window-ish limiter using WP transients as counters.
 */
class TTHM_Agent_Rate_Limiter {

	/**
	 * Limit definitions: window in seconds and max count.
	 *
	 * @return array<string,array{window:int,max:int}>
	 */
	public static function limits() {
		$limits = array(
			// 10 messages per session per 5 minutes.
			'session_5m' => array(
				'window' => 5 * MINUTE_IN_SECONDS,
				'max'    => 10,
			),
			// 30 messages per IP hash per hour.
			'ip_1h'      => array(
				'window' => HOUR_IN_SECONDS,
				'max'    => 30,
			),
			// 60 conversations per IP hash per day.
			'ip_convos_1d' => array(
				'window' => DAY_IN_SECONDS,
				'max'    => 60,
			),
		);

		/**
		 * Filter the rate-limit definitions.
		 *
		 * @param array $limits Limit map.
		 */
		return apply_filters( 'tthm_agent_rate_limits', $limits );
	}

	/** Hard cap on message pairs before the agent wraps up. */
	public static function max_message_pairs() {
		/**
		 * Filter the per-conversation message-pair cap.
		 *
		 * @param int $pairs Number of user/assistant pairs.
		 */
		return (int) apply_filters( 'tthm_agent_max_message_pairs', 20 );
	}

	/**
	 * Check-and-increment a named counter for a subject.
	 *
	 * @param string $limit_key One of the keys from limits().
	 * @param string $subject   Stable identifier (session token or ip hash).
	 * @return bool True if within limit (and counter incremented), false if over.
	 */
	public static function hit( $limit_key, $subject ) {
		$limits = self::limits();
		if ( ! isset( $limits[ $limit_key ] ) ) {
			return true; // Unknown limit: fail open rather than block traffic.
		}

		$window = (int) $limits[ $limit_key ]['window'];
		$max    = (int) $limits[ $limit_key ]['max'];

		$transient = 'tthm_rl_' . $limit_key . '_' . md5( (string) $subject );
		$count     = (int) get_transient( $transient );

		if ( $count >= $max ) {
			return false;
		}

		set_transient( $transient, $count + 1, $window );
		return true;
	}

	/**
	 * Peek at a counter without incrementing.
	 *
	 * @param string $limit_key Limit key.
	 * @param string $subject   Subject.
	 * @return int Current count.
	 */
	public static function count( $limit_key, $subject ) {
		$transient = 'tthm_rl_' . $limit_key . '_' . md5( (string) $subject );
		return (int) get_transient( $transient );
	}

	/**
	 * Hash an IP address for storage (never store raw IPs).
	 *
	 * @param string $ip Raw IP.
	 * @return string 64-char hash.
	 */
	public static function hash_ip( $ip ) {
		return hash( 'sha256', (string) $ip . wp_salt( 'nonce' ) );
	}

	/**
	 * Best-effort client IP from the current request.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$ip = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		$valid = filter_var( $ip, FILTER_VALIDATE_IP );
		return $valid ? $valid : '0.0.0.0';
	}
}
