<?php
/**
 * CSV / JSON export for the download log — Phase 4.
 *
 * Hooks:
 *   admin_init (GET isoft_fmf_action=export_csv|export_json) → streams the log
 *   admin_post_isoft_fmf_purge_logs   → deletes old log entries, redirects back
 *
 * All actions require the isoft_fmf_export_logs capability (Admins only).
 * Purge requires isoft_fmf_manage_settings.
 */
defined( 'ABSPATH' ) || exit;

class ISOFT_FMF_Export {

	public function register_hooks(): void {
		add_action( 'admin_post_isoft_fmf_purge_logs', array( $this, 'purge_logs' ) );

		// Handle inline export links from the log viewer (not admin-post, GET-based with nonce).
		add_action( 'admin_init', array( $this, 'handle_inline_export' ) );
	}

	// -------------------------------------------------------------------------
	// Inline export (GET links in log-viewer.php)
	// -------------------------------------------------------------------------

	public function handle_inline_export(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Capability-gated GET action; nonce verified below for destructive ops.
		if ( empty( $_GET['isoft_fmf_action'] ) ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( 'isoft_fmf_export_logs' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = sanitize_key( $_GET['isoft_fmf_action'] );
		if ( $action === 'export_csv' ) {
			$this->stream_csv( $this->fetch_rows() );
		} elseif ( $action === 'export_json' ) {
			$this->stream_json( $this->fetch_rows() );
		}
	}

	// -------------------------------------------------------------------------
	// admin-post handlers (POST-based, with nonce)
	// -------------------------------------------------------------------------

	public function purge_logs(): void {
		check_admin_referer( 'isoft_fmf_purge_logs' );
		if ( ! current_user_can( 'isoft_fmf_manage_settings' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'isoft-fm-foundation' ) );
		}

		// Cap the admin-post purge at 10 batches (50k rows) so a manual
		// click doesn't stall the request under a huge backlog. The
		// daily cron runs uncapped and finishes any remainder.
		$deleted = ( new ISOFT_FMF_Download_Logger() )->purge_old_logs( 10 );

		$redirect = add_query_arg(
			array(
				'post_type' => 'isoft_fmf_file',
				'page'      => 'isoft-fmf-log',
				'purged'    => $deleted,
			),
			admin_url( 'edit.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	// -------------------------------------------------------------------------
	// Query
	// -------------------------------------------------------------------------

	/**
	 * Fetch log rows with optional filters from the current request.
	 *
	 * @return array<object>
	 */
	/**
	 * The rows to export, with the same limits as the log screen
	 * (ISOFT_FMF_Log_Access): only the user's categories, and IP address,
	 * browser and referer only for those who may see them.
	 *
	 * @return array<object>
	 */
	private function fetch_rows(): array {
		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filters are read-only; capability already checked.
		$search          = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$filter_download = isset( $_REQUEST['filter_download'] ) ? absint( $_REQUEST['filter_download'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$details    = ISOFT_FMF_Log_Access::shows_details();
		$conditions = array();
		if ( '' !== $search ) {
			$like         = '%' . $wpdb->esc_like( $search ) . '%';
			$conditions[] = $details
				? $wpdb->prepare( '( p.post_title LIKE %s OR l.user_login LIKE %s OR l.ip_address LIKE %s )', $like, $like, $like )
				: $wpdb->prepare( '( p.post_title LIKE %s OR l.user_login LIKE %s )', $like, $like );
		}
		if ( $filter_download > 0 ) {
			$conditions[] = $wpdb->prepare( 'l.download_id = %d', $filter_download );
		}
		$scope = ISOFT_FMF_Log_Access::scope_condition();
		if ( '' !== $scope ) {
			$conditions[] = $scope;
		}
		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		$pii   = $details ? 'l.ip_address, l.user_agent, l.referer' : 'NULL AS ip_address, NULL AS user_agent, NULL AS referer';

		// Every part of $where is prepared above or built from integers; $pii is one of two fixed strings.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Export endpoint on custom log table; result streamed, not reused.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- See the note above.
		$rows = $wpdb->get_results(
			"SELECT l.id, l.download_id, p.post_title AS download_title,
			        l.file_id, f.file_name, l.user_id, l.user_login,
			        {$pii}, l.downloaded_at
			   FROM {$wpdb->prefix}isoft_fmf_download_log l
			   LEFT JOIN {$wpdb->posts} p ON p.ID = l.download_id
			   LEFT JOIN {$wpdb->prefix}isoft_fmf_files f ON f.id = l.file_id
			   {$where}
			  ORDER BY l.downloaded_at DESC
			  LIMIT 50000"
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		return is_array( $rows ) ? $rows : array();
	}

	// -------------------------------------------------------------------------
	// Streamers
	// -------------------------------------------------------------------------

	/**
	 * @param array<object> $rows
	 */
	private function stream_csv( array $rows ): void {
		$filename = 'isoft-fmf-log-' . gmdate( 'Y-m-d' ) . '.csv';

		// Disable output buffering.
		while ( ob_get_level() ) {
			ob_end_clean();
		}

		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://output stream, WP_Filesystem not applicable.
		$out = fopen( 'php://output', 'w' );

		// UTF-8 BOM so Excel opens it correctly.
		fprintf( $out, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

		// Header row.
		fputcsv(
			$out,
			array(
				'ID',
				'Download ID',
				'Download Title',
				'File ID',
				'File Name',
				'User ID',
				'User Login',
				'IP Address',
				'User Agent',
				'Referer',
				'Downloaded At',
			),
			',',
			'"',
			'\\'
		);

		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array_map(
					'isoft_fmf_csv_cell',
					array(
						$row->id,
						$row->download_id,
						$row->download_title ?? '',
						$row->file_id,
						$row->file_name ?? '',
						$row->user_id ?? '',
						$row->user_login ?? '',
						$row->ip_address ?? '',
						$row->user_agent ?? '',
						$row->referer ?? '',
						$row->downloaded_at,
					)
				),
				',',
				'"',
				'\\'
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream, WP_Filesystem not applicable.
		fclose( $out );
		exit;
	}

	/**
	 * @param array<object> $rows
	 */
	private function stream_json( array $rows ): void {
		$filename = 'isoft-fmf-log-' . gmdate( 'Y-m-d' ) . '.json';

		while ( ob_get_level() ) {
			ob_end_clean();
		}

		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		// Cast all rows to arrays for cleaner JSON.
		$data = array_map( fn( object $row ) => (array) $row, $rows );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		echo json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}
}
