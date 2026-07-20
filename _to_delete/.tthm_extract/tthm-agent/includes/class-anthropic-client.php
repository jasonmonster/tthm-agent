<?php
/**
 * Anthropic Messages API wrapper.
 *
 * Wraps wp_remote_post with timeout, one retry on transient failure, graceful
 * error handling, and token-usage capture. The plugin never does AI work
 * itself; this is the only place it talks to the model.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin client for api.anthropic.com.
 */
class TTHM_Agent_Anthropic_Client {

	/** Request timeout in seconds. WP default of 5s truncates valid replies. */
	const TIMEOUT = 30;

	/**
	 * Send a messages request.
	 *
	 * @param string $system   Assembled system prompt.
	 * @param array  $messages Conversation history: [ ['role'=>..,'content'=>..], ... ].
	 * @param array  $args     Optional overrides: model, max_tokens.
	 * @return array{ok:bool,text?:string,input_tokens?:int,output_tokens?:int,stop_reason?:string,error?:string,code?:int}
	 */
	public function send( $system, array $messages, array $args = array() ) {
		$api_key = TTHM_Agent_Crypto::get_api_key();
		if ( '' === $api_key ) {
			$this->log( 'No API key configured.' );
			return array(
				'ok'    => false,
				'error' => 'not_configured',
			);
		}

		$model      = isset( $args['model'] ) ? $args['model'] : TTHM_Agent_Settings::model();
		$max_tokens = isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : TTHM_Agent_Settings::max_tokens();

		$body = array(
			'model'      => $model,
			'max_tokens' => $max_tokens,
			'system'     => $system,
			'messages'   => $this->normalize_messages( $messages ),
		);

		$request = array(
			'headers'     => array(
				'x-api-key'         => $api_key,
				'anthropic-version' => TTHM_AGENT_API_VERSION,
				'content-type'      => 'application/json',
			),
			'body'        => wp_json_encode( $body ),
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
		);

		$result = $this->request_with_retry( $request );

		// Never let the raw key linger in memory longer than needed.
		unset( $api_key, $request['headers']['x-api-key'] );

		return $result;
	}

	/**
	 * Perform the request, retrying once on 429/5xx/transport error.
	 *
	 * @param array $request wp_remote_post args.
	 * @return array Parsed result.
	 */
	private function request_with_retry( $request ) {
		$attempts = 0;
		$max      = 2; // Initial try + one retry.

		while ( $attempts < $max ) {
			$attempts++;
			$response = wp_remote_post( TTHM_AGENT_API_ENDPOINT, $request );

			if ( is_wp_error( $response ) ) {
				$this->log( 'Transport error: ' . $response->get_error_message() );
				if ( $attempts < $max ) {
					usleep( 750000 ); // 0.75s backoff.
					continue;
				}
				return array(
					'ok'    => false,
					'error' => 'transport',
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$raw  = wp_remote_retrieve_body( $response );

			if ( 200 === $code ) {
				return $this->parse_success( $raw );
			}

			// Retry once on overload / rate limit / server error.
			if ( in_array( $code, array( 429, 500, 502, 503, 529 ), true ) && $attempts < $max ) {
				$this->log( "Retryable API status {$code}; retrying." );
				usleep( 1000000 ); // 1s backoff.
				continue;
			}

			$this->log( "API returned status {$code}: " . substr( $raw, 0, 500 ) );
			return array(
				'ok'    => false,
				'error' => 'api_error',
				'code'  => $code,
			);
		}

		return array(
			'ok'    => false,
			'error' => 'exhausted',
		);
	}

	/**
	 * Parse a 200 response body into a normalized result.
	 *
	 * @param string $raw Response body.
	 * @return array
	 */
	private function parse_success( $raw ) {
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$this->log( 'Could not decode API response JSON.' );
			return array(
				'ok'    => false,
				'error' => 'bad_json',
			);
		}

		// Concatenate text blocks.
		$text = '';
		if ( isset( $data['content'] ) && is_array( $data['content'] ) ) {
			foreach ( $data['content'] as $block ) {
				if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
		}

		return array(
			'ok'            => true,
			'text'          => $text,
			'input_tokens'  => isset( $data['usage']['input_tokens'] ) ? (int) $data['usage']['input_tokens'] : null,
			'output_tokens' => isset( $data['usage']['output_tokens'] ) ? (int) $data['usage']['output_tokens'] : null,
			'stop_reason'   => isset( $data['stop_reason'] ) ? (string) $data['stop_reason'] : '',
		);
	}

	/**
	 * Coerce messages into the API shape and drop anything malformed.
	 *
	 * @param array $messages Raw history.
	 * @return array
	 */
	private function normalize_messages( array $messages ) {
		$out = array();
		foreach ( $messages as $m ) {
			if ( ! isset( $m['role'], $m['content'] ) ) {
				continue;
			}
			$role = ( 'assistant' === $m['role'] ) ? 'assistant' : 'user';
			$text = trim( (string) $m['content'] );
			if ( '' === $text ) {
				continue;
			}
			$out[] = array(
				'role'    => $role,
				'content' => $text,
			);
		}
		return $out;
	}

	/**
	 * The user-facing message shown when the API can't be reached.
	 *
	 * @return string
	 */
	public static function friendly_error() {
		return __( "I'm having trouble connecting right now. Please try again in a moment, or reach the TTHM team directly at 303.813.0800.", 'tthm-agent' );
	}

	/**
	 * Write a line to the debug log when WP_DEBUG is on. Never logs the key.
	 *
	 * @param string $message Message.
	 */
	private function log( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[TTHM Agent] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
