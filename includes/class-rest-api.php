<?php
/**
 * REST API: route registration and handlers.
 *
 * Every handler verifies a nonce, checks capability where relevant, sanitizes
 * input, and uses prepared queries downstream. The key never leaves the server.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and services the tthm-agent/v1 routes.
 */
class TTHM_Agent_REST_API {

	/** Max characters accepted in a single user message. */
	const MAX_MESSAGE_LEN = 4000;

	/**
	 * Register all routes.
	 */
	public function register_routes() {
		$ns = TTHM_AGENT_REST_NAMESPACE;

		register_rest_route(
			$ns,
			'/session',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_session' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			$ns,
			'/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_chat' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'session_token' => array( 'required' => true ),
					'message'       => array( 'required' => true ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/internal/query',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_internal_query' ),
				'permission_callback' => array( $this, 'can_use_internal' ),
			)
		);

		register_rest_route(
			$ns,
			'/leads',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_get_leads' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			$ns,
			'/leads/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'handle_patch_lead' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => static function ( $v ) {
							return is_numeric( $v );
						},
					),
				),
			)
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Permission callbacks
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Capability check for the internal tool.
	 *
	 * @return bool
	 */
	public function can_use_internal() {
		return current_user_can( TTHM_Agent_Settings::internal_capability() );
	}

	/**
	 * Capability check for lead management.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Verify the WP REST nonce from the request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function verify_nonce( $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( empty( $nonce ) ) {
			$nonce = $request->get_param( '_wpnonce' );
		}
		return (bool) wp_verify_nonce( (string) $nonce, 'wp_rest' );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Handlers
	 * ---------------------------------------------------------------------
	 */

	/**
	 * POST /session — issue a new public session token.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_session( $request ) {
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'tthm_bad_nonce', __( 'Invalid session token request.', 'tthm-agent' ), array( 'status' => 403 ) );
		}

		$ip      = TTHM_Agent_Rate_Limiter::client_ip();
		$ip_hash = TTHM_Agent_Rate_Limiter::hash_ip( $ip );

		// Cap conversations per IP per day.
		if ( ! TTHM_Agent_Rate_Limiter::hit( 'ip_convos_1d', $ip_hash ) ) {
			return new WP_REST_Response(
				array(
					'error'   => 'rate_limited',
					'message' => __( 'Too many conversations from this network today. Please reach us at 303.813.0800.', 'tthm-agent' ),
				),
				429
			);
		}

		$token = TTHM_Agent_Conversation::generate_token();
		$id    = TTHM_Agent_Conversation::create( 'public', $token, $ip_hash, null );

		if ( ! $id ) {
			return new WP_Error( 'tthm_session_failed', __( 'Could not start a session.', 'tthm-agent' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'session_token' => $token,
				'greeting'      => TTHM_Agent_Settings::get( 'widget_greeting' ),
			),
			200
		);
	}

	/**
	 * POST /chat — public widget message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_chat( $request ) {
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'tthm_bad_nonce', __( 'Session expired. Please refresh the page.', 'tthm-agent' ), array( 'status' => 403 ) );
		}

		$token   = sanitize_text_field( (string) $request->get_param( 'session_token' ) );
		$message = trim( (string) $request->get_param( 'message' ) );

		if ( '' === $token || '' === $message ) {
			return new WP_Error( 'tthm_bad_request', __( 'Missing message.', 'tthm-agent' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $message ) > self::MAX_MESSAGE_LEN ) {
			$message = mb_substr( $message, 0, self::MAX_MESSAGE_LEN );
		}
		$message = sanitize_textarea_field( $message );

		$conversation = TTHM_Agent_Conversation::get_by_token( $token );
		if ( ! $conversation || 'public' !== $conversation->interface ) {
			return new WP_Error( 'tthm_no_session', __( 'Your session has expired. Please refresh the page.', 'tthm-agent' ), array( 'status' => 400 ) );
		}

		$ip_hash = TTHM_Agent_Rate_Limiter::hash_ip( TTHM_Agent_Rate_Limiter::client_ip() );

		// Rate limits.
		if ( ! TTHM_Agent_Rate_Limiter::hit( 'session_5m', $token ) ) {
			return new WP_REST_Response(
				array(
					'reply'   => __( 'You\'re sending messages quickly — give me a moment to catch up, then try again.', 'tthm-agent' ),
					'limited' => true,
				),
				200
			);
		}
		if ( ! TTHM_Agent_Rate_Limiter::hit( 'ip_1h', $ip_hash ) ) {
			return new WP_REST_Response(
				array(
					'reply'   => __( 'We\'ve hit the message limit for now. Please reach the TTHM team at 303.813.0800.', 'tthm-agent' ),
					'limited' => true,
				),
				200
			);
		}

		// Hard cap on conversation length.
		if ( TTHM_Agent_Conversation::count_pairs( $conversation->id ) >= TTHM_Agent_Rate_Limiter::max_message_pairs() ) {
			$wrap = __( 'We\'ve covered a lot here. To keep going, the best next step is a quick chat with the TTHM team — call 303.813.0800 or leave your email and someone will reach out.', 'tthm-agent' );
			TTHM_Agent_Conversation::add_message( $conversation->id, 'user', $message );
			TTHM_Agent_Conversation::add_message( $conversation->id, 'assistant', $wrap );
			return new WP_REST_Response(
				array(
					'reply'   => $wrap,
					'wrapped' => true,
				),
				200
			);
		}

		// Build the API call: prior history + this new user turn (in memory).
		$history   = TTHM_Agent_Conversation::get_messages( $conversation->id );
		$history[] = array(
			'role'    => 'user',
			'content' => $message,
		);

		$builder = new TTHM_Agent_Prompt_Builder();
		$system  = $builder->build( 'public' );

		$client = new TTHM_Agent_Anthropic_Client();
		$result = $client->send( $system, $history );

		if ( empty( $result['ok'] ) ) {
			// Nothing persisted; the visitor can retry with a clean history.
			return new WP_REST_Response(
				array(
					'reply' => TTHM_Agent_Anthropic_Client::friendly_error(),
					'error' => true,
				),
				200
			);
		}

		// Parse and strip the qualification marker.
		$parsed     = TTHM_Agent_Lead::parse_marker( $result['text'] );
		$visible    = '' !== $parsed['clean'] ? $parsed['clean'] : __( 'Thanks — a member of the TTHM team will follow up with you.', 'tthm-agent' );

		// Persist the pair now that we have a valid reply.
		TTHM_Agent_Conversation::add_message( $conversation->id, 'user', $message );
		TTHM_Agent_Conversation::add_message(
			$conversation->id,
			'assistant',
			$visible,
			isset( $result['input_tokens'] ) ? $result['input_tokens'] : null,
			isset( $result['output_tokens'] ) ? $result['output_tokens'] : null
		);

		$qualified = false;
		if ( $parsed['present'] ) {
			// Re-fetch the row so lead_id and counters are current. Recording is
			// idempotent per conversation: the first marker creates the lead and
			// notifies, later ones only top up missing contact details.
			$fresh     = TTHM_Agent_Conversation::get( $conversation->id );
			$lead_id   = TTHM_Agent_Lead::record_from_conversation( $fresh, $parsed['data'] );
			$qualified = (bool) $lead_id;
		}

		return new WP_REST_Response(
			array(
				'reply'     => $visible,
				'qualified' => $qualified,
			),
			200
		);
	}

	/**
	 * POST /internal/query — internal sales tool.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_internal_query( $request ) {
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'tthm_bad_nonce', __( 'Security check failed. Please reload.', 'tthm-agent' ), array( 'status' => 403 ) );
		}

		$message = trim( (string) $request->get_param( 'message' ) );
		$mode    = sanitize_key( (string) $request->get_param( 'mode' ) );
		$mode    = in_array( $mode, array( 'ask', 'draft' ), true ) ? $mode : 'ask';
		$token   = sanitize_text_field( (string) $request->get_param( 'session_token' ) );

		if ( '' === $message ) {
			return new WP_Error( 'tthm_bad_request', __( 'Please enter a question.', 'tthm-agent' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $message ) > self::MAX_MESSAGE_LEN ) {
			$message = mb_substr( $message, 0, self::MAX_MESSAGE_LEN );
		}
		$message = sanitize_textarea_field( $message );

		$user_id = get_current_user_id();

		// Light per-user throttle to avoid runaway loops.
		if ( ! TTHM_Agent_Rate_Limiter::hit( 'session_5m', 'internal_' . $user_id ) ) {
			return new WP_REST_Response(
				array( 'reply' => __( 'Slow down a moment, then try again.', 'tthm-agent' ) ),
				200
			);
		}

		// Continue an existing internal conversation, or start one.
		$conversation = $token ? TTHM_Agent_Conversation::get_by_token( $token ) : null;
		if ( ! $conversation || 'internal' !== $conversation->interface || (int) $conversation->user_id !== (int) $user_id ) {
			$token = TTHM_Agent_Conversation::generate_token();
			$ip_hash = TTHM_Agent_Rate_Limiter::hash_ip( TTHM_Agent_Rate_Limiter::client_ip() );
			$cid   = TTHM_Agent_Conversation::create( 'internal', $token, $ip_hash, $user_id );
			$conversation = TTHM_Agent_Conversation::get( $cid );
		}

		// In draft mode, frame the prospect question for the model.
		$user_turn = ( 'draft' === $mode )
			? "A prospect asked the following. Draft a reply I can edit and send:\n\n\"" . $message . '"'
			: $message;

		$history   = TTHM_Agent_Conversation::get_messages( $conversation->id );
		$history[] = array(
			'role'    => 'user',
			'content' => $user_turn,
		);

		$builder = new TTHM_Agent_Prompt_Builder();
		$system  = $builder->build( 'internal' );

		$client = new TTHM_Agent_Anthropic_Client();
		$result = $client->send( $system, $history );

		if ( empty( $result['ok'] ) ) {
			return new WP_REST_Response(
				array(
					'reply' => TTHM_Agent_Anthropic_Client::friendly_error(),
					'error' => true,
				),
				200
			);
		}

		TTHM_Agent_Conversation::add_message( $conversation->id, 'user', $user_turn );
		TTHM_Agent_Conversation::add_message(
			$conversation->id,
			'assistant',
			$result['text'],
			isset( $result['input_tokens'] ) ? $result['input_tokens'] : null,
			isset( $result['output_tokens'] ) ? $result['output_tokens'] : null
		);

		return new WP_REST_Response(
			array(
				'reply'         => $result['text'],
				'session_token' => $token,
			),
			200
		);
	}

	/**
	 * GET /leads — paginated lead data (JSON).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_get_leads( $request ) {
		global $wpdb;
		$table = TTHM_Agent_Lead::table();

		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		if ( ! $request->get_param( 'per_page' ) ) {
			$per_page = 25;
		}
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$offset = ( $page - 1 ) * $per_page;
		$status = sanitize_key( (string) $request->get_param( 'status' ) );

		$where  = '1=1';
		$params = array();
		if ( in_array( $status, TTHM_Agent_Lead::statuses(), true ) ) {
			$where   .= ' AND status = %s';
			$params[] = $status;
		}

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$params ? $wpdb->prepare( $count_sql, $params ) : $count_sql // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;
		$rows          = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d",
				$list_params
			)
		);

		return new WP_REST_Response(
			array(
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
				'leads'    => $rows,
			),
			200
		);
	}

	/**
	 * PATCH /leads/{id} — update a lead's status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_patch_lead( $request ) {
		if ( ! $this->verify_nonce( $request ) ) {
			return new WP_Error( 'tthm_bad_nonce', __( 'Security check failed.', 'tthm-agent' ), array( 'status' => 403 ) );
		}

		$id     = (int) $request->get_param( 'id' );
		$status = sanitize_key( (string) $request->get_param( 'status' ) );

		if ( ! in_array( $status, TTHM_Agent_Lead::statuses(), true ) ) {
			return new WP_Error( 'tthm_bad_status', __( 'Invalid status.', 'tthm-agent' ), array( 'status' => 400 ) );
		}

		$lead = TTHM_Agent_Lead::get( $id );
		if ( ! $lead ) {
			return new WP_Error( 'tthm_not_found', __( 'Lead not found.', 'tthm-agent' ), array( 'status' => 404 ) );
		}

		TTHM_Agent_Lead::update_status( $id, $status );

		return new WP_REST_Response(
			array(
				'id'     => $id,
				'status' => $status,
			),
			200
		);
	}
}
