<?php
/**
 * Activation, table creation, and schema upgrades.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles first-run setup and forward migrations.
 */
class TTHM_Agent_Activator {

	/**
	 * Fired on plugin activation.
	 */
	public static function activate() {
		// Ensure dependencies exist even if activated outside the normal boot.
		require_once TTHM_AGENT_DIR . 'includes/class-settings.php';
		require_once TTHM_AGENT_DIR . 'includes/class-kb.php';

		self::create_tables();
		self::seed_options();

		// Register the CPT so its rewrite rules and taxonomy exist, then flush.
		$kb = new TTHM_Agent_KB();
		$kb->register();
		$kb->ensure_default_terms();
		flush_rewrite_rules();

		// Seed placeholder KB content once (unapproved, flagged for review).
		require_once TTHM_AGENT_DIR . 'includes/class-kb-seeder.php';
		TTHM_Agent_KB_Seeder::maybe_seed();

		update_option( TTHM_Agent_Settings::OPT_DB_VERSION, TTHM_AGENT_DB_VERSION );
	}

	/**
	 * Fired on plugin deactivation.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Run dbDelta again if the stored schema version is behind the code.
	 *
	 * Called on init so git-pull deploys (which never fire the activation hook)
	 * still get schema updates.
	 */
	public static function maybe_upgrade() {
		$installed = get_option( TTHM_Agent_Settings::OPT_DB_VERSION, '0' );
		if ( version_compare( $installed, TTHM_AGENT_DB_VERSION, '<' ) ) {
			self::create_tables();
			self::seed_options();
			update_option( TTHM_Agent_Settings::OPT_DB_VERSION, TTHM_AGENT_DB_VERSION );
		}
	}

	/**
	 * Fully-qualified table names.
	 *
	 * @return array{conversations:string,messages:string,leads:string}
	 */
	public static function table_names() {
		global $wpdb;
		return array(
			'conversations' => $wpdb->prefix . 'tthm_conversations',
			'messages'      => $wpdb->prefix . 'tthm_messages',
			'leads'         => $wpdb->prefix . 'tthm_leads',
		);
	}

	/**
	 * Create / update the three custom tables via dbDelta().
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$tables          = self::table_names();

		// dbDelta is whitespace- and format-sensitive: two spaces after the
		// type, KEY definitions on their own lines, lowercase types.

		$conversations = "CREATE TABLE {$tables['conversations']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_token char(64) NOT NULL,
			interface varchar(20) NOT NULL DEFAULT 'public',
			user_id bigint(20) unsigned NULL,
			ip_hash char(64) NOT NULL DEFAULT '',
			started_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			last_activity datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			message_count int NOT NULL DEFAULT 0,
			qualified tinyint(1) NOT NULL DEFAULT 0,
			nudged tinyint(1) NOT NULL DEFAULT 0,
			lead_id bigint(20) unsigned NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_token (session_token),
			KEY last_activity (last_activity),
			KEY qualified (qualified)
		) $charset_collate;";

		$messages = "CREATE TABLE {$tables['messages']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			role varchar(10) NOT NULL,
			content longtext NOT NULL,
			input_tokens int NULL,
			output_tokens int NULL,
			cache_write_tokens int NULL,
			cache_read_tokens int NULL,
			created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY created_at (created_at)
		) $charset_collate;";

		$leads = "CREATE TABLE {$tables['leads']} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			name varchar(200) NULL,
			email varchar(200) NOT NULL DEFAULT '',
			phone varchar(50) NULL,
			organization varchar(200) NULL,
			vertical varchar(100) NULL,
			trigger_type varchar(50) NOT NULL DEFAULT '',
			summary text NULL,
			status varchar(20) NOT NULL DEFAULT 'new',
			notified_at datetime NULL,
			created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY email (email),
			KEY status (status),
			KEY created_at (created_at)
		) $charset_collate;";

		dbDelta( $conversations );
		dbDelta( $messages );
		dbDelta( $leads );
	}

	/**
	 * Seed default options on first activation without clobbering existing values.
	 */
	public static function seed_options() {
		if ( false === get_option( TTHM_Agent_Settings::OPT_SETTINGS, false ) ) {
			add_option( TTHM_Agent_Settings::OPT_SETTINGS, TTHM_Agent_Settings::defaults() );
		}
		if ( false === get_option( TTHM_Agent_Settings::OPT_PUBLIC_PERSONA, false ) ) {
			add_option( TTHM_Agent_Settings::OPT_PUBLIC_PERSONA, TTHM_Agent_Settings::default_public_persona() );
		}
		if ( false === get_option( TTHM_Agent_Settings::OPT_INTERNAL_PERSONA, false ) ) {
			add_option( TTHM_Agent_Settings::OPT_INTERNAL_PERSONA, TTHM_Agent_Settings::default_internal_persona() );
		}
	}
}
