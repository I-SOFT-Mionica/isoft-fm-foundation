<?php
/**
 * Who may read the download log, and the one query that reads it.
 *
 * The log holds personal data (who downloaded what; with detailed logging,
 * the IP address, browser and referer). Administrators (isoft_fmf_manage_settings)
 * always see it. Editors keep their isoft_fmf_view_logs capability, which
 * also opens Tools and Statistics, but see the log only when an
 * administrator turns on OPTION. A category-restricted editor then sees
 * only the entries of downloads in their categories.
 */
defined( 'ABSPATH' ) || exit;

class ISOFT_FMF_Log_Access {

	/** Settings key: 1 lets editors (isoft_fmf_view_logs) read the log. Off by default. */
	public const OPTION = 'isoft_fmf_editors_view_logs';

	/** Whether this user may read the download log. */
	public static function can_view( ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, 'isoft_fmf_view_logs' ) ) {
			return false;
		}
		if ( user_can( $user_id, 'isoft_fmf_manage_settings' ) ) {
			return true;
		}
		return (bool) get_option( self::OPTION, 0 );
	}

	/**
	 * Category term IDs the user's log is limited to, or null for no limit.
	 * An empty array means the user sees no entries.
	 *
	 * @return int[]|null
	 */
	public static function scope( ?int $user_id = null ): ?array {
		$user_id = $user_id ?? get_current_user_id();
		if ( ! $user_id || ISOFT_FMF_Category_Acl::is_unrestricted( $user_id ) ) {
			return null;
		}
		return array_map( 'intval', array_keys( ISOFT_FMF_Category_Acl::get_effective( $user_id ) ) );
	}

	/**
	 * Whether the current user sees IP addresses, browsers and referers:
	 * always with Foundation's settings capability, otherwise only while
	 * detailed logging is on. Earlier entries stay with administrators.
	 */
	public static function shows_details(): bool {
		return current_user_can( 'isoft_fmf_manage_settings' ) || (bool) get_option( 'isoft_fmf_enable_detailed_logging' );
	}

	/**
	 * SQL limiting log rows (alias `l`) to the current user's categories, or
	 * '' when the user has no limit. Built from integers only.
	 */
	public static function scope_condition(): string {
		global $wpdb;
		$scope = self::scope();
		if ( null === $scope ) {
			return '';
		}
		$ids = $scope ? implode( ',', array_map( 'intval', $scope ) ) : '0';
		return "l.download_id IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr"
			. " INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id"
			. " WHERE tt.taxonomy = 'isoft_fmf_category' AND tt.term_id IN ( {$ids} ) )";
	}

	/**
	 * One page of the log, for the current user's scope. Each row's `id` is
	 * its permanent entry number: it never changes and is never reused.
	 *
	 * @param int    $download_id Only this download; 0 for all.
	 * @param string $search      Matches the download title, file name or IP;
	 *                            `#<number>` finds that one entry.
	 * @param int    $per_page    Rows per page.
	 * @param int    $offset      Rows to skip.
	 * @param string $order       `desc` (newest first, default) or `asc`.
	 * @return array{rows: array<int,object>, total: int}
	 */
	public static function page( int $download_id, string $search, int $per_page, int $offset, string $order = 'desc' ): array {
		global $wpdb;

		$direction  = 'asc' === strtolower( $order ) ? 'ASC' : 'DESC';
		$conditions = array();
		if ( $download_id > 0 ) {
			$conditions[] = $wpdb->prepare( 'l.download_id = %d', $download_id );
		}
		if ( preg_match( '/^#\s*(\d+)$/', $search, $entry ) ) {
			$conditions[] = $wpdb->prepare( 'l.id = %d', (int) $entry[1] );
			$search       = '';
		}
		// With detailed logging off, IP addresses and browsers recorded earlier
		// stay with administrators: other viewers neither see nor search them.
		$details = self::shows_details();
		if ( '' !== $search ) {
			$like         = '%' . $wpdb->esc_like( $search ) . '%';
			$conditions[] = $details
				? $wpdb->prepare( '( p.post_title LIKE %s OR f.file_name LIKE %s OR l.ip_address LIKE %s )', $like, $like, $like )
				: $wpdb->prepare( '( p.post_title LIKE %s OR f.file_name LIKE %s )', $like, $like );
		}
		$scope = self::scope_condition();
		if ( '' !== $scope ) {
			$conditions[] = $scope;
		}
		$where = $conditions ? 'WHERE ' . implode( ' AND ', $conditions ) : '';
		$pii   = $details ? 'l.ip_address AS user_ip, l.user_agent' : 'NULL AS user_ip, NULL AS user_agent';
		$from  = "FROM {$wpdb->prefix}isoft_fmf_download_log l"
			. " LEFT JOIN {$wpdb->posts} p ON p.ID = l.download_id"
			. " LEFT JOIN {$wpdb->prefix}isoft_fmf_files f ON f.id = l.file_id";

		// Every part of $where is prepared above or built from integers.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Live, paginated log read; see the note above.
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $pii and $direction are fixed strings; $where is prepared above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.id, l.download_id, p.post_title AS download_title,
				        l.file_id, f.file_name, l.user_id, l.user_login, {$pii},
				        l.downloaded_at
				   {$from} {$where}
				  ORDER BY l.downloaded_at {$direction}, l.id {$direction}
				  LIMIT %d OFFSET %d",
				$per_page,
				$offset
			)
		);
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is prepared above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) {$from} {$where}" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}
}
