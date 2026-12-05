<?php
defined( 'ABSPATH' ) || exit;

/**
 * Moving a library between Foundation sites: a download's own fields by
 * plain names, and the download log and daily statistics out and in.
 * Behind isoft_fmf_get_download_meta(), isoft_fmf_set_download_meta(),
 * isoft_fmf_export_log(), isoft_fmf_export_daily(),
 * isoft_fmf_import_log_rows(), isoft_fmf_import_daily_rows() and
 * isoft_fmf_rebuild_daily(). PHP only; callers decide who may use them.
 */
class ISOFT_FMF_Library_Transfer {

	/** Plain name => stored meta key and kind. */
	private const META = array(
		'version'        => array( '_isoft_fmf_version', 'text' ),
		'changelog'      => array( '_isoft_fmf_changelog', 'html' ),
		'author_name'    => array( '_isoft_fmf_author_name', 'text' ),
		'author_url'     => array( '_isoft_fmf_author_url', 'url' ),
		'date_published' => array( '_isoft_fmf_date_published', 'text' ),
		'require_agree'  => array( '_isoft_fmf_require_agree', 'bool' ),
		'agree_text'     => array( '_isoft_fmf_agree_text', 'html' ),
		'featured'       => array( '_isoft_fmf_featured', 'bool' ),
		'is_hot'         => array( '_isoft_fmf_is_hot', 'bool' ),
		'external_only'  => array( '_isoft_fmf_external_only', 'bool' ),
	);

	private const BATCH_MAX = 5000;

	/**
	 * A download's own fields by plain name, or null when it is not a download.
	 *
	 * @return array<string, string|bool>|null
	 */
	public static function get_meta( int $download_id ): ?array {
		if ( 'isoft_fmf_file' !== get_post_type( $download_id ) ) {
			return null;
		}
		$out = array();
		foreach ( self::META as $name => $field ) {
			$value        = get_post_meta( $download_id, $field[0], true );
			$out[ $name ] = 'bool' === $field[1] ? (bool) $value : (string) $value;
		}
		return $out;
	}

	/**
	 * Set some of a download's own fields. Each value is cleaned as the edit
	 * screen cleans it; an unknown name refuses the whole call.
	 *
	 * @param array<string, mixed> $values Plain name => value.
	 * @return array<string, string|bool>|WP_Error The fields after the change.
	 */
	public static function set_meta( int $download_id, array $values ): array|WP_Error {
		if ( 'isoft_fmf_file' !== get_post_type( $download_id ) ) {
			return new WP_Error( 'isoft_fmf_invalid_download', __( 'That download does not exist.', 'isoft-fm-foundation' ) );
		}
		$unknown = array_diff( array_keys( $values ), array_keys( self::META ) );
		if ( $unknown ) {
			return new WP_Error(
				'isoft_fmf_unknown_field',
				sprintf(
					/* translators: %s: comma-separated field names */
					__( 'Unknown download fields: %s.', 'isoft-fm-foundation' ),
					implode( ', ', array_map( 'sanitize_key', $unknown ) )
				)
			);
		}
		foreach ( $values as $name => $value ) {
			list( $key, $kind ) = self::META[ $name ];
			update_post_meta( $download_id, $key, wp_slash( self::clean( $kind, $value ) ) );
		}
		if ( $values ) {
			isoft_fmf_content_changed( 'download', $download_id );
		}
		return self::get_meta( $download_id );
	}

	/**
	 * @param mixed $value Caller's value.
	 */
	private static function clean( string $kind, $value ): string {
		switch ( $kind ) {
			case 'bool':
				return $value ? '1' : '';
			case 'html':
				return wp_kses_post( (string) $value );
			case 'url':
				return (string) ISOFT_FMF_Meta_Fields::sanitize_url( (string) $value );
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Log rows in ID order, every column.
	 *
	 * @return array<int, array<string, int|string|null>>
	 */
	public static function export_log( int $after_id, int $limit ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch export of the custom log table; callers keep their own cursor.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d',
				$wpdb->prefix . 'isoft_fmf_download_log',
				max( 0, $after_id ),
				max( 1, min( self::BATCH_MAX, $limit ) )
			),
			ARRAY_A
		);
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			foreach ( array( 'id', 'download_id', 'file_id', 'user_id', 'license_id_at_download' ) as $int ) {
				$row[ $int ] = null === $row[ $int ] ? null : (int) $row[ $int ];
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Daily rows ordered by download, then day, after the given position.
	 *
	 * @return array<int, array{download_id:int, log_date:string, count:int}>
	 */
	public static function export_daily( int $after_download_id, string $after_date, int $limit ): array {
		global $wpdb;
		$after_date = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $after_date ) ? $after_date : '0000-00-00';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch export of the custom daily table; callers keep their own cursor.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT download_id, log_date, count FROM %i WHERE download_id > %d OR ( download_id = %d AND log_date > %s ) ORDER BY download_id ASC, log_date ASC LIMIT %d',
				$wpdb->prefix . 'isoft_fmf_download_daily',
				max( 0, $after_download_id ),
				max( 0, $after_download_id ),
				$after_date,
				max( 1, min( self::BATCH_MAX, $limit ) )
			),
			ARRAY_A
		);
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'download_id' => (int) $row['download_id'],
				'log_date'    => (string) $row['log_date'],
				'count'       => (int) $row['count'],
			);
		}
		return $out;
	}

	/**
	 * Insert log rows from another site, already re-keyed to this one. No
	 * hooks, no counters, no daily rows (see rebuild_daily()). Each row needs
	 * an idempotency_key; a row whose key is already stored for its file is
	 * skipped, so a re-run adds nothing twice. Personal fields (IP, user
	 * agent, referer) are kept only when this site has detailed logging on,
	 * as for its own downloads.
	 *
	 * @param array<int, array<string, mixed>> $rows download_id, file_id (0 for a ZIP bundle), downloaded_at
	 *                                               (Y-m-d H:i:s, site time), idempotency_key; optional user_id,
	 *                                               user_login, license_id_at_download, ip_address, user_agent, referer.
	 * @return array{inserted:int, skipped:int, invalid:int}|WP_Error
	 */
	public static function import_log_rows( array $rows ): array|WP_Error {
		$settings = isoft_fmf_get_settings();
		if ( ! $settings['enable_logging'] ) {
			return new WP_Error( 'isoft_fmf_logging_disabled', __( 'The download log is turned off on this site.', 'isoft-fm-foundation' ) );
		}

		global $wpdb;
		$table  = $wpdb->prefix . 'isoft_fmf_download_log';
		$logger = new ISOFT_FMF_Download_Logger();
		$files  = new ISOFT_FMF_File_Manager();
		$result = array(
			'inserted' => 0,
			'skipped'  => 0,
			'invalid'  => 0,
		);

		foreach ( $rows as $row ) {
			$data = is_array( $row ) ? self::log_row( $row, $files, (bool) $settings['enable_detailed_logging'] ) : null;
			if ( null === $data ) {
				++$result['invalid'];
				continue;
			}
			if ( null !== $logger->find_by_key( (int) $data['file_id'], (string) $data['idempotency_key'] ) ) {
				++$result['skipped'];
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk import into the custom log table; never cached.
			if ( false === $wpdb->insert( $table, $data ) ) {
				++$result['skipped'];
				continue;
			}
			++$result['inserted'];
		}

		if ( $result['inserted'] ) {
			delete_transient( 'isoft_fmf_stats_overview' );
		}
		return $result;
	}

	/**
	 * One cleaned log row, or null when it cannot be stored.
	 *
	 * @param array<string, mixed> $row Caller's row.
	 * @return array<string, int|string|null>|null
	 */
	private static function log_row( array $row, ISOFT_FMF_File_Manager $files, bool $personal ): ?array {
		$download_id = absint( $row['download_id'] ?? 0 );
		$file_id     = absint( $row['file_id'] ?? 0 );
		$key         = ISOFT_FMF_Download_Logger::clean_key( $row['idempotency_key'] ?? null );
		$when        = (string) ( $row['downloaded_at'] ?? '' );
		if ( ! $download_id || null === $key || 'isoft_fmf_file' !== get_post_type( $download_id ) ) {
			return null;
		}
		if ( $file_id ) {
			$file = $files->get_file( $file_id );
			if ( ! $file || (int) $file->download_id !== $download_id ) {
				return null;
			}
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $when, wp_timezone() );
		if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $when || $date->getTimestamp() > time() + 300 ) {
			return null;
		}

		$user_id = absint( $row['user_id'] ?? 0 );
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$license = absint( $row['license_id_at_download'] ?? 0 );

		$data = array(
			'download_id'            => $download_id,
			'file_id'                => $file_id,
			'user_id'                => $user ? $user->ID : null,
			'user_login'             => $user ? $user->user_login : null,
			'license_id_at_download' => $license ? $license : null,
			'idempotency_key'        => $key,
			'downloaded_at'          => $when,
			'log_date'               => $date->format( 'Y-m-d' ),
		);
		if ( $personal ) {
			$ip                 = (string) ( $row['ip_address'] ?? '' );
			$agent              = (string) ( $row['user_agent'] ?? '' );
			$referer            = (string) ( $row['referer'] ?? '' );
			$data['ip_address'] = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : null;
			$data['user_agent'] = '' !== $agent ? substr( sanitize_text_field( $agent ), 0, 500 ) : null;
			$data['referer']    = '' !== $referer ? esc_url_raw( $referer ) : null;
		}
		return $data;
	}

	/**
	 * Add daily counts, for days whose log rows the source no longer has.
	 * A day's count is added to what is there, or (with $replace) set to it.
	 *
	 * @param array<int, array{download_id:int, log_date:string, count:int}> $rows
	 * @return array{written:int, invalid:int}
	 */
	public static function import_daily_rows( array $rows, bool $replace = false ): array {
		global $wpdb;
		$table  = $wpdb->prefix . 'isoft_fmf_download_daily';
		$result = array(
			'written' => 0,
			'invalid' => 0,
		);
		foreach ( $rows as $row ) {
			$download_id = absint( $row['download_id'] ?? 0 );
			$day         = (string) ( $row['log_date'] ?? '' );
			$count       = absint( $row['count'] ?? 0 );
			$date        = DateTimeImmutable::createFromFormat( '!Y-m-d', $day );
			if ( ! $download_id || ! $date || $date->format( 'Y-m-d' ) !== $day || 'isoft_fmf_file' !== get_post_type( $download_id ) ) {
				++$result['invalid'];
				continue;
			}
			$update = $replace ? 'count = VALUES(count)' : 'count = count + VALUES(count)';
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bulk import into the custom daily table; $update is one of two fixed strings.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO %i (download_id, log_date, count) VALUES (%d, %s, %d) ON DUPLICATE KEY UPDATE {$update}",
					$table,
					$download_id,
					$day,
					$count
				)
			);
			// phpcs:enable
			++$result['written'];
		}
		if ( $result['written'] ) {
			delete_transient( 'isoft_fmf_stats_overview' );
		}
		return $result;
	}

	/**
	 * Recount the daily rows of some downloads from the log. Days that have
	 * log rows get exactly their count; days without any (purged at the
	 * source, imported with import_daily_rows()) are left alone.
	 *
	 * @param int[] $download_ids Download post IDs.
	 * @return int How many downloads were recounted.
	 */
	public static function rebuild_daily( array $download_ids ): int {
		global $wpdb;
		$written = 0;
		foreach ( array_unique( array_filter( array_map( 'absint', $download_ids ) ) ) as $download_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Recount from the custom log table into the daily table.
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (download_id, log_date, count) SELECT download_id, log_date, COUNT(*) FROM %i WHERE download_id = %d GROUP BY download_id, log_date ON DUPLICATE KEY UPDATE count = VALUES(count)',
					$wpdb->prefix . 'isoft_fmf_download_daily',
					$wpdb->prefix . 'isoft_fmf_download_log',
					$download_id
				)
			);
			++$written;
		}
		delete_transient( 'isoft_fmf_stats_overview' );
		return $written;
	}
}
