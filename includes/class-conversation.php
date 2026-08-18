<?php
/**
 * Conversation and message persistence.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the conversations and messages tables.
 */
class TTHM_Agent_Conversation {

	/**
	 * Conversations table name.
	 *
	 * @return string
	 */
	public static function table() {
		$t = TTHM_Agent_Activator::table_names();
		return $t['conversations'];
	}

	/**
	 * Messages table name.
	 *
	 * @return string
	 */
	public static function messages_table() {
		$t = TTHM_Agent_Activator::table_names();
		return $t['messages'];
	}

	/**
	 * Generate a cryptographically-random 64-char session token.
	 *
	 * @return string
	 */
	public static function generate_token() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Create a conversation row.
	 *
	 * @param string   $interface     'public' | 'internal'.
	 * @param string   $session_token 64-char token.
	 * @param string   $ip_hash       Hashed IP.
	 * @param int|null $user_id       User ID for internal tool.
	 * @return int|false Insert ID or false.
	 */
	public static function create( $interface, $session_token, $ip_hash, $user_id = null ) {
		global $wpdb;
		$now = current_time( 'mysql', true );

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'session_token' => $session_token,
				'interface'     => ( 'internal' === $interface ) ? 'internal' : 'public',
				'user_id'       => $user_id ? (int) $user_id : null,
				'ip_hash'       => $ip_hash,
				'started_at'    => $now,
				'last_activity' => $now,
				'message_count' => 0,
				'qualified'     => 0,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d' )
		);

		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Fetch a conversation by session token.
	 *
	 * @param string $token Session token.
	 * @return object|null Row or null.
	 */
	public static function get_by_token( $token ) {
		global $wpdb;
		$table = self::table();
		// Table name is a trusted constant; value is prepared.
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT * FROM {$table} WHERE session_token = %s", $token )
		);
		return $row ? $row : null;
	}

	/**
	 * Fetch a conversation by id.
	 *
	 * @param int $id Conversation id.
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
	 * Append a message and bump the conversation counters.
	 *
	 * @param int      $conversation_id Conversation id.
	 * @param string   $role            'user' | 'assistant'.
	 * @param string   $content         Message text.
	 * @param int|null $input_tokens    Uncached input tokens (assistant turn only).
	 * @param int|null $output_tokens   Output tokens (assistant turn only).
	 * @param int|null $cache_write     Tokens written to the prompt cache.
	 * @param int|null $cache_read      Tokens read from the prompt cache.
	 * @return int|false Message id.
	 */
	public static function add_message( $conversation_id, $role, $content, $input_tokens = null, $output_tokens = null, $cache_write = null, $cache_read = null ) {
		global $wpdb;
		$now = current_time( 'mysql', true );

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::messages_table(),
			array(
				'conversation_id'    => (int) $conversation_id,
				'role'               => ( 'assistant' === $role ) ? 'assistant' : 'user',
				'content'            => (string) $content,
				'input_tokens'       => is_null( $input_tokens ) ? null : (int) $input_tokens,
				'output_tokens'      => is_null( $output_tokens ) ? null : (int) $output_tokens,
				'cache_write_tokens' => is_null( $cache_write ) ? null : (int) $cache_write,
				'cache_read_tokens'  => is_null( $cache_read ) ? null : (int) $cache_read,
				'created_at'         => $now,
			),
			array( '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s' )
		);

		if ( ! $ok ) {
			return false;
		}

		$table = self::table();
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"UPDATE {$table} SET message_count = message_count + 1, last_activity = %s WHERE id = %d",
				$now,
				(int) $conversation_id
			)
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get the full message history for a conversation in API order.
	 *
	 * @param int $conversation_id Conversation id.
	 * @param int $limit           Max messages (safety bound).
	 * @return array<int,array{role:string,content:string}>
	 */
	public static function get_messages( $conversation_id, $limit = 100 ) {
		global $wpdb;
		$table = self::messages_table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT role, content FROM {$table} WHERE conversation_id = %d ORDER BY id ASC LIMIT %d",
				(int) $conversation_id,
				(int) $limit
			)
		);

		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array(
				'role'    => $r->role,
				'content' => $r->content,
			);
		}
		return $out;
	}

	/**
	 * Get full message rows (with tokens/timestamps) for the admin viewer.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return array<int,object>
	 */
	public static function get_message_rows( $conversation_id ) {
		global $wpdb;
		$table = self::messages_table();
		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY id ASC",
				(int) $conversation_id
			)
		);
	}

	/**
	 * Number of completed user/assistant pairs so far.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return int
	 */
	public static function count_pairs( $conversation_id ) {
		global $wpdb;
		$table = self::messages_table();
		$assistant = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE conversation_id = %d AND role = 'assistant'",
				(int) $conversation_id
			)
		);
		return $assistant;
	}

	/**
	 * Attach a lead to a conversation, once.
	 *
	 * The UPDATE only matches while the conversation has no lead attached, so
	 * two concurrent requests can never both believe they created the lead. A
	 * conversation keeps the first lead it is given for its whole lifetime.
	 *
	 * @param int $conversation_id Conversation id.
	 * @param int $lead_id         Lead id.
	 * @return bool True if this call claimed the conversation.
	 */
	public static function claim_lead( $conversation_id, $lead_id ) {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"UPDATE {$table} SET qualified = 1, lead_id = %d WHERE id = %d AND ( lead_id IS NULL OR lead_id = 0 )",
				(int) $lead_id,
				(int) $conversation_id
			)
		);
		return (int) $rows > 0;
	}

	/**
	 * Claim the one-time engagement nudge for a conversation.
	 *
	 * Atomic in the same way claim_lead() is: the UPDATE only matches while the
	 * flag is still clear, so two requests arriving together cannot both decide
	 * to nudge. Returns true only for the caller that actually set it.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return bool True if this call claimed the nudge.
	 */
	public static function claim_nudge( $conversation_id ) {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"UPDATE {$table} SET nudged = 1 WHERE id = %d AND nudged = 0",
				(int) $conversation_id
			)
		);
		return (int) $rows > 0;
	}

	/**
	 * Hand the nudge back after a turn that never completed.
	 *
	 * Without this a failed API call would silently spend the one nudge the
	 * conversation gets, and the visitor would never be offered a handoff.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return void
	 */
	public static function release_nudge( $conversation_id ) {
		global $wpdb;
		$table = self::table();
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "UPDATE {$table} SET nudged = 0 WHERE id = %d", (int) $conversation_id )
		);
	}

	/**
	 * Whether the nudge has already fired for a conversation.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return bool
	 */
	public static function was_nudged( $conversation_id ) {
		global $wpdb;
		$table = self::table();
		return (bool) (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT nudged FROM {$table} WHERE id = %d", (int) $conversation_id )
		);
	}

	/**
	 * The lead id already attached to a conversation, read fresh.
	 *
	 * @param int $conversation_id Conversation id.
	 * @return int Lead id, or 0 if none.
	 */
	public static function get_lead_id( $conversation_id ) {
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare( "SELECT lead_id FROM {$table} WHERE id = %d", (int) $conversation_id )
		);
	}

	/**
	 * Flag a conversation as qualified and link its lead.
	 *
	 * @deprecated Use claim_lead(), which refuses to overwrite an existing lead.
	 *
	 * @param int $conversation_id Conversation id.
	 * @param int $lead_id         Lead id.
	 * @return bool
	 */
	public static function mark_qualified( $conversation_id, $lead_id ) {
		return self::claim_lead( $conversation_id, $lead_id );
	}

	/**
	 * Paginated conversation list for the admin log viewer.
	 *
	 * @param array $args interface, per_page, page.
	 * @return array{items:array<int,object>,total:int}
	 */
	public static function list_conversations( $args = array() ) {
		global $wpdb;
		$table = self::table();

		$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 25;
		$page     = isset( $args['page'] ) ? max( 1, (int) $args['page'] ) : 1;
		$offset   = ( $page - 1 ) * $per_page;

		$where  = '1=1';
		$params = array();
		if ( ! empty( $args['interface'] ) && in_array( $args['interface'], array( 'public', 'internal' ), true ) ) {
			$where   .= ' AND interface = %s';
			$params[] = $args['interface'];
		}

		$total_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$params ? $wpdb->prepare( $total_sql, $params ) : $total_sql // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;
		$items         = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where} ORDER BY last_activity DESC LIMIT %d OFFSET %d",
				$list_params
			)
		);

		return array(
			'items' => (array) $items,
			'total' => $total,
		);
	}
}
