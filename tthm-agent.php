<?php
/**
 * Plugin Name:       TTHM Agent
 * Plugin URI:        https://tthm.com/
 * Description:       A knowledge-grounded chat agent for TTHM: a public front-end widget that qualifies inbound prospects and hands off to sales, plus an internal sales reference tool. One knowledge base, two system prompts, two interfaces. All Anthropic API calls are proxied server-side; the API key never reaches the browser.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Overtime Agency
 * Author URI:        https://overtimeagency.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tthm-agent
 * Domain Path:       /languages
 *
 * @package TTHM_Agent
 */

// Abort if this file is called directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * -------------------------------------------------------------------------
 * Constants
 * -------------------------------------------------------------------------
 */

/** Plugin version. Bump on release. */
define( 'TTHM_AGENT_VERSION', '1.3.0' );

/**
 * Database schema version. Bump only when the table structure changes so the
 * upgrade routine in the activator knows to re-run dbDelta().
 */
define( 'TTHM_AGENT_DB_VERSION', '1.2.0' );

/** Absolute path to this plugin file. */
define( 'TTHM_AGENT_FILE', __FILE__ );

/** Absolute filesystem path to the plugin directory, with trailing slash. */
define( 'TTHM_AGENT_DIR', plugin_dir_path( __FILE__ ) );

/** URL to the plugin directory, with trailing slash. */
define( 'TTHM_AGENT_URL', plugin_dir_url( __FILE__ ) );

/** Plugin basename, e.g. tthm-agent/tthm-agent.php. */
define( 'TTHM_AGENT_BASENAME', plugin_basename( __FILE__ ) );

/** REST API namespace. */
define( 'TTHM_AGENT_REST_NAMESPACE', 'tthm-agent/v1' );

/**
 * Default Anthropic model. Configurable in Settings; this is the fallback.
 *
 * NOTE: confirm the exact model identifier against the account at
 * console.anthropic.com before go-live. See REVIEW-NEEDED.md.
 */
define( 'TTHM_AGENT_DEFAULT_MODEL', 'claude-sonnet-4-6' );

/** Anthropic Messages API endpoint. */
define( 'TTHM_AGENT_API_ENDPOINT', 'https://api.anthropic.com/v1/messages' );

/** Anthropic API version header value. */
define( 'TTHM_AGENT_API_VERSION', '2023-06-01' );

/*
 * -------------------------------------------------------------------------
 * Loader
 * -------------------------------------------------------------------------
 */

require_once TTHM_AGENT_DIR . 'includes/class-tthm-agent.php';

/*
 * -------------------------------------------------------------------------
 * Activation / deactivation
 * -------------------------------------------------------------------------
 */

/**
 * Runs on activation: create tables, register the CPT so rewrite rules are
 * known, seed default options, then flush rewrite rules.
 */
function tthm_agent_activate() {
	require_once TTHM_AGENT_DIR . 'includes/class-activator.php';
	TTHM_Agent_Activator::activate();
}
register_activation_hook( __FILE__, 'tthm_agent_activate' );

/**
 * Runs on deactivation: flush rewrite rules. Data is preserved; only
 * uninstall.php destroys data.
 */
function tthm_agent_deactivate() {
	require_once TTHM_AGENT_DIR . 'includes/class-activator.php';
	TTHM_Agent_Activator::deactivate();
}
register_deactivation_hook( __FILE__, 'tthm_agent_deactivate' );

/*
 * -------------------------------------------------------------------------
 * Bootstrap
 * -------------------------------------------------------------------------
 */

/**
 * Boot the plugin on plugins_loaded so all WordPress APIs are available.
 *
 * @return TTHM_Agent
 */
function tthm_agent() {
	static $instance = null;
	if ( null === $instance ) {
		$instance = new TTHM_Agent();
		$instance->run();
	}
	return $instance;
}
add_action( 'plugins_loaded', 'tthm_agent' );
