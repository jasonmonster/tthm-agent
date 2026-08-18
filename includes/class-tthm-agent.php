<?php
/**
 * Main plugin class: dependency loading and hook registration.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orchestrates the plugin. Requires all class files and wires up the
 * WordPress hooks that each subsystem needs. Deliberately thin: the real work
 * lives in the individual classes.
 */
final class TTHM_Agent {

	/**
	 * Knowledge base handler.
	 *
	 * @var TTHM_Agent_KB
	 */
	public $kb;

	/**
	 * REST API handler.
	 *
	 * @var TTHM_Agent_REST_API
	 */
	public $rest;

	/**
	 * Admin handler.
	 *
	 * @var TTHM_Agent_Admin|null
	 */
	public $admin;

	/**
	 * Public/front-end handler.
	 *
	 * @var TTHM_Agent_Public
	 */
	public $public;

	/**
	 * Load dependencies. Hooks are registered in run().
	 */
	public function __construct() {
		$this->load_dependencies();
	}

	/**
	 * Require every class file the plugin needs.
	 */
	private function load_dependencies() {
		$includes = TTHM_AGENT_DIR . 'includes/';

		require_once $includes . 'class-log.php';
		require_once $includes . 'class-settings.php';
		require_once $includes . 'class-activator.php';
		require_once $includes . 'class-crypto.php';
		require_once $includes . 'class-kb.php';
		require_once $includes . 'class-prompt-builder.php';
		require_once $includes . 'class-anthropic-client.php';
		require_once $includes . 'class-rate-limiter.php';
		require_once $includes . 'class-budget.php';
		require_once $includes . 'class-conversation.php';
		require_once $includes . 'class-lead.php';
		require_once $includes . 'class-rest-api.php';

		require_once TTHM_AGENT_DIR . 'public/class-public.php';

		if ( is_admin() ) {
			require_once TTHM_AGENT_DIR . 'admin/class-admin.php';
		}
	}

	/**
	 * Register hooks and instantiate subsystems.
	 */
	public function run() {
		// Run any pending database upgrade (covers sites updated without a
		// re-activation, e.g. deploy-by-git-pull).
		add_action( 'init', array( 'TTHM_Agent_Activator', 'maybe_upgrade' ), 1 );

		// Knowledge base: CPT, taxonomy, meta.
		$this->kb = new TTHM_Agent_KB();
		add_action( 'init', array( $this->kb, 'register' ) );
		add_action( 'admin_init', array( $this->kb, 'ensure_default_terms' ) );
		add_action( 'add_meta_boxes', array( $this->kb, 'register_meta_boxes' ) );
		add_action( 'save_post_tthm_kb', array( $this->kb, 'save_meta' ), 10, 2 );

		// REST API.
		$this->rest = new TTHM_Agent_REST_API();
		add_action( 'rest_api_init', array( $this->rest, 'register_routes' ) );

		// Front-end widget.
		$this->public = new TTHM_Agent_Public();
		add_action( 'wp_enqueue_scripts', array( $this->public, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this->public, 'render_root' ) );

		// Admin.
		if ( is_admin() ) {
			$this->admin = new TTHM_Agent_Admin();
			add_action( 'admin_menu', array( $this->admin, 'register_menu' ) );
			add_action( 'admin_init', array( $this->admin, 'register_settings' ) );
			add_action( 'admin_enqueue_scripts', array( $this->admin, 'enqueue_assets' ) );
			add_action( 'admin_notices', array( $this->admin, 'key_notice' ) );
			add_action( 'admin_notices', array( $this->admin, 'budget_notice' ) );
			add_filter(
				'plugin_action_links_' . TTHM_AGENT_BASENAME,
				array( $this->admin, 'action_links' )
			);
		}

		// Translations.
		add_action( 'init', array( $this, 'load_textdomain' ) );
	}

	/**
	 * Load the plugin text domain.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'tthm-agent',
			false,
			dirname( TTHM_AGENT_BASENAME ) . '/languages'
		);
	}
}
