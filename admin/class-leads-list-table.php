<?php
/**
 * Lead inbox list table.
 *
 * @package TTHM_Agent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Renders the lead inbox with filters, bulk status changes, and paging.
 */
class TTHM_Agent_Leads_List_Table extends WP_List_Table {

	/**
	 * Set up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'tthm_lead',
				'plural'   => 'tthm_leads',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Column definitions.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'cb'           => '<input type="checkbox" />',
			'created_at'   => __( 'Date', 'tthm-agent' ),
			'name'         => __( 'Name', 'tthm-agent' ),
			'organization' => __( 'Organization', 'tthm-agent' ),
			'vertical'     => __( 'Vertical', 'tthm-agent' ),
			'trigger_type' => __( 'Trigger', 'tthm-agent' ),
			'status'       => __( 'Status', 'tthm-agent' ),
			'notified'     => __( 'Notified', 'tthm-agent' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array<string,array>
	 */
	protected function get_sortable_columns() {
		return array(
			'created_at' => array( 'created_at', true ),
			'status'     => array( 'status', false ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Lead row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="lead[]" value="%d" />', (int) $item->id );
	}

	/**
	 * Name column with a view action.
	 *
	 * @param object $item Lead row.
	 * @return string
	 */
	protected function column_name( $item ) {
		$view_url = admin_url( 'admin.php?page=' . TTHM_Agent_Admin::PAGE_LEADS . '&lead=' . (int) $item->id );
		$name     = $item->name ? $item->name : ( $item->email ? $item->email : __( '(no name)', 'tthm-agent' ) );

		$actions = array(
			'view' => '<a href="' . esc_url( $view_url ) . '">' . esc_html__( 'View', 'tthm-agent' ) . '</a>',
		);

		return sprintf(
			'<strong><a class="row-title" href="%1$s">%2$s</a></strong>%3$s',
			esc_url( $view_url ),
			esc_html( $name ),
			$this->row_actions( $actions )
		);
	}

	/**
	 * Date column.
	 *
	 * @param object $item Lead row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		$ts = strtotime( $item->created_at . ' UTC' );
		return esc_html( wp_date( 'M j, Y g:i a', $ts ) );
	}

	/**
	 * Status column with a pill.
	 *
	 * @param object $item Lead row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$status = in_array( $item->status, TTHM_Agent_Lead::statuses(), true ) ? $item->status : 'new';
		return '<span class="tthm-status tthm-status-' . esc_attr( $status ) . '">' . esc_html( ucfirst( $status ) ) . '</span>';
	}

	/**
	 * Notified column.
	 *
	 * @param object $item Lead row.
	 * @return string
	 */
	protected function column_notified( $item ) {
		if ( ! empty( $item->notified_at ) ) {
			return '<span class="dashicons dashicons-yes" style="color:#0a0;" title="' . esc_attr__( 'Email sent', 'tthm-agent' ) . '"></span>';
		}
		return '<span class="dashicons dashicons-warning" style="color:#b32d2e;" title="' . esc_attr__( 'Email failed or pending', 'tthm-agent' ) . '"></span>';
	}

	/**
	 * Fallback column renderer.
	 *
	 * @param object $item        Lead row.
	 * @param string $column_name Column key.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		$value = isset( $item->$column_name ) ? $item->$column_name : '';
		return $value ? esc_html( $value ) : '—';
	}

	/**
	 * Bulk actions.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return array(
			'set_new'       => __( 'Mark New', 'tthm-agent' ),
			'set_contacted' => __( 'Mark Contacted', 'tthm-agent' ),
			'set_closed'    => __( 'Mark Closed', 'tthm-agent' ),
		);
	}

	/**
	 * Status filter links above the table.
	 *
	 * @return array<string,string>
	 */
	protected function get_views() {
		$base    = admin_url( 'admin.php?page=' . TTHM_Agent_Admin::PAGE_LEADS );
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		global $wpdb;
		$table = TTHM_Agent_Lead::table();
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$views = array();
		$views['all'] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
			esc_url( $base ),
			'' === $current ? ' class="current"' : '',
			esc_html__( 'All', 'tthm-agent' ),
			$total
		);

		foreach ( TTHM_Agent_Lead::statuses() as $status ) {
			$count = TTHM_Agent_Lead::count_by_status( $status );
			$views[ $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', $status, $base ) ),
				$current === $status ? ' class="current"' : '',
				esc_html( ucfirst( $status ) ),
				$count
			);
		}
		return $views;
	}

	/**
	 * Handle bulk status changes.
	 */
	public function process_bulk_action() {
		$action = $this->current_action();
		if ( ! $action ) {
			return;
		}

		// WP_List_Table bulk nonce.
		check_admin_referer( 'bulk-' . $this->_args['plural'] );

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$map = array(
			'set_new'       => 'new',
			'set_contacted' => 'contacted',
			'set_closed'    => 'closed',
		);
		if ( ! isset( $map[ $action ] ) ) {
			return;
		}

		$ids = isset( $_REQUEST['lead'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['lead'] ) ) : array();
		foreach ( $ids as $id ) {
			if ( $id ) {
				TTHM_Agent_Lead::update_status( $id, $map[ $action ] );
			}
		}
	}

	/**
	 * Load, filter, sort, and paginate the leads.
	 */
	public function prepare_items() {
		global $wpdb;
		$table = TTHM_Agent_Lead::table();

		$this->process_bulk_action();

		$per_page     = 25;
		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;

		// Filter.
		$where  = '1=1';
		$params = array();
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $status, TTHM_Agent_Lead::statuses(), true ) ) {
			$where   .= ' AND status = %s';
			$params[] = $status;
		}

		// Sort (whitelist).
		$orderby      = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$allowed_cols = array( 'created_at', 'status' );
		if ( ! in_array( $orderby, $allowed_cols, true ) ) {
			$orderby = 'created_at';
		}
		$order = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
		$total     = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$params ? $wpdb->prepare( $count_sql, $params ) : $count_sql // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;
		// $orderby and $order are whitelisted above.
		$items = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				$list_params
			)
		);

		$this->items = (array) $items;

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			)
		);

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);
	}

	/**
	 * Message when there are no leads.
	 */
	public function no_items() {
		esc_html_e( 'No leads yet. Qualified conversations will appear here.', 'tthm-agent' );
	}
}
