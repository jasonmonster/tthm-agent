<?php
/**
 * Conversation log viewer.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$convo_id  = isset( $_GET['conversation'] ) ? absint( wp_unslash( $_GET['conversation'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$list_url  = admin_url( 'admin.php?page=' . TTHM_Agent_Admin::PAGE_CONVOS );

/*
 * -------------------------------------------------------------------------
 * Single conversation
 * -------------------------------------------------------------------------
 */
if ( $convo_id ) {
	$convo = TTHM_Agent_Conversation::get( $convo_id );
	if ( ! $convo ) {
		echo '<div class="wrap"><h1>' . esc_html__( 'Conversation not found', 'tthm-agent' ) . '</h1></div>';
		return;
	}
	$messages = TTHM_Agent_Conversation::get_message_rows( $convo_id );
	$in_tok   = 0;
	$out_tok  = 0;
	foreach ( $messages as $m ) {
		$in_tok  += (int) $m->input_tokens;
		$out_tok += (int) $m->output_tokens;
	}
	?>
	<div class="wrap tthm-agent-wrap">
		<h1>
			<?php esc_html_e( 'Conversation', 'tthm-agent' ); ?> #<?php echo (int) $convo->id; ?>
			<a href="<?php echo esc_url( $list_url ); ?>" class="page-title-action"><?php esc_html_e( 'Back to log', 'tthm-agent' ); ?></a>
		</h1>

		<p>
			<span class="tthm-status tthm-status-<?php echo esc_attr( $convo->interface ); ?>"><?php echo esc_html( ucfirst( $convo->interface ) ); ?></span>
			&nbsp;·&nbsp; <?php echo (int) $convo->message_count; ?> <?php esc_html_e( 'messages', 'tthm-agent' ); ?>
			&nbsp;·&nbsp; <?php printf( esc_html__( 'Tokens: %1$d in / %2$d out', 'tthm-agent' ), (int) $in_tok, (int) $out_tok ); ?>
			<?php if ( $convo->qualified ) : ?>
				&nbsp;·&nbsp; <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . TTHM_Agent_Admin::PAGE_LEADS . '&lead=' . (int) $convo->lead_id ) ); ?>"><?php esc_html_e( 'View lead', 'tthm-agent' ); ?></a>
			<?php endif; ?>
		</p>

		<div class="tthm-transcript">
			<?php foreach ( $messages as $m ) : ?>
				<div class="tthm-msg tthm-msg-<?php echo esc_attr( $m->role ); ?>">
					<span class="tthm-msg-role"><?php echo esc_html( 'assistant' === $m->role ? __( 'Agent', 'tthm-agent' ) : __( 'User', 'tthm-agent' ) ); ?></span>
					<div class="tthm-msg-body"><?php echo nl2br( esc_html( $m->content ) ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
	return;
}

/*
 * -------------------------------------------------------------------------
 * List
 * -------------------------------------------------------------------------
 */
$interface = isset( $_GET['interface'] ) ? sanitize_key( wp_unslash( $_GET['interface'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$paged     = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$per_page  = 25;

$data  = TTHM_Agent_Conversation::list_conversations(
	array(
		'interface' => in_array( $interface, array( 'public', 'internal' ), true ) ? $interface : '',
		'per_page'  => $per_page,
		'page'      => $paged,
	)
);
$items = $data['items'];
$total = $data['total'];
$pages = (int) ceil( $total / $per_page );
?>
<div class="wrap tthm-agent-wrap">
	<h1><?php esc_html_e( 'TTHM Agent — Conversations', 'tthm-agent' ); ?></h1>

	<ul class="subsubsub">
		<li><a href="<?php echo esc_url( $list_url ); ?>" class="<?php echo '' === $interface ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'tthm-agent' ); ?></a> | </li>
		<li><a href="<?php echo esc_url( add_query_arg( 'interface', 'public', $list_url ) ); ?>" class="<?php echo 'public' === $interface ? 'current' : ''; ?>"><?php esc_html_e( 'Public', 'tthm-agent' ); ?></a> | </li>
		<li><a href="<?php echo esc_url( add_query_arg( 'interface', 'internal', $list_url ) ); ?>" class="<?php echo 'internal' === $interface ? 'current' : ''; ?>"><?php esc_html_e( 'Internal', 'tthm-agent' ); ?></a></li>
	</ul>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'ID', 'tthm-agent' ); ?></th>
				<th><?php esc_html_e( 'Interface', 'tthm-agent' ); ?></th>
				<th><?php esc_html_e( 'Messages', 'tthm-agent' ); ?></th>
				<th><?php esc_html_e( 'Qualified', 'tthm-agent' ); ?></th>
				<th><?php esc_html_e( 'Last activity', 'tthm-agent' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $items ) ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No conversations yet.', 'tthm-agent' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $items as $c ) : ?>
					<tr>
						<td><a href="<?php echo esc_url( add_query_arg( 'conversation', (int) $c->id, $list_url ) ); ?>">#<?php echo (int) $c->id; ?></a></td>
						<td><?php echo esc_html( ucfirst( $c->interface ) ); ?></td>
						<td><?php echo (int) $c->message_count; ?></td>
						<td><?php echo $c->qualified ? esc_html__( 'Yes', 'tthm-agent' ) : '—'; ?></td>
						<td><?php echo esc_html( wp_date( 'M j, Y g:i a', strtotime( $c->last_activity . ' UTC' ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $pages > 1 ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%', $interface ? add_query_arg( 'interface', $interface, $list_url ) : $list_url ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $pages,
						'prev_text' => '‹',
						'next_text' => '›',
					)
				)
			);
			?>
		</div></div>
	<?php endif; ?>
</div>
