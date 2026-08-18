<?php
/**
 * Uninstall: drop custom tables, options, and KB content.
 *
 * Runs only when the user deletes the plugin from the Plugins screen. It is a
 * destructive, deliberate action, so everything the plugin created is removed.
 *
 * @package TTHM_Agent
 */

// Exit if not called by WordPress uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

/*
 * Drop custom tables.
 */
$tables = array(
	$wpdb->prefix . 'tthm_leads',
	$wpdb->prefix . 'tthm_messages',
	$wpdb->prefix . 'tthm_conversations',
);
foreach ( $tables as $table ) {
	// Table names are built from the trusted prefix; no user input.
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

/*
 * Delete options.
 */
$options = array(
	'tthm_agent_api_key',
	'tthm_agent_options',
	'tthm_agent_public_persona',
	'tthm_agent_internal_persona',
	'tthm_agent_db_version',
	'tthm_agent_kb_seeded',
	'tthm_agent_log',
	'tthm_agent_budget_alerted',
	'tthm_agent_api_key_set_at',
	'tthm_agent_api_key_rejected',
);
foreach ( $options as $option ) {
	delete_option( $option );
}

/*
 * Delete all KB entries (tthm_kb CPT) and their meta.
 */
$kb_posts = get_posts(
	array(
		'post_type'      => 'tthm_kb',
		'post_status'    => 'any',
		'numberposts'    => -1,
		'fields'         => 'ids',
		'suppress_filters' => true,
	)
);
foreach ( (array) $kb_posts as $post_id ) {
	wp_delete_post( (int) $post_id, true );
}

/*
 * Remove leftover rate-limit transients.
 */
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_tthm\_rl\_%' OR option_name LIKE '\_transient\_timeout\_tthm\_rl\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
