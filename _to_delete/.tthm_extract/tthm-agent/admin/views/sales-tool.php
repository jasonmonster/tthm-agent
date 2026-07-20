<?php
/**
 * Internal sales reference tool: Ask + Draft-a-reply.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( TTHM_Agent_Settings::internal_capability() ) ) {
	return;
}

$has_key      = TTHM_Agent_Crypto::has_api_key();
$kb           = new TTHM_Agent_KB();
$counts       = $kb->counts();
$is_admin     = current_user_can( 'manage_options' );
?>
<div class="wrap tthm-agent-wrap tthm-sales-tool">
	<h1><?php esc_html_e( 'TTHM Sales Tool', 'tthm-agent' ); ?></h1>
	<p class="description"><?php esc_html_e( 'Ask the knowledge base a question, or paste a prospect\'s question and get a draft reply you can edit and send. Answers cite the knowledge entries they come from.', 'tthm-agent' ); ?></p>

	<?php if ( ! $has_key && $is_admin ) : ?>
		<div class="notice notice-error"><p>
			<?php
			printf(
				/* translators: %s: settings link. */
				wp_kses_post( __( 'No API key is configured yet. Add one under <a href="%s">Settings</a> before using the tool.', 'tthm-agent' ) ),
				esc_url( admin_url( 'admin.php?page=' . TTHM_Agent_Admin::PAGE_SETTINGS ) )
			);
			?>
		</p></div>
	<?php elseif ( ! $has_key ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'The tool is not configured yet. Ask an administrator to add the API key.', 'tthm-agent' ); ?></p></div>
	<?php endif; ?>

	<?php if ( 0 === $counts['approved'] && $is_admin ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'No approved knowledge entries yet, so answers will be limited. Approve entries under TTHM Knowledge.', 'tthm-agent' ); ?></p></div>
	<?php endif; ?>

	<div class="tthm-tool-modes">
		<label class="tthm-mode-tab">
			<input type="radio" name="tthm_mode" value="ask" checked /> <?php esc_html_e( 'Ask', 'tthm-agent' ); ?>
		</label>
		<label class="tthm-mode-tab">
			<input type="radio" name="tthm_mode" value="draft" /> <?php esc_html_e( 'Draft a reply', 'tthm-agent' ); ?>
		</label>
	</div>

	<div class="tthm-tool-panel">
		<label for="tthm_tool_input" class="screen-reader-text"><?php esc_html_e( 'Your question', 'tthm-agent' ); ?></label>
		<textarea id="tthm_tool_input" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Ask a question, or paste a prospect\'s question to draft a reply…', 'tthm-agent' ); ?>"></textarea>
		<p>
			<button type="button" class="button button-primary" id="tthm_tool_send"><?php esc_html_e( 'Send', 'tthm-agent' ); ?></button>
			<button type="button" class="button" id="tthm_tool_new"><?php esc_html_e( 'New thread', 'tthm-agent' ); ?></button>
			<span class="spinner" id="tthm_tool_spinner" style="float:none;"></span>
		</p>
	</div>

	<div class="tthm-tool-thread" id="tthm_tool_thread" aria-live="polite"></div>
</div>
