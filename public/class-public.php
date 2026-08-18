<?php
/**
 * Front-end widget: conditional enqueue and root markup.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the public chat widget.
 */
class TTHM_Agent_Public {

	/**
	 * Whether the widget should render on the current request.
	 *
	 * @return bool
	 */
	public function should_display() {
		$s = TTHM_Agent_Settings::all();

		if ( empty( $s['widget_enabled'] ) ) {
			return false;
		}
		if ( is_admin() || is_feed() || is_embed() ) {
			return false;
		}
		// No point loading the widget with no key configured.
		if ( ! TTHM_Agent_Crypto::has_api_key() ) {
			return false;
		}

		$display = isset( $s['widget_display'] ) ? $s['widget_display'] : 'all';
		$pages   = array_map( 'absint', (array) ( isset( $s['widget_pages'] ) ? $s['widget_pages'] : array() ) );
		$current = (int) get_queried_object_id();

		if ( 'allowlist' === $display ) {
			$show = in_array( $current, $pages, true );
		} elseif ( 'denylist' === $display ) {
			$show = ! in_array( $current, $pages, true );
		} else {
			$show = true;
		}

		/**
		 * Filter whether the widget displays on this request.
		 *
		 * @param bool $show    Decision.
		 * @param int  $current Queried object id.
		 */
		return (bool) apply_filters( 'tthm_agent_should_display_widget', $show, $current );
	}

	/**
	 * Enqueue widget assets when appropriate.
	 */
	public function enqueue_assets() {
		if ( ! $this->should_display() ) {
			return;
		}

		$s = TTHM_Agent_Settings::all();

		wp_enqueue_style(
			'tthm-agent-widget',
			TTHM_AGENT_URL . 'public/css/widget.css',
			array(),
			TTHM_AGENT_VERSION
		);

		wp_enqueue_script(
			'tthm-agent-widget',
			TTHM_AGENT_URL . 'public/js/widget.js',
			array(),
			TTHM_AGENT_VERSION,
			true
		);

		wp_localize_script(
			'tthm-agent-widget',
			'TTHMAgent',
			array(
				'restBase'  => esc_url_raw( rest_url( TTHM_AGENT_REST_NAMESPACE ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'title'     => (string) $s['widget_title'],
				'greeting'  => (string) $s['widget_greeting'],
				'accent'    => (string) $s['widget_accent'],
				'position'  => (string) $s['widget_position'],
				'strings'   => array(
					'launcher'       => __( 'Open chat', 'tthm-agent' ),
					'close'          => __( 'Close chat', 'tthm-agent' ),
					'send'           => __( 'Send', 'tthm-agent' ),
					'inputLabel'     => __( 'Type your message', 'tthm-agent' ),
					'placeholder'    => __( 'Type your message…', 'tthm-agent' ),
					'typing'         => __( 'TTHM is typing…', 'tthm-agent' ),
					'error'          => __( 'Something went wrong. Please try again.', 'tthm-agent' ),
					'restart'        => __( 'Start a new chat', 'tthm-agent' ),
					'restartConfirm' => __( 'Start a new chat? This clears the conversation above.', 'tthm-agent' ),
					'restartGo'      => __( 'Start new chat', 'tthm-agent' ),
					'cancel'         => __( 'Cancel', 'tthm-agent' ),
				),
			)
		);
	}

	/**
	 * Print the widget root element in the footer.
	 */
	public function render_root() {
		if ( ! $this->should_display() ) {
			return;
		}
		$s        = TTHM_Agent_Settings::all();
		$position = 'bottom-left' === $s['widget_position'] ? 'bottom-left' : 'bottom-right';
		printf(
			'<div id="tthm-agent-root" class="tthm-agent-root tthm-agent-%s" data-accent="%s"></div>',
			esc_attr( $position ),
			esc_attr( $s['widget_accent'] )
		);
	}
}
