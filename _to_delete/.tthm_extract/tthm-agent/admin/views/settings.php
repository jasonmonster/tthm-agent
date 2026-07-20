<?php
/**
 * Settings page view.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$s          = TTHM_Agent_Settings::all();
$has_key    = TTHM_Agent_Crypto::has_api_key();
$key_mask   = '••••••••••••••••';
$notice     = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$weak_salts = ! TTHM_Agent_Crypto::has_strong_salts();
?>
<div class="wrap tthm-agent-wrap">
	<h1><?php esc_html_e( 'TTHM Agent — Settings', 'tthm-agent' ); ?></h1>

	<?php TTHM_Agent_Admin::print_notice( $notice ); ?>

	<?php if ( $weak_salts ) : ?>
		<div class="notice notice-warning">
			<p><?php esc_html_e( 'Your wp-config.php authentication salts look like defaults. The API key is encrypted with those salts, so set unique salts for stronger protection.', 'tthm-agent' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="tthm_agent_save_settings" />
		<?php wp_nonce_field( 'tthm_agent_save_settings' ); ?>

		<h2 class="title"><?php esc_html_e( 'API', 'tthm-agent' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="api_key"><?php esc_html_e( 'Anthropic API key', 'tthm-agent' ); ?></label></th>
				<td>
					<input name="api_key" id="api_key" type="password" class="regular-text" autocomplete="off"
						placeholder="<?php echo $has_key ? esc_attr( $key_mask ) : 'sk-ant-...'; ?>" value="" />
					<p class="description">
						<?php
						echo $has_key
							? esc_html__( 'A key is stored (encrypted). Leave blank to keep it, or paste a new key to replace it.', 'tthm-agent' )
							: esc_html__( 'Paste the key from console.anthropic.com. Stored encrypted; never sent to the browser.', 'tthm-agent' );
						?>
					</p>
					<?php if ( $has_key ) : ?>
						<label><input type="checkbox" name="api_key_clear" value="1" /> <?php esc_html_e( 'Remove the stored key', 'tthm-agent' ); ?></label>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="model"><?php esc_html_e( 'Model', 'tthm-agent' ); ?></label></th>
				<td>
					<input name="model" id="model" type="text" class="regular-text" value="<?php echo esc_attr( $s['model'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Confirm the exact model identifier against your Anthropic account. Default:', 'tthm-agent' ); ?> <code><?php echo esc_html( TTHM_AGENT_DEFAULT_MODEL ); ?></code></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="max_tokens"><?php esc_html_e( 'Max tokens per reply', 'tthm-agent' ); ?></label></th>
				<td><input name="max_tokens" id="max_tokens" type="number" min="128" max="8192" step="1" value="<?php echo esc_attr( (string) $s['max_tokens'] ); ?>" class="small-text" /></td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Leads', 'tthm-agent' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="notify_recipients"><?php esc_html_e( 'Notification recipients', 'tthm-agent' ); ?></label></th>
				<td>
					<textarea name="notify_recipients" id="notify_recipients" rows="2" class="large-text"><?php echo esc_textarea( $s['notify_recipients'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Who receives new-lead emails. One address per line or comma-separated.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Public widget', 'tthm-agent' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable widget', 'tthm-agent' ); ?></th>
				<td>
					<label><input type="checkbox" name="widget_enabled" value="1" <?php checked( ! empty( $s['widget_enabled'] ) ); ?> /> <?php esc_html_e( 'Show the chat widget on the front-end', 'tthm-agent' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="widget_title"><?php esc_html_e( 'Header title', 'tthm-agent' ); ?></label></th>
				<td><input name="widget_title" id="widget_title" type="text" class="regular-text" value="<?php echo esc_attr( $s['widget_title'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="widget_greeting"><?php esc_html_e( 'Greeting', 'tthm-agent' ); ?></label></th>
				<td><textarea name="widget_greeting" id="widget_greeting" rows="2" class="large-text"><?php echo esc_textarea( $s['widget_greeting'] ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="widget_position"><?php esc_html_e( 'Position', 'tthm-agent' ); ?></label></th>
				<td>
					<select name="widget_position" id="widget_position">
						<option value="bottom-right" <?php selected( $s['widget_position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom right', 'tthm-agent' ); ?></option>
						<option value="bottom-left" <?php selected( $s['widget_position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom left', 'tthm-agent' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="widget_accent"><?php esc_html_e( 'Accent color', 'tthm-agent' ); ?></label></th>
				<td><input name="widget_accent" id="widget_accent" type="text" class="regular-text" value="<?php echo esc_attr( $s['widget_accent'] ); ?>" placeholder="#0b5cad" /> <span class="description"><?php esc_html_e( 'Hex, e.g. #0b5cad. Pull from the live theme.', 'tthm-agent' ); ?></span></td>
			</tr>
			<tr>
				<th scope="row"><label for="widget_display"><?php esc_html_e( 'Where to show', 'tthm-agent' ); ?></label></th>
				<td>
					<select name="widget_display" id="widget_display">
						<option value="all" <?php selected( $s['widget_display'], 'all' ); ?>><?php esc_html_e( 'All pages', 'tthm-agent' ); ?></option>
						<option value="allowlist" <?php selected( $s['widget_display'], 'allowlist' ); ?>><?php esc_html_e( 'Only these pages (allowlist)', 'tthm-agent' ); ?></option>
						<option value="denylist" <?php selected( $s['widget_display'], 'denylist' ); ?>><?php esc_html_e( 'All pages except these (denylist)', 'tthm-agent' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="widget_pages"><?php esc_html_e( 'Page IDs', 'tthm-agent' ); ?></label></th>
				<td>
					<input name="widget_pages" id="widget_pages" type="text" class="regular-text" value="<?php echo esc_attr( implode( ', ', array_map( 'absint', (array) $s['widget_pages'] ) ) ); ?>" placeholder="12, 45, 78" />
					<p class="description"><?php esc_html_e( 'Comma-separated post/page IDs, used with the allowlist/denylist option above.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Internal tool', 'tthm-agent' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="internal_min_cap"><?php esc_html_e( 'Minimum capability', 'tthm-agent' ); ?></label></th>
				<td>
					<select name="internal_min_cap" id="internal_min_cap">
						<option value="edit_posts" <?php selected( $s['internal_min_cap'], 'edit_posts' ); ?>>edit_posts (<?php esc_html_e( 'Contributor and up', 'tthm-agent' ); ?>)</option>
						<option value="edit_published_posts" <?php selected( $s['internal_min_cap'], 'edit_published_posts' ); ?>>edit_published_posts (<?php esc_html_e( 'Author and up', 'tthm-agent' ); ?>)</option>
						<option value="edit_others_posts" <?php selected( $s['internal_min_cap'], 'edit_others_posts' ); ?>>edit_others_posts (<?php esc_html_e( 'Editor and up', 'tthm-agent' ); ?>)</option>
						<option value="manage_options" <?php selected( $s['internal_min_cap'], 'manage_options' ); ?>>manage_options (<?php esc_html_e( 'Administrator', 'tthm-agent' ); ?>)</option>
					</select>
					<p class="description"><?php esc_html_e( 'Which users can access the internal Sales Tool.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save settings', 'tthm-agent' ) ); ?>
	</form>
</div>
