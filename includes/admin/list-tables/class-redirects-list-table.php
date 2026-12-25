<?php
/**
 * Redirects List Table.
 * Uses WP_List_Table to display redirects in a native UI.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Nexura_Redirects_List_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct( array(
			'singular' => 'redirect',
			'plural'   => 'redirects',
			'ajax'     => false,
		) );
	}

	public function get_columns() {
		$columns = array(
			'cb'          => '<input type="checkbox" />',
			'old_url'     => __( 'Old URL', 'nexura-redirects' ),
			'new_url'     => __( 'New URL', 'nexura-redirects' ),
			'status_code' => __( 'Code', 'nexura-redirects' ),
			'hits'        => __( 'Hits', 'nexura-redirects' ),
			'last_accessed' => __( 'Last Accessed', 'nexura-redirects' ),
		);
		return $columns;
	}

	protected function get_sortable_columns() {
		$sortable_columns = array(
			'old_url'     => array( 'old_url', false ),
			'new_url'     => array( 'new_url', false ),
			'hits'        => array( 'hits', false ),
			'status_code' => array( 'status_code', false ),
		);
		return $sortable_columns;
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'new_url':
			case 'status_code':
			case 'hits':
			case 'last_accessed':
				return esc_html( $item[ $column_name ] );
			default:
				return '';
		}
	}



	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="bulk-delete[]" value="%s" />',
			$item['id']
		);
	}

	protected function column_old_url( $item ) {
		$delete_nonce = wp_create_nonce( 'nexura_delete_redirect' );
		$title = '<strong>' . esc_html( $item['old_url'] ) . '</strong>';
		
		$actions = array(
			'edit'   => sprintf( '<a href="#" class="nexura-inline-edit" data-id="%d">%s</a>', absint( $item['id'] ), esc_html__( 'Edit', 'nexura-redirects' ) ),
			'delete' => sprintf( '<a href="?page=%s&action=%s&redirect=%s&_wpnonce=%s">%s</a>', esc_attr( sanitize_text_field( wp_unslash( /* phpcs:ignore WordPress.Security.NonceVerification.Recommended */ $_REQUEST['page'] ?? '' ) ) ), 'delete', absint( $item['id'] ), $delete_nonce, esc_html__( 'Delete', 'nexura-redirects' ) ),
		);

		return $title . $this->row_actions( $actions );
	}

	/**
	 * Print <option> tags for the supported status codes.
	 *
	 * @param int $selected Selected code.
	 */
	public static function status_options( $selected = 301 ) {
		$codes = array(
			301 => __( '301 - Moved Permanently', 'nexura-redirects' ),
			302 => __( '302 - Found', 'nexura-redirects' ),
			303 => __( '303 - See Other', 'nexura-redirects' ),
			307 => __( '307 - Temporary Redirect', 'nexura-redirects' ),
			308 => __( '308 - Permanent Redirect', 'nexura-redirects' ),
		);
		foreach ( $codes as $code => $label ) {
			printf( '<option value="%d" %s>%s</option>', absint( $code ), selected( (int) $selected, $code, false ), esc_html( $label ) );
		}
	}

	public function single_row( $item ) {
		echo '<tr id="redirect-row-' . absint( $item['id'] ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
		$this->inline_edit_row( $item );
	}

	private function inline_edit_row( $item ) {
		echo '<tr id="edit-redirect-' . absint( $item['id'] ) . '" class="inline-edit-row inline-edit-row-redirect" style="display: none;">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<td colspan="' . (int) $this->get_column_count() . '" class="colspanchange">';
		
		echo '<div class="inline-edit-wrapper" style="padding: 15px; background: #fff; border: 1px solid #c3c4c7; box-shadow: 0 1px 2px rgba(0,0,0,.05);">';
		echo '<fieldset class="inline-edit-col-left" style="margin: 0; padding: 0;">';
		
		echo '<table class="form-table" style="margin: 0;">';
		echo '<tbody>';
		
		// Source URL
		echo '<tr>';
		echo '<th scope="row" style="width: 150px; font-weight: 600; padding: 10px 0;"><label>' . esc_html__( 'Source URL', 'nexura-redirects' ) . '</label></th>';
		echo '<td style="padding: 10px 0;">';
		echo '<div style="margin-bottom: 8px;">';
		echo '<input type="text" name="edit_source_url[' . absint( $item['id'] ) . ']" value="' . esc_attr( $item['old_url'] ) . '" class="regular-text" style="width: 100%; max-width: none;">';
		echo '</div>';
		echo '<label style="font-weight: 600;"><input type="checkbox" name="edit_url_regex[' . absint( $item['id'] ) . ']" value="1" ' . checked( Nexura_Redirects_Helper::is_regex( $item['match_type'] ), true, false ) . '> ' . esc_html__( 'Regular Expression (Regex)', 'nexura-redirects' ) . '</label>';
		echo '</td>';
		echo '</tr>';

		// Target URL
		echo '<tr>';
		echo '<th scope="row" style="font-weight: 600; padding: 10px 0;"><label>' . esc_html__( 'Target URL', 'nexura-redirects' ) . '</label></th>';
		echo '<td style="padding: 10px 0;">';
		echo '<input type="text" name="edit_target_url[' . absint( $item['id'] ) . ']" value="' . esc_attr( $item['new_url'] ) . '" class="regular-text" style="width: 100%; max-width: none;">';
		echo '</td>';
		echo '</tr>';

		// Group
		echo '<tr>';
		echo '<th scope="row" style="font-weight: 600; padding: 10px 0;"><label>' . esc_html__( 'Group', 'nexura-redirects' ) . '</label></th>';
		echo '<td style="padding: 10px 0;">';
		echo '<select name="edit_group_id[' . absint( $item['id'] ) . ']" style="width: 100%; max-width: none;">';
		Nexura_Redirects_Helper::group_options( $item['group_id'] );
		echo '</select>';
		echo '</td>';
		echo '</tr>';
		
		// Status Code
		echo '<tr>';
		echo '<th scope="row" style="font-weight: 600; padding: 10px 0;"><label>' . esc_html__( 'HTTP Code', 'nexura-redirects' ) . '</label></th>';
		echo '<td style="padding: 10px 0;">';
		echo '<select name="edit_status_code[' . absint( $item['id'] ) . ']" style="width: 100%; max-width: none;">';
		self::status_options( $item['status_code'] );
		echo '</select>';
		echo '</td>';
		echo '</tr>';

		echo '</tbody>';
		echo '</table>';
		
		echo '<p class="submit inline-edit-save" style="margin-bottom: 0; padding-bottom: 0;">';
		echo '<button type="button" class="button cancel-inline-edit" data-id="' . absint( $item['id'] ) . '">' . esc_html__( 'Cancel', 'nexura-redirects' ) . '</button> ';
		echo '<button type="submit" name="nexura_edit_redirect" value="' . absint( $item['id'] ) . '" class="button button-primary">' . esc_html__( 'Save', 'nexura-redirects' ) . '</button>';
		wp_nonce_field( 'nexura_edit_redirect_action', 'nexura_edit_redirect_nonce', true, true );
		echo '</p>';
		
		echo '</fieldset>';
		echo '</div>';
		
		echo '</td>';
		echo '</tr>';
	}

	public function get_bulk_actions() {
		$actions = array(
			'bulk-delete' => __( 'Delete', 'nexura-redirects' ),
		);
		return $actions;
	}

	public function prepare_items() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'nexura_redirects';

		$per_page = 20;
		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();

		$this->_column_headers = array( $columns, $hidden, $sortable );

		// Process bulk action
		$this->process_bulk_action();
		Nexura_Redirects_Helper::prepare_list_table_request();

		// Fetch Data
		$where_clauses = array();
		$where_values  = array();
		
		// Search
		if ( ! empty( $_REQUEST['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$search = sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$where_clauses[] = "(old_url LIKE %s OR new_url LIKE %s)";
			$where_values[]  = $like;
			$where_values[]  = $like;
		}

		$where_sql = '';
		if ( ! empty( $where_clauses ) ) {
			$where_sql = ' WHERE ' . implode( ' AND ', $where_clauses );
		}

		// Count total items directly without subquery
		$count_sql = "SELECT COUNT(id) FROM {$table_name}{$where_sql}";
		if ( ! empty( $where_values ) ) {
			/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter */
			$total_items = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $where_values ) );
		} else {
			/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter */
			$total_items = (int) $wpdb->get_var( $count_sql );
		}

		// Sorting
		$orderby = ( isset( $_GET['orderby'] ) ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'id'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order   = ( isset( $_GET['order'] ) ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		
		// Validating orderby and order
		$valid_columns = array( 'old_url', 'new_url', 'hits', 'status_code', 'id' );
		$orderby = in_array( $orderby, $valid_columns, true ) ? $orderby : 'id';
		$order   = ( 'ASC' === strtoupper( $order ) ) ? 'ASC' : 'DESC';

		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;

		$query = "SELECT * FROM {$table_name}{$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$query_params = array_merge( $where_values, array( $per_page, $offset ) );

		/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter */
		$this->items = $wpdb->get_results( $wpdb->prepare( $query, $query_params ), ARRAY_A );

		$this->set_pagination_args( array(
			'total_items' => $total_items,
			'per_page'    => $per_page,
			'total_pages' => ceil( $total_items / $per_page ),
		) );
	}

	/**
	 * Process bulk actions (like delete)
	 */
	private function process_bulk_action() {
		$action = $this->current_action();

		if ( 'delete' === $action || 'bulk-delete' === $action ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}
			$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
			
			// Verify nonce (it could be a single delete or bulk delete)
			if ( 'delete' === $action && ! wp_verify_nonce( $nonce, 'nexura_delete_redirect' ) ) {
				return; // Invalid nonce for single delete
			}
			
			if ( 'bulk-delete' === $action && ! wp_verify_nonce( $nonce, 'bulk-' . $this->_args['plural'] ) ) {
				return; // Invalid nonce for bulk delete
			}

			global $wpdb;
			$table_name = $wpdb->prefix . 'nexura_redirects';

			// Bulk delete uses 'bulk-delete' array, single delete uses 'redirect' query arg
			$redirect_ids = array();
			if ( isset( $_REQUEST['bulk-delete'] ) ) {
				$redirect_ids = array_map( 'absint', (array) wp_unslash( $_REQUEST['bulk-delete'] ) );
			} elseif ( isset( $_REQUEST['redirect'] ) ) {
				$redirect_ids = array( absint( wp_unslash( $_REQUEST['redirect'] ) ) );
			}

			if ( is_array( $redirect_ids ) ) {
				$redirect_ids = array_filter( $redirect_ids );
				if ( ! empty( $redirect_ids ) ) {
					$placeholders = implode( ', ', array_fill( 0, count( $redirect_ids ), '%d' ) );
					/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare */
					$wpdb->query( $wpdb->prepare( "DELETE FROM $table_name WHERE id IN ($placeholders)", ...$redirect_ids ) );
				}
			}
		}
	}
}
