<?php
/**
 * System prompts editor view.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$public_persona   = TTHM_Agent_Settings::public_persona();
$internal_persona = TTHM_Agent_Settings::internal_persona();
$notice           = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap tthm-agent-wrap">
	<h1><?php esc_html_e( 'TTHM Agent — System Prompts', 'tthm-agent' ); ?></h1>

	<?php TTHM_Agent_Admin::print_notice( $notice ); ?>

	<div class="notice notice-info">
		<p>
			<strong><?php esc_html_e( 'Placeholder framing.', 'tthm-agent' ); ?></strong>
			<?php esc_html_e( 'These persona/behavior blocks ship with default placeholder text. Review and finalise them with Ian before go-live. Approved knowledge base entries are injected automatically below this framing; you do not paste KB content here.', 'tthm-agent' ); ?>
		</p>
	</div>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="tthm_agent_save_prompts" />
		<?php wp_nonce_field( 'tthm_agent_save_prompts' ); ?>

		<h2><?php esc_html_e( 'Public agent persona', 'tthm-agent' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Front-of-site widget. Knowledgeable, direct, not a salesperson. Qualification instructions and the JSON marker format are appended automatically.', 'tthm-agent' ); ?></p>
		<textarea name="public_persona" rows="14" class="large-text code"><?php echo esc_textarea( $public_persona ); ?></textarea>

		<h2><?php esc_html_e( 'Internal sales tool persona', 'tthm-agent' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Reference desk for reps. Includes objection and qualification entries, cites sources, no lead capture.', 'tthm-agent' ); ?></p>
		<textarea name="internal_persona" rows="14" class="large-text code"><?php echo esc_textarea( $internal_persona ); ?></textarea>

		<?php submit_button( __( 'Save prompts', 'tthm-agent' ) ); ?>
	</form>
</div>
