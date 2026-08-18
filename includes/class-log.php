<?php
/**
 * Diagnostic log.
 *
 * A small ring buffer in an option, so failures are visible in wp-admin without
 * needing WP_DEBUG, file access, or a tail on someone's terminal. Entries are
 * short and structured: an event slug plus a flat map of scalar context. Never
 * store the API key, a full transcript, or anything a visitor typed beyond what
 * is needed to explain a failure.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records recent plugin errors for the Settings screen.
 */
class TTHM_Agent_Log {

	/** Option holding the ring buffer. Not autoloaded. */
	const OPTION = 'tthm_agent_log';

	/** How many entries to keep. Oldest fall off the end. */
	const MAX = 60;

	/** Longest a single context value may be before truncation. */
	const MAX_VALUE_LEN = 300;

	/**
	 * Record an event.
	 *
	 * @param string $event   Short slug, e.g. 'chat_rejected'.
	 * @param array  $context Flat map of scalar context.
	 * @param string $level   'error' | 'warning' | 'info'.
	 * @return void
	 */
	public static function add( $event, $context = array(), $level = 'error' ) {
		$entry = array(
			'time'    => current_time( 'mysql', true ),
			'level'   => in_array( $level, array( 'error', 'warning', 'info' ), true ) ? $level : 'error',
			'event'   => sanitize_key( (string) $event ),
			'context' => self::clean_context( (array) $context ),
		);

		$entries = self::recent();
		array_unshift( $entries, $entry );
		if ( count( $entries ) > self::MAX ) {
			$entries = array_slice( $entries, 0, self::MAX );
		}

		update_option( self::OPTION, $entries, false );

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[TTHM Agent] ' . $entry['event'] . ' ' . wp_json_encode( $entry['context'] ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Flatten context to short scalar strings and drop anything key-shaped.
	 *
	 * @param array $context Raw context.
	 * @return array<string,string>
	 */
	private static function clean_context( array $context ) {
		$out = array();
		foreach ( $context as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || 'api_key' === $key || 'key' === $key ) {
				continue;
			}

			if ( is_bool( $value ) ) {
				$value = $value ? 'true' : 'false';
			} elseif ( is_scalar( $value ) || is_null( $value ) ) {
				$value = (string) $value;
			} else {
				$value = wp_json_encode( $value );
			}

			// Belt and braces: never let a key that got into context reach the DB.
			$value = preg_replace( '/sk-ant-[A-Za-z0-9_\-]+/', 'sk-ant-[redacted]', (string) $value );

			if ( strlen( $value ) > self::MAX_VALUE_LEN ) {
				$value = substr( $value, 0, self::MAX_VALUE_LEN ) . '…';
			}

			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * The stored entries, newest first.
	 *
	 * @param int $limit Max entries to return.
	 * @return array<int,array>
	 */
	public static function recent( $limit = self::MAX ) {
		$entries = get_option( self::OPTION, array() );
		if ( ! is_array( $entries ) ) {
			return array();
		}
		$limit = max( 1, (int) $limit );
		return array_slice( $entries, 0, $limit );
	}

	/**
	 * How many entries are stored.
	 *
	 * @return int
	 */
	public static function count() {
		return count( self::recent() );
	}

	/**
	 * Empty the log.
	 *
	 * @return void
	 */
	public static function clear() {
		delete_option( self::OPTION );
	}
}
