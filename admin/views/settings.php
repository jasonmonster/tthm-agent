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
				<th scope="row"><label for="key_lifetime_days"><?php esc_html_e( 'Key expires after', 'tthm-agent' ); ?></label></th>
				<td>
					<input name="key_lifetime_days" id="key_lifetime_days" type="number" min="0" max="730" step="1" value="<?php echo esc_attr( (string) $s['key_lifetime_days'] ); ?>" class="small-text" />
					<?php esc_html_e( 'days', 'tthm-agent' ); ?>
					<p class="description">
						<?php esc_html_e( 'Match this to the expiry set on the key in the Anthropic Console. The clock starts when a key is saved here and resets every time one is replaced, so rotating is all anyone has to remember. Set 0 if the key never expires.', 'tthm-agent' ); ?>
					</p>
					<?php
					$key_set     = TTHM_Agent_Settings::key_set_at();
					$key_expires = TTHM_Agent_Settings::key_expires_at();
					$key_left    = TTHM_Agent_Settings::key_days_remaining();
					$date_format = get_option( 'date_format' );
					?>
					<?php if ( $has_key && TTHM_Agent_Settings::key_rejected() ) : ?>
						<p class="description" style="color:#d63638;">
							<strong><?php esc_html_e( 'The API rejected this key.', 'tthm-agent' ); ?></strong>
							<?php esc_html_e( 'It has most likely expired or been revoked. Paste a replacement above.', 'tthm-agent' ); ?>
						</p>
					<?php elseif ( $has_key && $key_set ) : ?>
						<p class="description">
							<?php
							printf(
								/* translators: %s: date. */
								esc_html__( 'Current key saved on %s.', 'tthm-agent' ),
								esc_html( date_i18n( $date_format, $key_set ) )
							);
							?>
							<?php if ( $key_expires && ! is_null( $key_left ) ) : ?>
								<?php if ( $key_left < 0 ) : ?>
									<strong style="color:#d63638;">
										<?php
										printf(
											/* translators: %s: date. */
											esc_html__( 'Expired on %s.', 'tthm-agent' ),
											esc_html( date_i18n( $date_format, $key_expires ) )
										);
										?>
									</strong>
								<?php else : ?>
									<strong<?php echo TTHM_Agent_Settings::key_expiring_soon() ? ' style="color:#996800;"' : ''; ?>>
										<?php
										printf(
											/* translators: 1: days, 2: date. */
											esc_html( _n( 'Expires in %1$d day, on %2$s.', 'Expires in %1$d days, on %2$s.', $key_left, 'tthm-agent' ) ),
											(int) $key_left,
											esc_html( date_i18n( $date_format, $key_expires ) )
										);
										?>
									</strong>
								<?php endif; ?>
							<?php else : ?>
								<?php esc_html_e( 'No expiry is being tracked.', 'tthm-agent' ); ?>
							<?php endif; ?>
						</p>
					<?php elseif ( $has_key ) : ?>
						<p class="description"><?php esc_html_e( 'This key predates expiry tracking, so there is no start date to count from. Re-saving it starts the clock.', 'tthm-agent' ); ?></p>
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

		<h2 class="title"><?php esc_html_e( 'Learn-more page directory', 'tthm-agent' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="page_directory"><?php esc_html_e( 'Pages Theo may link to', 'tthm-agent' ); ?></label></th>
				<td>
					<textarea name="page_directory" id="page_directory" rows="12" class="large-text code"><?php echo esc_textarea( $s['page_directory'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'One page per line, as "Label | URL". Theo may only link to URLs listed here, which is what stops him inventing a plausible-looking address. Lines starting with # are ignored, and any line without a valid http(s) URL is skipped.', 'tthm-agent' ); ?>
					</p>
					<?php
					$parsed_pages = TTHM_Agent_Settings::page_directory();
					$dir_lines    = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['page_directory'] ) ) );
					$line_count   = count( $dir_lines );
					?>
					<p class="description">
						<strong><?php echo esc_html( sprintf( /* translators: 1: usable count, 2: total lines. */ __( '%1$d of %2$d lines are usable.', 'tthm-agent' ), count( $parsed_pages ), $line_count ) ); ?></strong>
						<?php if ( count( $parsed_pages ) < $line_count ) : ?>
							<?php esc_html_e( 'Check the skipped lines for a missing pipe or a malformed URL.', 'tthm-agent' ); ?>
						<?php endif; ?>
					</p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Engagement nudge', 'tthm-agent' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Offer a handoff', 'tthm-agent' ); ?></th>
				<td>
					<label><input type="checkbox" name="nudge_enabled" value="1" <?php checked( ! empty( $s['nudge_enabled'] ) ); ?> /> <?php esc_html_e( 'After a sustained conversation, invite the visitor to connect with the team', 'tthm-agent' ); ?></label>
					<p class="description"><?php esc_html_e( 'Fires once per conversation and never creates a lead on its own. A lead is recorded only when the visitor actually shares contact details, and those are tagged engaged_session so sales can tell them apart.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="nudge_turns"><?php esc_html_e( 'After this many exchanges', 'tthm-agent' ); ?></label></th>
				<td>
					<input name="nudge_turns" id="nudge_turns" type="number" min="1" max="50" step="1" value="<?php echo esc_attr( (string) $s['nudge_turns'] ); ?>" class="small-text" />
					<p class="description"><?php esc_html_e( 'Counted by the plugin rather than the model, so it is exact. The conversation still wraps up with a handoff at the hard cap of 20 exchanges.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Budget & alerts', 'tthm-agent' ); ?></h2>
		<p class="description" style="max-width:44em;">
			<?php esc_html_e( 'Spend is calculated from the tokens the plugin records, priced with the rates below. It tracks your Anthropic bill closely but will not match it exactly, since the same key may be used elsewhere. Current spend is on the Usage & Cost screen.', 'tthm-agent' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="budget_monthly"><?php esc_html_e( 'Monthly budget', 'tthm-agent' ); ?></label></th>
				<td>
					$ <input name="budget_monthly" id="budget_monthly" type="number" min="0" step="0.01" value="<?php echo esc_attr( (string) $s['budget_monthly'] ); ?>" class="small-text" />
					<p class="description"><?php esc_html_e( 'Resets on the 1st, matching how Anthropic bills. Leave at 0 for no limit.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="budget_daily"><?php esc_html_e( 'Daily cap', 'tthm-agent' ); ?></label></th>
				<td>
					$ <input name="budget_daily" id="budget_daily" type="number" min="0" step="0.01" value="<?php echo esc_attr( (string) $s['budget_daily'] ); ?>" class="small-text" />
					<p class="description"><?php esc_html_e( 'A brake on a bad day, so a bot cannot burn the whole month in an afternoon. Leave at 0 for no limit.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="budget_alerts"><?php esc_html_e( 'Warn at', 'tthm-agent' ); ?></label></th>
				<td>
					<input name="budget_alerts" id="budget_alerts" type="text" class="regular-text" value="<?php echo esc_attr( $s['budget_alerts'] ); ?>" placeholder="50, 80, 100" />
					<p class="description"><?php esc_html_e( 'Percentages of the monthly budget. Each one emails once per month, not once per message.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="budget_email"><?php esc_html_e( 'Send warnings to', 'tthm-agent' ); ?></label></th>
				<td>
					<textarea name="budget_email" id="budget_email" rows="2" class="large-text"><?php echo esc_textarea( $s['budget_email'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Kept separate from lead notifications on purpose: whoever handles the bill is not usually who handles the leads.', 'tthm-agent' ); ?></p>
				</td>
			</tr>
		</table>

		<h3><?php esc_html_e( 'Token rates', 'tthm-agent' ); ?></h3>
		<p class="description" style="max-width:44em;">
			<?php esc_html_e( 'US dollars per million tokens. The plugin cannot know what the model you picked costs, so these have to be kept in step with it by hand. Defaults are Claude Sonnet list pricing.', 'tthm-agent' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="rate_input"><?php esc_html_e( 'Input', 'tthm-agent' ); ?></label></th>
				<td>$ <input name="rate_input" id="rate_input" type="number" min="0" step="0.01" value="<?php echo esc_attr( (string) $s['rate_input'] ); ?>" class="small-text" /> <span class="description"><?php esc_html_e( 'per million tokens', 'tthm-agent' ); ?></span></td>
			</tr>
			<tr>
				<th scope="row"><label for="rate_output"><?php esc_html_e( 'Output', 'tthm-agent' ); ?></label></th>
				<td>$ <input name="rate_output" id="rate_output" type="number" min="0" step="0.01" value="<?php echo esc_attr( (string) $s['rate_output'] ); ?>" class="small-text" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="rate_cache_write"><?php esc_html_e( 'Cache write', 'tthm-agent' ); ?></label></th>
				<td>$ <input name="rate_cache_write" id="rate_cache_write" type="number" min="0" step="0.01" value="<?php echo esc_attr( (string) $s['rate_cache_write'] ); ?>" class="small-text" /> <span class="description"><?php esc_html_e( 'typically 1.25x input', 'tthm-agent' ); ?></span></td>
			</tr>
			<tr>
				<th scope="row"><label for="rate_cache_read"><?php esc_html_e( 'Cache read', 'tthm-agent' ); ?></label></th>
				<td>$ <input name="rate_cache_read" id="rate_cache_read" type="number" min="0" step="0.01" value="<?php echo esc_attr( (string) $s['rate_cache_read'] ); ?>" class="small-text" /> <span class="description"><?php esc_html_e( 'typically 0.1x input', 'tthm-agent' ); ?></span></td>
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

	<?php $log_entries = TTHM_Agent_Log::recent( 25 ); ?>

	<h2 class="title"><?php esc_html_e( 'Recent errors', 'tthm-agent' ); ?></h2>
	<p class="description">
		<?php esc_html_e( 'The last 25 problems the agent hit, newest first. An empty list means every request has succeeded since the log was last cleared.', 'tthm-agent' ); ?>
	</p>

	<?php if ( empty( $log_entries ) ) : ?>
		<p><em><?php esc_html_e( 'No errors recorded.', 'tthm-agent' ); ?></em></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col" style="width:14em;"><?php esc_html_e( 'When (UTC)', 'tthm-agent' ); ?></th>
					<th scope="col" style="width:6em;"><?php esc_html_e( 'Level', 'tthm-agent' ); ?></th>
					<th scope="col" style="width:14em;"><?php esc_html_e( 'Event', 'tthm-agent' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Detail', 'tthm-agent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $log_entries as $entry ) : ?>
					<tr>
						<td><?php echo esc_html( isset( $entry['time'] ) ? $entry['time'] : '' ); ?></td>
						<td><?php echo esc_html( isset( $entry['level'] ) ? $entry['level'] : '' ); ?></td>
						<td><code><?php echo esc_html( isset( $entry['event'] ) ? $entry['event'] : '' ); ?></code></td>
						<td>
							<?php
							$context = ( isset( $entry['context'] ) && is_array( $entry['context'] ) ) ? $entry['context'] : array();
							if ( empty( $context ) ) {
								echo '—';
							} else {
								$pairs = array();
								foreach ( $context as $ckey => $cval ) {
									$pairs[] = '<strong>' . esc_html( $ckey ) . ':</strong> ' . esc_html( $cval );
								}
								echo wp_kses_post( implode( '<br />', $pairs ) );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px;">
			<input type="hidden" name="action" value="tthm_agent_clear_log" />
			<?php wp_nonce_field( 'tthm_agent_clear_log' ); ?>
			<?php submit_button( __( 'Clear log', 'tthm-agent' ), 'secondary', 'submit', false ); ?>
		</form>
	<?php endif; ?>
</div>
