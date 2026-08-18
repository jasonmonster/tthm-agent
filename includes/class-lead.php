<?php
/**
 * Lead qualification marker parsing, record creation, and email handoff.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns everything that happens when a conversation qualifies.
 */
class TTHM_Agent_Lead {

	const MARKER_OPEN  = '[[TTHM_QUALIFY]]';
	const MARKER_CLOSE = '[[/TTHM_QUALIFY]]';

	/**
	 * Leads table name.
	 *
	 * @return string
	 */
	public static function table() {
		$t = TTHM_Agent_Activator::table_names();
		return $t['leads'];
	}

	/**
	 * Extract the qualification marker from assistant text.
	 *
	 * Returns the text with the marker removed, plus the parsed payload.
	 * Parses defensively: a present-but-broken marker still reports present=true
	 * with data=null so the caller can flag it rather than drop a lead.
	 *
	 * @param string $text Assistant reply.
	 * @return array{clean:string,present:bool,data:array<string,mixed>|null}
	 */
	public static function parse_marker( $text ) {
		$text = (string) $text;

		$open  = preg_quote( self::MARKER_OPEN, '/' );
		$close = preg_quote( self::MARKER_CLOSE, '/' );

		if ( ! preg_match( '/' . $open . '(.*?)' . $close . '/s', $text, $m ) ) {
			return array(
				'clean'   => trim( $text ),
				'present' => false,
				'data'    => null,
			);
		}

		$payload = trim( $m[1] );
		$clean   = trim( str_replace( $m[0], '', $text ) );

		$data = json_decode( $payload, true );
		if ( ! is_array( $data ) || empty( $data['trigger'] ) ) {
			// Present but unparseable — caller flags for review.
			return array(
				'clean'   => $clean,
				'present' => true,
				'data'    => null,
			);
		}

		return array(
			'clean'   => $clean,
			'present' => true,
			'data'    => self::sanitize_marker_data( $data ),
		);
	}

	/**
	 * Sanitize the fields inside a marker payload.
	 *
	 * @param array $data Raw decoded payload.
	 * @return array
	 */
	private static function sanitize_marker_data( array $data ) {
		$valid_triggers = array_keys( TTHM_Agent_Prompt_Builder::triggers() );
		$trigger        = isset( $data['trigger'] ) ? sanitize_text_field( (string) $data['trigger'] ) : '';
		if ( ! in_array( $trigger, $valid_triggers, true ) ) {
			$trigger = 'review_needed';
		}

		$email = isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '';
		if ( $email && ! is_email( $email ) ) {
			$email = '';
		}

		return array(
			'trigger'      => $trigger,
			'name'         => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
			'email'        => $email,
			'phone'        => isset( $data['phone'] ) ? sanitize_text_field( (string) $data['phone'] ) : '',
			'organization' => isset( $data['organization'] ) ? sanitize_text_field( (string) $data['organization'] ) : '',
			'vertical'     => isset( $data['vertical'] ) ? sanitize_text_field( (string) $data['vertical'] ) : '',
		);
	}

	/**
	 * Record a qualification event against a conversation.
	 *
	 * A conversation has at most one lead. The first marker inserts the row,
	 * generates the summary, and sends the notification once there is a way to
	 * reach the person. Every later marker in the same conversation folds newly
	 * supplied contact details into that same row: no second insert, no second
	 * summary call, no second email.
	 *
	 * @param object     $conversation Conversation row.
	 * @param array|null $data         Sanitized marker data, or null if unparseable.
	 * @param array      $options      'summarize' => bool, 'summary' => string.
	 * @return int|false Lead id, or false on failure.
	 */
	public static function record_from_conversation( $conversation, $data, $options = array() ) {
		if ( ! is_object( $conversation ) || empty( $conversation->id ) ) {
			return false;
		}

		$options = wp_parse_args(
			$options,
			array(
				// Generating a summary costs an API call. The over-budget path
				// switches it off and supplies its own text instead.
				'summarize' => true,
				'summary'   => '',
			)
		);

		$unparseable = is_null( $data );
		$data        = self::normalize_marker_data( $data );

		$existing = self::find_for_conversation( $conversation );
		if ( $existing ) {
			return self::update_existing( $existing, $data, $conversation );
		}

		return self::insert_new( $conversation, $data, $unparseable, $options );
	}

	/**
	 * Pull contact details out of a raw message.
	 *
	 * Used only when the agent is over budget and cannot ask the model to do it.
	 * Deliberately conservative: an email address and a phone number have shapes
	 * worth trusting, a name and an organization do not, so those are left empty
	 * rather than guessed at. Sales gets the transcript either way.
	 *
	 * @param string $text Visitor message.
	 * @return array{name:string,email:string,phone:string,organization:string,vertical:string}
	 */
	public static function extract_contact( $text ) {
		$text  = (string) $text;
		$email = '';
		$phone = '';

		if ( preg_match( '/[A-Z0-9._%%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m ) ) {
			$candidate = sanitize_email( $m[0] );
			if ( $candidate && is_email( $candidate ) ) {
				$email = $candidate;
			}
		}

		// North American shapes, with or without punctuation and country code.
		if ( preg_match( '/(?:\+?1[\s.\-]*)?\(?\d{3}\)?[\s.\-]*\d{3}[\s.\-]*\d{4}/', $text, $m ) ) {
			$digits = preg_replace( '/\D/', '', $m[0] );
			if ( strlen( $digits ) >= 10 && strlen( $digits ) <= 11 ) {
				$phone = sanitize_text_field( trim( $m[0] ) );
			}
		}

		return array(
			'name'         => '',
			'email'        => $email,
			'phone'        => $phone,
			'organization' => '',
			'vertical'     => '',
		);
	}

	/**
	 * Back-compat alias for the pre-dedupe entry point.
	 *
	 * @deprecated Use record_from_conversation().
	 *
	 * @param object     $conversation Conversation row.
	 * @param array|null $data         Sanitized marker data.
	 * @return int|false
	 */
	public static function create_from_conversation( $conversation, $data ) {
		return self::record_from_conversation( $conversation, $data );
	}

	/**
	 * Contact fields that a later marker is allowed to fill in.
	 *
	 * @return string[]
	 */
	private static function contact_fields() {
		return array( 'name', 'email', 'phone', 'organization', 'vertical' );
	}

	/**
	 * Give a marker payload every key, so callers can index it safely.
	 *
	 * @param array|null $data Sanitized payload, or null if unparseable.
	 * @return array
	 */
	private static function normalize_marker_data( $data ) {
		$defaults = array(
			'trigger'      => 'review_needed',
			'name'         => '',
			'email'        => '',
			'phone'        => '',
			'organization' => '',
			'vertical'     => '',
		);
		return is_array( $data ) ? array_merge( $defaults, $data ) : $defaults;
	}

	/**
	 * The lead already attached to this conversation, if there is one.
	 *
	 * Trusts the conversation's lead_id first, then falls back to a lookup by
	 * conversation_id so a half-finished earlier write still dedupes.
	 *
	 * @param object $conversation Conversation row.
	 * @return object|null
	 */
	public static function find_for_conversation( $conversation ) {
		$lead_id = isset( $conversation->lead_id ) ? (int) $conversation->lead_id : 0;
		if ( ! $lead_id ) {
			$lead_id = TTHM_Agent_Conversation::get_lead_id( (int) $conversation->id );
		}
		if ( $lead_id ) {
			$lead = self::get( $lead_id );
			if ( $lead ) {
				return $lead;
			}
		}
		return self::get_by_conversation_id( (int) $conversation->id );
	}

	/**
	 * The earliest lead row belonging to a conversation.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return object|null
	 */
	public static function get_by_conversation_id( $conversation_id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id ASC LIMIT 1",
				(int) $conversation_id
			)
		);
		return $row ? $row : null;
	}

	/**
	 * First qualification in a conversation: insert, summarize, notify.
	 *
	 * @param object $conversation Conversation row.
	 * @param array  $data         Normalized marker data.
	 * @param bool   $unparseable  Whether the marker payload failed to parse.
	 * @return int|false Lead id.
	 */
	private static function insert_new( $conversation, array $data, $unparseable, $options = array() ) {
		global $wpdb;

		$options = wp_parse_args(
			$options,
			array(
				'summarize' => true,
				'summary'   => '',
			)
		);

		$now = current_time( 'mysql', true );

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'conversation_id' => (int) $conversation->id,
				'name'            => $data['name'] ?: null,
				'email'           => $data['email'],
				'phone'           => $data['phone'] ?: null,
				'organization'    => $data['organization'] ?: null,
				'vertical'        => $data['vertical'] ?: null,
				'trigger_type'    => $data['trigger'],
				'summary'         => null,
				'status'          => 'new',
				'notified_at'     => null,
				'created_at'      => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $ok ) {
			return false;
		}

		$lead_id = (int) $wpdb->insert_id;

		// Claim the conversation atomically. Losing means a concurrent request
		// beat us to it, so discard our row and merge into the winner instead.
		if ( ! TTHM_Agent_Conversation::claim_lead( (int) $conversation->id, $lead_id ) ) {
			$wpdb->delete( self::table(), array( 'id' => $lead_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$winner = self::get_by_conversation_id( (int) $conversation->id );
			return $winner ? self::update_existing( $winner, $data, $conversation ) : false;
		}

		// One summary call per conversation, on the turn the lead is created.
		$messages = TTHM_Agent_Conversation::get_messages( (int) $conversation->id );
		$summary  = $options['summarize']
			? self::generate_summary( $messages )
			: (string) $options['summary'];
		if ( $unparseable ) {
			$prefix  = __( '[Marker could not be parsed — review this conversation manually.] ', 'tthm-agent' );
			$summary = $prefix . $summary;
		}
		if ( '' !== trim( (string) $summary ) ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::table(),
				array( 'summary' => $summary ),
				array( 'id' => $lead_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		self::maybe_notify( self::get( $lead_id ), $conversation );

		return $lead_id;
	}

	/**
	 * A repeat marker in a conversation that already has a lead.
	 *
	 * Fills blank contact fields, upgrades a placeholder trigger, and releases
	 * the held notification if this is the turn contact info finally arrived.
	 * Never inserts, never re-summarizes.
	 *
	 * @param object $lead         Existing lead row.
	 * @param array  $data         Normalized marker data.
	 * @param object $conversation Conversation row.
	 * @return int Lead id.
	 */
	private static function update_existing( $lead, array $data, $conversation ) {
		global $wpdb;

		$lead_id = (int) $lead->id;
		$fields  = array();
		$formats = array();

		foreach ( self::contact_fields() as $field ) {
			$incoming = trim( (string) $data[ $field ] );
			$current  = isset( $lead->$field ) ? trim( (string) $lead->$field ) : '';
			if ( '' !== $incoming && '' === $current ) {
				$fields[ $field ] = $incoming;
				$formats[]        = '%s';
			}
		}

		// A real trigger supersedes the placeholder written by a broken marker.
		if ( 'review_needed' === $lead->trigger_type && 'review_needed' !== $data['trigger'] ) {
			$fields['trigger_type'] = $data['trigger'];
			$formats[]              = '%s';
		}

		if ( $fields ) {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::table(),
				$fields,
				array( 'id' => $lead_id ),
				$formats,
				array( '%d' )
			);
			$lead = self::get( $lead_id );
		}

		// Keep the conversation pointed at this lead if it somehow lost the link.
		TTHM_Agent_Conversation::claim_lead( (int) $conversation->id, $lead_id );

		self::maybe_notify( $lead, $conversation );

		return $lead_id;
	}

	/**
	 * Send the one notification for a lead, when it is worth sending.
	 *
	 * Skipped if the lead was already notified, or if there is still no way to
	 * reach the person. An un-notified lead sits in the admin inbox and counts
	 * toward the unnotified badge, so nothing is lost when contact never comes.
	 *
	 * @param object|null $lead         Lead row.
	 * @param object      $conversation Conversation row.
	 * @return bool Whether a send was attempted.
	 */
	public static function maybe_notify( $lead, $conversation ) {
		if ( ! $lead || ! empty( $lead->notified_at ) ) {
			return false;
		}
		if ( ! self::has_contact( $lead ) ) {
			// Deliberate, not a failure: there is no way to reach this person yet.
			// Logged because "no email arrived" otherwise looks identical to a
			// broken mailer, and the two need very different fixes.
			TTHM_Agent_Log::add(
				'lead_notification_held',
				array(
					'lead_id' => (int) $lead->id,
					'trigger' => $lead->trigger_type,
					'reason'  => 'no email or phone on the lead yet',
				),
				'info'
			);
			return false;
		}

		$messages = TTHM_Agent_Conversation::get_messages( (int) $lead->conversation_id );
		self::notify( $lead, $conversation, $messages );
		return true;
	}

	/**
	 * Whether a lead carries a way to reach the person.
	 *
	 * @param object|null $lead Lead row.
	 * @return bool
	 */
	public static function has_contact( $lead ) {
		if ( ! $lead ) {
			return false;
		}
		return '' !== trim( (string) $lead->email ) || '' !== trim( (string) $lead->phone );
	}

	/**
	 * Ask the model for a 2-3 sentence summary of the conversation.
	 *
	 * @param array $messages Conversation history.
	 * @return string Summary text, or '' on failure.
	 */
	public static function generate_summary( array $messages ) {
		if ( empty( $messages ) ) {
			return '';
		}

		// Flatten transcript into a single user turn for a cheap, isolated call.
		$transcript = '';
		foreach ( $messages as $m ) {
			$who         = ( 'assistant' === $m['role'] ) ? 'Agent' : 'Prospect';
			$transcript .= $who . ': ' . $m['content'] . "\n";
		}

		$system = 'You summarize a sales chat transcript for TTHM\'s sales team in 2-3 sentences: what the prospect asked about, what vertical or organization they appear to be in, and what they want next. Be concise and factual. Do not invent details that are not in the transcript.';

		$client = new TTHM_Agent_Anthropic_Client();
		$result = $client->send(
			$system,
			array(
				array(
					'role'    => 'user',
					'content' => "Transcript:\n\n" . $transcript . "\n\nSummary:",
				),
			),
			array( 'max_tokens' => 256 )
		);

		if ( empty( $result['ok'] ) || empty( $result['text'] ) ) {
			return '';
		}
		return trim( $result['text'] );
	}

	/**
	 * Send the lead notification email, with fallback handling.
	 *
	 * @param object $lead         Lead row.
	 * @param object $conversation Conversation row.
	 * @param array  $messages     Transcript.
	 */
	public static function notify( $lead, $conversation, $messages ) {
		if ( ! $lead ) {
			return;
		}

		$recipients = TTHM_Agent_Settings::notify_recipients();
		$site_name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$who     = $lead->organization ? $lead->organization : ( $lead->name ? $lead->name : __( 'a website visitor', 'tthm-agent' ) );
		$subject = sprintf(
			/* translators: %s: organization or name. */
			__( 'New TTHM lead — %s', 'tthm-agent' ),
			$who
		);

		$admin_link = admin_url( 'admin.php?page=tthm-agent-leads&lead=' . (int) $lead->id );

		$lines   = array();
		$lines[] = __( 'A website visitor qualified as a lead.', 'tthm-agent' );
		$lines[] = '';
		$lines[] = __( 'Trigger:', 'tthm-agent' ) . ' ' . $lead->trigger_type;
		$lines[] = __( 'Name:', 'tthm-agent' ) . ' ' . ( $lead->name ? $lead->name : '—' );
		$lines[] = __( 'Email:', 'tthm-agent' ) . ' ' . ( $lead->email ? $lead->email : '—' );
		$lines[] = __( 'Phone:', 'tthm-agent' ) . ' ' . ( $lead->phone ? $lead->phone : '—' );
		$lines[] = __( 'Organization:', 'tthm-agent' ) . ' ' . ( $lead->organization ? $lead->organization : '—' );
		$lines[] = __( 'Vertical:', 'tthm-agent' ) . ' ' . ( $lead->vertical ? $lead->vertical : '—' );
		$lines[] = '';
		$lines[] = __( 'Summary:', 'tthm-agent' );
		$lines[] = $lead->summary ? $lead->summary : __( '(no summary generated)', 'tthm-agent' );
		$lines[] = '';
		$lines[] = __( 'View this lead in the admin:', 'tthm-agent' );
		$lines[] = $admin_link;
		$lines[] = '';
		$lines[] = str_repeat( '-', 40 );
		$lines[] = __( 'Full transcript:', 'tthm-agent' );
		$lines[] = '';
		foreach ( $messages as $m ) {
			$who_label = ( 'assistant' === $m['role'] ) ? __( 'Agent', 'tthm-agent' ) : __( 'Prospect', 'tthm-agent' );
			$lines[]   = $who_label . ': ' . $m['content'];
			$lines[]   = '';
		}

		$body = implode( "\n", $lines );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		/**
		 * Filter the lead notification email arguments.
		 *
		 * @param array  $email { to, subject, body, headers }.
		 * @param object $lead  Lead row.
		 */
		$email = apply_filters(
			'tthm_agent_lead_email',
			array(
				'to'      => $recipients,
				'subject' => $subject,
				'body'    => $body,
				'headers' => $headers,
			),
			$lead
		);

		// wp_mail() returns false without saying why. The wp_mail_failed action
		// carries the underlying PHPMailer error, which is the part worth having
		// when a host silently drops mail.
		$mail_error = '';
		$capture    = static function ( $wp_error ) use ( &$mail_error ) {
			if ( is_wp_error( $wp_error ) ) {
				$mail_error = $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $capture );

		$sent = wp_mail( $email['to'], $email['subject'], $email['body'], $email['headers'] );

		remove_action( 'wp_mail_failed', $capture );

		if ( ! $sent ) {
			TTHM_Agent_Log::add(
				'lead_email_failed',
				array(
					'lead_id'    => (int) $lead->id,
					'recipients' => implode( ', ', (array) $email['to'] ),
					'detail'     => '' !== $mail_error ? $mail_error : 'wp_mail() returned false without an error. The site most likely has no working mail transport.',
				)
			);
		}

		if ( $sent ) {
			global $wpdb;
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::table(),
				array( 'notified_at' => current_time( 'mysql', true ) ),
				array( 'id' => (int) $lead->id ),
				array( '%s' ),
				array( '%d' )
			);
		}
		// If not sent, notified_at stays null; the inbox surfaces the unnotified count.
	}

	/*
	 * ---------------------------------------------------------------------
	 * CRUD for the admin inbox
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Get a lead by id.
	 *
	 * @param int $id Lead id.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $id )
		);
		return $row ? $row : null;
	}

	/**
	 * Valid status values.
	 *
	 * @return string[]
	 */
	public static function statuses() {
		return array( 'new', 'contacted', 'closed' );
	}

	/**
	 * Update a lead's status.
	 *
	 * @param int    $id     Lead id.
	 * @param string $status New status.
	 * @return bool
	 */
	public static function update_status( $id, $status ) {
		if ( ! in_array( $status, self::statuses(), true ) ) {
			return false;
		}
		global $wpdb;
		return (bool) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array( 'status' => $status ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Count leads whose notification failed or is pending.
	 *
	 * @return int
	 */
	public static function count_unnotified() {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT COUNT(*) FROM {$table} WHERE notified_at IS NULL"
		);
	}

	/**
	 * Count leads by status.
	 *
	 * @param string $status Status.
	 * @return int
	 */
	public static function count_by_status( $status ) {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status )
		);
	}
}
