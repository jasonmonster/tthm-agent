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

		// Issues a fresh REST nonce. Deliberately unauthenticated: a wp_rest nonce
		// for a logged-out visitor is derived from the site salts, user id 0, and
		// the current tick, and WordPress already prints one into the HTML of
		// every public page. Serving it here reveals nothing that view-source
		// does not, and it lets a visitor on a cached page recover from a nonce
		// that expired inside that cached HTML.
		register_rest_route(
			$ns,
			'/nonce',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle_nonce' ),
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
		/*
		 * No nonce check here, on purpose.
		 *
		 * The nonce used to be printed into the page by wp_localize_script. On a
		 * site with full-page caching that nonce is baked into the cached HTML
		 * served to anonymous visitors, and WordPress nonces expire in 12 to 24
		 * hours, so every anonymous visitor eventually got a 403 while any
		 * logged-in tester saw it work perfectly, because they bypass the cache.
		 *
		 * Starting a session is unauthenticated and unprivileged, so a CSRF token
		 * buys almost nothing: the rate limiters below are what actually protect
		 * this route. /chat still verifies a nonce, and this response hands back a
		 * freshly minted one for it.
		 */
		$ip      = TTHM_Agent_Rate_Limiter::client_ip();
		$ip_hash = TTHM_Agent_Rate_Limiter::hash_ip( $ip );

		// Cap conversations per IP per day.
		if ( ! TTHM_Agent_Rate_Limiter::hit( 'ip_convos_1d', $ip_hash ) ) {
			TTHM_Agent_Log::add(
				'session_rejected',
				array(
					'reason' => 'rate_limited_conversations_per_day',
					'count'  => TTHM_Agent_Rate_Limiter::count( 'ip_convos_1d', $ip_hash ),
				),
				'warning'
			);
			return new WP_REST_Response(
				array(
					'error'   => 'rate_limited',
					'code'    => 'tthm_rate_limited',
					'message' => __( 'Too many conversations from this network today. Please reach us at 303.813.0800.', 'tthm-agent' ),
				),
				429
			);
		}

		$token = TTHM_Agent_Conversation::generate_token();
		$id    = TTHM_Agent_Conversation::create( 'public', $token, $ip_hash, null );

		if ( ! $id ) {
			global $wpdb;
			TTHM_Agent_Log::add(
				'session_rejected',
				array(
					'reason' => 'conversation_insert_failed',
					'db'     => isset( $wpdb->last_error ) ? $wpdb->last_error : '',
				)
			);
			return new WP_Error( 'tthm_session_failed', __( 'Could not start a session.', 'tthm-agent' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response(
			array(
				'session_token' => $token,
				'greeting'      => TTHM_Agent_Settings::get( 'widget_greeting' ),
				// Minted now, so it is valid for its full lifetime from this
				// point rather than from whenever the page HTML was cached.
				'nonce'         => wp_create_nonce( 'wp_rest' ),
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
			TTHM_Agent_Log::add(
				'chat_rejected',
				array(
					'reason'    => 'bad_nonce',
					'logged_in' => is_user_logged_in(),
					'has_nonce' => (bool) $request->get_header( 'X-WP-Nonce' ),
				)
			);
			return new WP_Error( 'tthm_bad_nonce', __( 'Session expired. Please refresh the page.', 'tthm-agent' ), array( 'status' => 403 ) );
		}

		$token   = sanitize_text_field( (string) $request->get_param( 'session_token' ) );
		$message = trim( (string) $request->get_param( 'message' ) );

		if ( '' === $token || '' === $message ) {
			TTHM_Agent_Log::add(
				'chat_rejected',
				array(
					'reason'      => 'missing_field',
					'has_token'   => '' !== $token,
					'has_message' => '' !== $message,
				)
			);
			return new WP_Error( 'tthm_bad_request', __( 'Missing message.', 'tthm-agent' ), array( 'status' => 400 ) );
		}
		if ( mb_strlen( $message ) > self::MAX_MESSAGE_LEN ) {
			$message = mb_substr( $message, 0, self::MAX_MESSAGE_LEN );
		}
		$message = sanitize_textarea_field( $message );

		$conversation = TTHM_Agent_Conversation::get_by_token( $token );
		if ( ! $conversation || 'public' !== $conversation->interface ) {
			// The widget clears its stored token and retries once on this code,
			// which covers a purged conversations table and a stale browser tab.
			TTHM_Agent_Log::add(
				'chat_rejected',
				array(
					'reason'    => $conversation ? 'wrong_interface' : 'unknown_token',
					'interface' => $conversation ? $conversation->interface : '',
				),
				'warning'
			);
			return new WP_Error( 'tthm_no_session', __( 'Your session has expired. Please refresh the page.', 'tthm-agent' ), array( 'status' => 400 ) );
		}

		$ip_hash = TTHM_Agent_Rate_Limiter::hash_ip( TTHM_Agent_Rate_Limiter::client_ip() );

		// Rate limits. Routed through the same graceful fallback as the budget
		// cutoff below: persist the turn (so the admin log isn't silently
		// missing messages), try to capture contact details opportunistically,
		// and point the visitor at a human instead of a dead-end "slow down"
		// reply that would otherwise repeat for the rest of the window.
		if ( ! TTHM_Agent_Rate_Limiter::hit( 'session_5m', $token ) ) {
			return $this->handle_chat_rate_limited( $conversation, $message, 'session_5m' );
		}
		if ( ! TTHM_Agent_Rate_Limiter::hit( 'ip_1h', $ip_hash ) ) {
			return $this->handle_chat_rate_limited( $conversation, $message, 'ip_1h' );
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

		// Over budget: no API call at all. Fall back to taking contact details so
		// an interested visitor still reaches the team.
		if ( TTHM_Agent_Budget::is_blocked( 'public' ) ) {
			return $this->handle_chat_over_budget( $conversation, $message );
		}

		// Build the API call: prior history + this new user turn (in memory).
		$history   = TTHM_Agent_Conversation::get_messages( $conversation->id );
		$history[] = array(
			'role'    => 'user',
			'content' => $message,
		);

		// Engagement nudge. The plugin owns the counter, not the model, and the
		// claim is atomic, so this fires exactly once per conversation.
		$nudge = false;
		if ( TTHM_Agent_Settings::nudge_enabled() && empty( $conversation->qualified ) ) {
			if ( TTHM_Agent_Conversation::count_pairs( $conversation->id ) >= TTHM_Agent_Settings::nudge_turns() ) {
				$nudge = TTHM_Agent_Conversation::claim_nudge( $conversation->id );
			}
		}

		$builder = new TTHM_Agent_Prompt_Builder();
		$system  = $builder->build( 'public', array( 'nudge' => $nudge ) );

		$client = new TTHM_Agent_Anthropic_Client();
		$result = $client->send( $system, $history );

		if ( empty( $result['ok'] ) ) {
			// The client has already logged the cause; this records which
			// interface hit it and how much context was in play.
			TTHM_Agent_Log::add(
				'chat_api_failed',
				array(
					'interface'     => 'public',
					'error'         => isset( $result['error'] ) ? $result['error'] : 'unknown',
					'status'        => isset( $result['code'] ) ? $result['code'] : '',
					'turns'         => count( $history ),
					'system_length' => strlen( $system ),
				)
			);
			// The turn never happened, so give the nudge back rather than burning
			// the one chance on a failed request.
			if ( $nudge ) {
				TTHM_Agent_Conversation::release_nudge( $conversation->id );
			}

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
			isset( $result['output_tokens'] ) ? $result['output_tokens'] : null,
			isset( $result['cache_write'] ) ? $result['cache_write'] : null,
			isset( $result['cache_read'] ) ? $result['cache_read'] : null
		);

		$qualified = false;
		if ( $parsed['present'] ) {
			// Re-fetch the row so lead_id and counters are current. Recording is
			// idempotent per conversation: the first marker creates the lead and
			// notifies, later ones only top up missing contact details.
			$fresh = TTHM_Agent_Conversation::get( $conversation->id );
			$data  = $parsed['data'];

			// A lead that came out of the nudge is tagged so sales can tell a
			// deeply engaged visitor from one who made an explicit ask.
			if ( is_array( $data ) && ! empty( $fresh->nudged ) && isset( $data['trigger'] ) && 'contact_provided' === $data['trigger'] ) {
				$data['trigger'] = 'engaged_session';
			}

			$lead_id   = TTHM_Agent_Lead::record_from_conversation( $fresh, $data );
			$qualified = (bool) $lead_id;
		}

		// Spend now includes this call, so check thresholds after persisting.
		TTHM_Agent_Budget::maybe_alert();

		return new WP_REST_Response(
			array(
				'reply'     => $visible,
				'qualified' => $qualified,
			),
			200
		);
	}

	/**
	 * GET /nonce — hand out a fresh REST nonce.
	 *
	 * Rate limited per IP so it cannot be used as a cheap way to make the server
	 * do work in a loop. See the note on the route registration for why serving
	 * this publicly is not a disclosure.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle_nonce( $request ) {
		$ip_hash = TTHM_Agent_Rate_Limiter::hash_ip( TTHM_Agent_Rate_Limiter::client_ip() );

		if ( ! TTHM_Agent_Rate_Limiter::hit( 'ip_1h', $ip_hash ) ) {
			return new WP_REST_Response( array( 'error' => 'rate_limited' ), 429 );
		}

		return new WP_REST_Response( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ), 200 );
	}

	/**
	 * Public chat while a rate limit has tripped.
	 *
	 * Mirrors handle_chat_over_budget() below: no further API call this turn,
	 * the turn is still persisted so the transcript and admin log are not
	 * silently missing messages while the limiter is tripped, and anything that
	 * looks like contact details is captured so an engaged visitor who typed
	 * quickly is not simply lost. The window is short (minutes), so this is a
	 * one-turn nudge toward a human rather than a permanent state.
	 *
	 * @param object $conversation Conversation row.
	 * @param string $message      The visitor's message.
	 * @param string $reason       Which limiter tripped ('session_5m' or 'ip_1h'), for the log.
	 * @return WP_REST_Response
	 */
	private function handle_chat_rate_limited( $conversation, $message, $reason ) {
		TTHM_Agent_Conversation::add_message( $conversation->id, 'user', $message );

		$contact  = TTHM_Agent_Lead::extract_contact( $message );
		$captured = false;

		if ( '' !== $contact['email'] || '' !== $contact['phone'] ) {
			$fresh = TTHM_Agent_Conversation::get( $conversation->id );

			$lead_id = TTHM_Agent_Lead::record_from_conversation(
				$fresh,
				array_merge( $contact, array( 'trigger' => 'rate_limited' ) ),
				// Summarizing would mean another API call, which defeats the point of
				// backing off. The transcript still goes out with the notification.
				array(
					'summarize' => false,
					'summary'   => __( 'Captured while the visitor was rate-limited, so there is no generated summary. The full transcript is below.', 'tthm-agent' ),
				)
			);

			$captured = (bool) $lead_id;
		}

		if ( $captured ) {
			$reply = __( 'Thanks — I have passed that along and someone from the TTHM team will be in touch. If you would rather not wait, the office number is 303.813.0800.', 'tthm-agent' );
		} else {
			$reply = __( 'This chat is getting a lot of messages through right now. The fastest way to reach the team directly is 303.813.0800, or leave your name, email, and organization here and I will pass it on.', 'tthm-agent' );
		}

		TTHM_Agent_Conversation::add_message( $conversation->id, 'assistant', $reply );

		TTHM_Agent_Log::add(
			'chat_rate_limited',
			array(
				'reason'   => $reason,
				'captured' => $captured,
			),
			'warning'
		);

		return new WP_REST_Response(
			array(
				'reply'     => $reply,
				'limited'   => true,
				'qualified' => $captured,
			),
			200
		);
	}

	/**
	 * Public chat while the budget is spent.
	 *
	 * No API call happens here, so this path costs nothing no matter how much
	 * traffic hits it. The visitor is told plainly and offered the phone number,
	 * and anything that looks like contact details is captured as a lead, which
	 * is the part worth keeping when the agent itself is switched off.
	 *
	 * @param object $conversation Conversation row.
	 * @param string $message      The visitor's message.
	 * @return WP_REST_Response
	 */
	private function handle_chat_over_budget( $conversation, $message ) {
		TTHM_Agent_Conversation::add_message( $conversation->id, 'user', $message );

		$contact  = TTHM_Agent_Lead::extract_contact( $message );
		$captured = false;

		if ( '' !== $contact['email'] || '' !== $contact['phone'] ) {
			$fresh = TTHM_Agent_Conversation::get( $conversation->id );

			$lead_id = TTHM_Agent_Lead::record_from_conversation(
				$fresh,
				array_merge( $contact, array( 'trigger' => 'budget_fallback' ) ),
				// Summarizing would mean an API call, the one thing this path exists
				// to avoid. The transcript still goes out with the notification.
				array(
					'summarize' => false,
					'summary'   => __( 'Captured while the agent was over its API budget, so there is no generated summary. The full transcript is below.', 'tthm-agent' ),
				)
			);

			$captured = (bool) $lead_id;
		}

		if ( $captured ) {
			$reply = __( 'Thanks, I have passed that along and someone from the TTHM team will be in touch. If you would rather not wait, the office number is 303.813.0800.', 'tthm-agent' );
		} else {
			$reply = __( 'I am not able to answer questions at the moment, and I am sorry about that. The TTHM team can help you directly on 303.813.0800. If you would like them to reach out instead, leave your name, email, and organization here and I will pass it on.', 'tthm-agent' );
		}

		TTHM_Agent_Conversation::add_message( $conversation->id, 'assistant', $reply );

		return new WP_REST_Response(
			array(
				'reply'       => $reply,
				'qualified'   => $captured,
				'over_budget' => true,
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

		// The ceiling is hard, so the internal desk stops too. Reps get a plain
		// explanation rather than a generic failure.
		if ( TTHM_Agent_Budget::is_blocked( 'internal' ) ) {
			$state = TTHM_Agent_Budget::state();
			return new WP_REST_Response(
				array(
					'reply' => sprintf(
						/* translators: 1: which limit, 2: spend, 3: limit. */
						__( 'The TTHM Agent %1$s API budget is spent ($%2$s of $%3$s), so I can\'t answer right now. An administrator can raise the limit under TTHM Agent > Usage & Cost, and it resets automatically at the start of the next period.', 'tthm-agent' ),
						TTHM_Agent_Budget::blocking_limit( $state ),
						number_format( 'daily' === TTHM_Agent_Budget::blocking_limit( $state ) ? $state['day_cost'] : $state['month_cost'], 2 ),
						number_format( 'daily' === TTHM_Agent_Budget::blocking_limit( $state ) ? $state['day_limit'] : $state['month_limit'], 2 )
					),
					'over_budget' => true,
				),
				200
			);
		}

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
			TTHM_Agent_Log::add(
				'chat_api_failed',
				array(
					'interface'     => 'internal',
					'error'         => isset( $result['error'] ) ? $result['error'] : 'unknown',
					'status'        => isset( $result['code'] ) ? $result['code'] : '',
					'turns'         => count( $history ),
					'system_length' => strlen( $system ),
				)
			);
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
			isset( $result['output_tokens'] ) ? $result['output_tokens'] : null,
			isset( $result['cache_write'] ) ? $result['cache_write'] : null,
			isset( $result['cache_read'] ) ? $result['cache_read'] : null
		);

		TTHM_Agent_Budget::maybe_alert();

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
