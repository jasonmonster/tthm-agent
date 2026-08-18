<?php
/**
 * Admin: menus, settings persistence, asset enqueue, and page rendering.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires up every wp-admin surface the plugin owns.
 */
class TTHM_Agent_Admin {

	const MENU_SLUG      = 'tthm-agent';
	const PAGE_LEADS     = 'tthm-agent-leads';
	const PAGE_CONVOS    = 'tthm-agent-conversations';
	const PAGE_PROMPTS   = 'tthm-agent-prompts';
	const PAGE_SETTINGS  = 'tthm-agent-settings';
	const PAGE_USAGE     = 'tthm-agent-usage';

	/**
	 * Register top-level menu + submenus.
	 */
	public function register_menu() {
		$rep_cap   = TTHM_Agent_Settings::internal_capability();
		$admin_cap = 'manage_options';

		add_menu_page(
			__( 'TTHM Agent', 'tthm-agent' ),
			__( 'TTHM Agent', 'tthm-agent' ),
			$rep_cap,
			self::MENU_SLUG,
			array( $this, 'render_sales_tool' ),
			'dashicons-format-chat',
			57
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Sales Tool', 'tthm-agent' ),
			__( 'Sales Tool', 'tthm-agent' ),
			$rep_cap,
			self::MENU_SLUG,
			array( $this, 'render_sales_tool' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Leads', 'tthm-agent' ),
			$this->leads_menu_label(),
			$admin_cap,
			self::PAGE_LEADS,
			array( $this, 'render_leads' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Conversations', 'tthm-agent' ),
			__( 'Conversations', 'tthm-agent' ),
			$admin_cap,
			self::PAGE_CONVOS,
			array( $this, 'render_conversations' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'System Prompts', 'tthm-agent' ),
			__( 'System Prompts', 'tthm-agent' ),
			$admin_cap,
			self::PAGE_PROMPTS,
			array( $this, 'render_prompts' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Usage & Cost', 'tthm-agent' ),
			__( 'Usage & Cost', 'tthm-agent' ),
			$admin_cap,
			self::PAGE_USAGE,
			array( $this, 'render_usage' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'tthm-agent' ),
			__( 'Settings', 'tthm-agent' ),
			$admin_cap,
			self::PAGE_SETTINGS,
			array( $this, 'render_settings' )
		);
	}

	/**
	 * Leads menu label with an unnotified badge when relevant.
	 *
	 * @return string
	 */
	private function leads_menu_label() {
		$unnotified = TTHM_Agent_Lead::count_unnotified();
		$label      = __( 'Leads', 'tthm-agent' );
		if ( $unnotified > 0 ) {
			$label .= ' <span class="awaiting-mod"><span class="pending-count">' . (int) $unnotified . '</span></span>';
		}
		return $label;
	}

	/**
	 * Register admin-post save handlers and settings.
	 */
	public function register_settings() {
		add_action( 'admin_post_tthm_agent_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_tthm_agent_save_prompts', array( $this, 'handle_save_prompts' ) );
		add_action( 'admin_post_tthm_agent_export_leads', array( $this, 'handle_export_leads' ) );
		add_action( 'admin_post_tthm_agent_update_lead', array( $this, 'handle_update_lead' ) );
		add_action( 'admin_post_tthm_agent_clear_log', array( $this, 'handle_clear_log' ) );
	}

	/**
	 * Empty the diagnostic log.
	 */
	public function handle_clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'tthm-agent' ) );
		}
		check_admin_referer( 'tthm_agent_clear_log' );

		TTHM_Agent_Log::clear();

		$this->redirect_with_notice( self::PAGE_SETTINGS, 'log_cleared' );
	}

	/**
	 * Enqueue admin CSS/JS on plugin pages only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'tthm-agent' ) ) {
			return;
		}

		wp_enqueue_style(
			'tthm-agent-admin',
			TTHM_AGENT_URL . 'admin/css/admin.css',
			array(),
			TTHM_AGENT_VERSION
		);

		wp_enqueue_script(
			'tthm-agent-admin',
			TTHM_AGENT_URL . 'admin/js/admin.js',
			array( 'wp-api-fetch' ),
			TTHM_AGENT_VERSION,
			true
		);
		wp_localize_script(
			'tthm-agent-admin',
			'TTHMAgentAdmin',
			array(
				'restUrl' => esc_url_raw( rest_url( TTHM_AGENT_REST_NAMESPACE ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
			)
		);

		// Sales tool page also needs its own script.
		if ( false !== strpos( (string) $hook, 'toplevel_page_' . self::MENU_SLUG ) || 'toplevel_page_' . self::MENU_SLUG === $hook ) {
			wp_enqueue_script(
				'tthm-agent-sales-tool',
				TTHM_AGENT_URL . 'admin/js/sales-tool.js',
				array( 'wp-api-fetch' ),
				TTHM_AGENT_VERSION,
				true
			);
			wp_localize_script(
				'tthm-agent-sales-tool',
				'TTHMAgentSalesTool',
				array(
					'restUrl' => esc_url_raw( rest_url( TTHM_AGENT_REST_NAMESPACE . '/internal/query' ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
				)
			);
		}
	}

	/**
	 * Add a Settings link on the plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE_SETTINGS ) ) . '">' . esc_html__( 'Settings', 'tthm-agent' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Save handlers
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Persist the settings form.
	 */
	public function handle_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'tthm-agent' ) );
		}
		check_admin_referer( 'tthm_agent_save_settings' );

		$in  = wp_unslash( $_POST );
		$out = TTHM_Agent_Settings::defaults();

		$out['model']             = isset( $in['model'] ) ? sanitize_text_field( $in['model'] ) : TTHM_AGENT_DEFAULT_MODEL;
		$out['max_tokens']        = isset( $in['max_tokens'] ) ? max( 128, min( 8192, absint( $in['max_tokens'] ) ) ) : 1024;
		$out['notify_recipients'] = isset( $in['notify_recipients'] ) ? sanitize_textarea_field( $in['notify_recipients'] ) : get_option( 'admin_email' );
		$out['widget_enabled']    = ! empty( $in['widget_enabled'] ) ? 1 : 0;
		$out['widget_display']    = ( isset( $in['widget_display'] ) && in_array( $in['widget_display'], array( 'all', 'allowlist', 'denylist' ), true ) ) ? $in['widget_display'] : 'all';
		$out['widget_position']   = ( isset( $in['widget_position'] ) && 'bottom-left' === $in['widget_position'] ) ? 'bottom-left' : 'bottom-right';
		$out['widget_accent']     = isset( $in['widget_accent'] ) ? sanitize_hex_color( $in['widget_accent'] ) : '#0b5cad';
		if ( empty( $out['widget_accent'] ) ) {
			$out['widget_accent'] = '#0b5cad';
		}
		$out['widget_title']    = isset( $in['widget_title'] ) ? sanitize_text_field( $in['widget_title'] ) : '';
		$out['widget_greeting'] = isset( $in['widget_greeting'] ) ? sanitize_textarea_field( $in['widget_greeting'] ) : '';
		$out['internal_min_cap'] = isset( $in['internal_min_cap'] ) ? sanitize_key( $in['internal_min_cap'] ) : 'edit_posts';

		// Page directory. Kept as raw text so a bad line is visible and fixable
		// rather than silently dropped on save; parsing filters it at read time.
		$out['page_directory'] = isset( $in['page_directory'] )
			? sanitize_textarea_field( $in['page_directory'] )
			: TTHM_Agent_Settings::default_page_directory();

		$out['nudge_enabled'] = ! empty( $in['nudge_enabled'] ) ? 1 : 0;
		$out['nudge_turns']   = isset( $in['nudge_turns'] ) ? max( 1, min( 50, absint( $in['nudge_turns'] ) ) ) : 5;

		foreach ( array( 'rate_input', 'rate_output', 'rate_cache_write', 'rate_cache_read' ) as $rate ) {
			$out[ $rate ] = isset( $in[ $rate ] ) ? max( 0, (float) $in[ $rate ] ) : TTHM_Agent_Settings::defaults()[ $rate ];
		}

		$out['budget_monthly'] = isset( $in['budget_monthly'] ) ? max( 0, (float) $in['budget_monthly'] ) : 0;
		$out['budget_daily']   = isset( $in['budget_daily'] ) ? max( 0, (float) $in['budget_daily'] ) : 0;
		$out['budget_alerts']  = isset( $in['budget_alerts'] ) ? sanitize_text_field( $in['budget_alerts'] ) : '50, 80, 100';
		$out['budget_email']   = isset( $in['budget_email'] ) ? sanitize_textarea_field( $in['budget_email'] ) : get_option( 'admin_email' );

		// 0 means the key never expires. Capped at two years so a typo cannot
		// quietly disable the warning for a decade.
		$out['key_lifetime_days'] = isset( $in['key_lifetime_days'] ) ? max( 0, min( 730, absint( $in['key_lifetime_days'] ) ) ) : 30;

		// Page allowlist/denylist: comma/space separated post IDs.
		$pages = array();
		if ( isset( $in['widget_pages'] ) ) {
			foreach ( preg_split( '/[\s,]+/', (string) $in['widget_pages'] ) as $pid ) {
				$pid = absint( $pid );
				if ( $pid ) {
					$pages[] = $pid;
				}
			}
		}
		$out['widget_pages'] = array_values( array_unique( $pages ) );

		update_option( TTHM_Agent_Settings::OPT_SETTINGS, $out );

		// API key: only overwrite when a new value is supplied.
		if ( isset( $in['api_key'] ) ) {
			$new_key = trim( (string) $in['api_key'] );
			if ( '' !== $new_key && false === strpos( $new_key, '•' ) ) {
				TTHM_Agent_Crypto::store_api_key( $new_key );
			}
		}
		// Explicit clear.
		if ( ! empty( $in['api_key_clear'] ) ) {
			TTHM_Agent_Crypto::store_api_key( '' );
		}

		$this->redirect_with_notice( self::PAGE_SETTINGS, 'saved' );
	}

	/**
	 * Persist the system prompts.
	 */
	public function handle_save_prompts() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'tthm-agent' ) );
		}
		check_admin_referer( 'tthm_agent_save_prompts' );

		$in = wp_unslash( $_POST );

		if ( isset( $in['public_persona'] ) ) {
			update_option( TTHM_Agent_Settings::OPT_PUBLIC_PERSONA, sanitize_textarea_field( $in['public_persona'] ) );
		}
		if ( isset( $in['internal_persona'] ) ) {
			update_option( TTHM_Agent_Settings::OPT_INTERNAL_PERSONA, sanitize_textarea_field( $in['internal_persona'] ) );
		}

		$this->redirect_with_notice( self::PAGE_PROMPTS, 'saved' );
	}

	/**
	 * Handle a single lead status update from the detail view.
	 */
	public function handle_update_lead() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'tthm-agent' ) );
		}
		check_admin_referer( 'tthm_agent_update_lead' );

		$id     = isset( $_POST['lead_id'] ) ? absint( wp_unslash( $_POST['lead_id'] ) ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';

		if ( $id && in_array( $status, TTHM_Agent_Lead::statuses(), true ) ) {
			TTHM_Agent_Lead::update_status( $id, $status );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_LEADS . '&lead=' . $id . '&updated=1' ) );
		exit;
	}

	/**
	 * Stream all leads as CSV.
	 */
	public function handle_export_leads() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'tthm-agent' ) );
		}
		check_admin_referer( 'tthm_agent_export_leads' );

		global $wpdb;
		$table = TTHM_Agent_Lead::table();
		$rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=tthm-leads-' . gmdate( 'Ymd-His' ) . '.csv' );

		$fh      = fopen( 'php://output', 'w' );
		$columns = array( 'id', 'created_at', 'name', 'email', 'phone', 'organization', 'vertical', 'trigger_type', 'status', 'notified_at', 'summary', 'conversation_id' );
		fputcsv( $fh, $columns );
		foreach ( (array) $rows as $row ) {
			$line = array();
			foreach ( $columns as $col ) {
				$line[] = isset( $row[ $col ] ) ? $row[ $col ] : '';
			}
			fputcsv( $fh, $line );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Redirect back to a plugin page with a status notice flag.
	 *
	 * @param string $page   Page slug.
	 * @param string $notice Notice key.
	 */
	private function redirect_with_notice( $page, $notice ) {
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page . '&notice=' . $notice ) );
		exit;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Page renderers (delegate to view files)
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Render the Sales Tool page.
	 */
	public function render_sales_tool() {
		require TTHM_AGENT_DIR . 'admin/views/sales-tool.php';
	}

	/**
	 * Render the Leads page (list or single detail).
	 */
	public function render_leads() {
		require TTHM_AGENT_DIR . 'admin/views/leads.php';
	}

	/**
	 * Render the Conversations page.
	 */
	public function render_conversations() {
		require TTHM_AGENT_DIR . 'admin/views/conversations.php';
	}

	/**
	 * Render the System Prompts page.
	 */
	public function render_prompts() {
		require TTHM_AGENT_DIR . 'admin/views/prompts.php';
	}

	/**
	 * Render the Settings page.
	 */
	public function render_settings() {
		require TTHM_AGENT_DIR . 'admin/views/settings.php';
	}

	/**
	 * Render the Usage & Cost page.
	 */
	public function render_usage() {
		require TTHM_AGENT_DIR . 'admin/views/usage.php';
	}

	/**
	 * Warn in wp-admin as the API key approaches, or passes, its expiry.
	 *
	 * The clock starts when a key is saved and resets whenever one is replaced,
	 * so nobody has to remember a date. A rejection reported by the API outranks
	 * the calendar: a key can be revoked early.
	 */
	public function key_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! TTHM_Agent_Crypto::has_api_key() ) {
			return;
		}

		$settings = admin_url( 'admin.php?page=' . self::PAGE_SETTINGS );

		if ( TTHM_Agent_Settings::key_rejected() ) {
			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'The Anthropic API rejected TTHM Agent\'s key.', 'tthm-agent' ),
				esc_html__( 'It has most likely expired or been revoked, and the agent cannot answer until it is replaced.', 'tthm-agent' ),
				esc_url( $settings ),
				esc_html__( 'Paste a new key', 'tthm-agent' )
			);
			return;
		}

		$remaining = TTHM_Agent_Settings::key_days_remaining();
		if ( is_null( $remaining ) ) {
			return;
		}

		if ( $remaining < 0 ) {
			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'TTHM Agent\'s API key has passed its expiry date.', 'tthm-agent' ),
				esc_html(
					sprintf(
						/* translators: %d: days. */
						_n( 'It was due to expire %d day ago. If the agent has stopped answering, this is why.', 'It was due to expire %d days ago. If the agent has stopped answering, this is why.', abs( $remaining ), 'tthm-agent' ),
						abs( $remaining )
					)
				),
				esc_url( $settings ),
				esc_html__( 'Paste a new key', 'tthm-agent' )
			);
			return;
		}

		if ( ! TTHM_Agent_Settings::key_expiring_soon() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: 1: days remaining, 2: date. */
					_n( 'TTHM Agent\'s API key expires in %1$d day, on %2$s.', 'TTHM Agent\'s API key expires in %1$d days, on %2$s.', $remaining, 'tthm-agent' ),
					$remaining,
					date_i18n( get_option( 'date_format' ), TTHM_Agent_Settings::key_expires_at() )
				)
			),
			esc_url( $settings ),
			esc_html__( 'Rotate it in Settings', 'tthm-agent' )
		);
	}

	/**
	 * Warn in wp-admin once spend crosses a configured threshold.
	 *
	 * Shown on every admin screen rather than only the plugin's own pages: an
	 * agent that has stopped answering is not something to discover by chance.
	 */
	public function budget_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$limit = TTHM_Agent_Settings::budget_monthly();
		$daily = TTHM_Agent_Settings::budget_daily();
		if ( $limit <= 0 && $daily <= 0 ) {
			return;
		}

		$state = TTHM_Agent_Budget::state();
		$link  = admin_url( 'admin.php?page=' . self::PAGE_USAGE );

		if ( $state['over'] ) {
			$which = TTHM_Agent_Budget::blocking_limit( $state );
			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'TTHM Agent has stopped answering.', 'tthm-agent' ),
				esc_html(
					sprintf(
						/* translators: 1: monthly or daily, 2: spend, 3: limit. */
						__( 'The %1$s API budget is spent ($%2$s of $%3$s). The public widget is taking contact details only, and the internal Sales Tool is paused.', 'tthm-agent' ),
						$which,
						number_format( 'daily' === $which ? $state['day_cost'] : $state['month_cost'], 2 ),
						number_format( 'daily' === $which ? $state['day_limit'] : $state['month_limit'], 2 )
					)
				),
				esc_url( $link ),
				esc_html__( 'Usage & Cost', 'tthm-agent' )
			);
			return;
		}

		$thresholds = TTHM_Agent_Settings::budget_alert_thresholds();
		$warn_at    = ! empty( $thresholds ) ? min( $thresholds ) : 80;

		if ( $limit > 0 && $state['month_pct'] >= $warn_at ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
				esc_html(
					sprintf(
						/* translators: 1: percentage, 2: spend, 3: budget. */
						__( 'TTHM Agent has used %1$s%% of this month\'s API budget ($%2$s of $%3$s).', 'tthm-agent' ),
						number_format( $state['month_pct'], 1 ),
						number_format( $state['month_cost'], 2 ),
						number_format( $state['month_limit'], 2 )
					)
				),
				esc_url( $link ),
				esc_html__( 'Usage & Cost', 'tthm-agent' )
			);
		}
	}

	/**
	 * Print an admin notice for a known notice key.
	 *
	 * @param string $key Notice key from the query string.
	 */
	public static function print_notice( $key ) {
		if ( 'saved' === $key ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Changes saved.', 'tthm-agent' ) . '</p></div>';
		}
		if ( 'log_cleared' === $key ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Diagnostic log cleared.', 'tthm-agent' ) . '</p></div>';
		}
	}
}
