<?php
/**
 * Leads inbox view: list table, or single-lead detail.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$lead_id = isset( $_GET['lead'] ) ? absint( wp_unslash( $_GET['lead'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

/*
 * -------------------------------------------------------------------------
 * Single-lead detail
 * -------------------------------------------------------------------------
 */
if ( $lead_id ) {
	$lead = TTHM_Agent_Lead::get( $lead_id );
	if ( ! $lead ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'Lead not found', 'tthm-agent' ) . '</h1></div>';
		return;
	}
	$messages   = TTHM_Agent_Conversation::get_message_rows( (int) $lead->conversation_id );
	$list_url   = admin_url( 'admin.php?page=' . TTHM_Agent_Admin::PAGE_LEADS );
	$current    = in_array( $lead->status, TTHM_Agent_Lead::statuses(), true ) ? $lead->status : 'new';
	$created_ts = strtotime( $lead->created_at . ' UTC' );
	?>
	<div class="wrap tthm-agent-wrap">
		<h1>
			<?php esc_html_e( 'Lead', 'tthm-agent' ); ?> #<?php echo (int) $lead->id; ?>
			<a href="<?php echo esc_url( $list_url ); ?>" class="page-title-action"><?php esc_html_e( 'Back to inbox', 'tthm-agent' ); ?></a>
		</h1>

		<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Lead updated.', 'tthm-agent' ); ?></p></div>
		<?php endif; ?>

		<?php if ( empty( $lead->notified_at ) ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'The notification email for this lead was not sent (failed or pending). Check the mail configuration.', 'tthm-agent' ); ?></p></div>
		<?php endif; ?>

		<div class="tthm-lead-grid">
			<div class="tthm-lead-card">
				<h2><?php esc_html_e( 'Contact', 'tthm-agent' ); ?></h2>
				<table class="widefat striped">
					<tbody>
						<tr><th><?php esc_html_e( 'Name', 'tthm-agent' ); ?></th><td><?php echo esc_html( $lead->name ? $lead->name : '—' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Email', 'tthm-agent' ); ?></th><td><?php echo $lead->email ? '<a href="mailto:' . esc_attr( $lead->email ) . '">' . esc_html( $lead->email ) . '</a>' : '—'; ?></td></tr>
						<tr><th><?php esc_html_e( 'Phone', 'tthm-agent' ); ?></th><td><?php echo esc_html( $lead->phone ? $lead->phone : '—' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Organization', 'tthm-agent' ); ?></th><td><?php echo esc_html( $lead->organization ? $lead->organization : '—' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Vertical', 'tthm-agent' ); ?></th><td><?php echo esc_html( $lead->vertical ? $lead->vertical : '—' ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Trigger', 'tthm-agent' ); ?></th><td><?php echo esc_html( $lead->trigger_type ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Received', 'tthm-agent' ); ?></th><td><?php echo esc_html( wp_date( 'M j, Y g:i a', $created_ts ) ); ?></td></tr>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Summary', 'tthm-agent' ); ?></h2>
				<p><?php echo esc_html( $lead->summary ? $lead->summary : __( '(no summary generated)', 'tthm-agent' ) ); ?></p>

				<h2><?php esc_html_e( 'Status', 'tthm-agent' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tthm_agent_update_lead" />
					<input type="hidden" name="lead_id" value="<?php echo (int) $lead->id; ?>" />
					<?php wp_nonce_field( 'tthm_agent_update_lead' ); ?>
					<select name="status">
						<?php foreach ( TTHM_Agent_Lead::statuses() as $status ) : ?>
							<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $current, $status ); ?>><?php echo esc_html( ucfirst( $status ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Update', 'tthm-agent' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>

			<div class="tthm-lead-card">
				<h2><?php esc_html_e( 'Transcript', 'tthm-agent' ); ?></h2>
				<div class="tthm-transcript">
					<?php if ( empty( $messages ) ) : ?>
						<p><?php esc_html_e( 'No messages recorded.', 'tthm-agent' ); ?></p>
					<?php else : ?>
						<?php foreach ( $messages as $m ) : ?>
							<div class="tthm-msg tthm-msg-<?php echo esc_attr( $m->role ); ?>">
								<span class="tthm-msg-role"><?php echo esc_html( 'assistant' === $m->role ? __( 'Agent', 'tthm-agent' ) : __( 'Prospect', 'tthm-agent' ) ); ?></span>
								<div class="tthm-msg-body"><?php echo nl2br( esc_html( $m->content ) ); ?></div>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
	<?php
	return;
}

/*
 * -------------------------------------------------------------------------
 * List table
 * -------------------------------------------------------------------------
 */
require_once TTHM_AGENT_DIR . 'admin/class-leads-list-table.php';
$table = new TTHM_Agent_Leads_List_Table();
$table->prepare_items();
$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=tthm_agent_export_leads' ), 'tthm_agent_export_leads' );
?>
<div class="wrap tthm-agent-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'TTHM Agent — Leads', 'tthm-agent' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'tthm-agent' ); ?></a>
	<hr class="wp-header-end" />

	<?php $table->views(); ?>

	<form method="get">
		<input type="hidden" name="page" value="<?php echo esc_attr( TTHM_Agent_Admin::PAGE_LEADS ); ?>" />
		<?php
		if ( isset( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ) . '" />'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$table->display();
		?>
	</form>
</div>
