<?php
defined( 'ABSPATH' ) || exit;

class ISOFT_FMF_File_Manager {

	private string $table;

	public const CACHE_GROUP = 'isoft_fmf_files';

	public function __construct() {
		global $wpdb;
		$this->table = "{$wpdb->prefix}isoft_fmf_files";
	}

	/**
	 * Invalidate cached reads for a download and (optionally) a single file row.
	 * Public so external mutators (broken-links AJAX, file integrity scan,
	 * category-folder move) can bust without re-instantiating the manager.
	 */
	public static function bust_cache_for( int $download_id, ?int $file_id = null ): void {
		if ( $download_id > 0 ) {
			wp_cache_delete( "files_for_download_{$download_id}", self::CACHE_GROUP );
		}
		if ( null !== $file_id && $file_id > 0 ) {
			wp_cache_delete( "file_{$file_id}", self::CACHE_GROUP );
		}
	}

	/**
	 * Get all file/link records for a download, ordered by sort_order.
	 *
	 * @return object[]
	 */
	public function get_files( int $download_id ): array {
		$key    = "files_for_download_{$download_id}";
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table read; cached below via wp_cache_set().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE download_id = %d ORDER BY sort_order ASC, id ASC',
				$this->table,
				$download_id
			)
		) ?: array();

		wp_cache_set( $key, $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Load the files of many downloads in one query and warm the per-download
	 * cache, so a listing that then calls get_files() for each one costs a
	 * single query instead of one per download.
	 *
	 * @param int[] $download_ids Download post IDs.
	 */
	public function prime_files( array $download_ids ): void {
		$missing = array();
		foreach ( array_unique( array_map( 'intval', $download_ids ) ) as $id ) {
			if ( $id > 0 && false === wp_cache_get( "files_for_download_{$id}", self::CACHE_GROUP ) ) {
				$missing[] = $id;
			}
		}
		if ( ! $missing ) {
			return;
		}

		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $missing ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table read, cached below via wp_cache_set(); placeholder list is generated from count().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE download_id IN ({$placeholders}) ORDER BY sort_order ASC, id ASC",
				$this->table,
				...$missing
			)
		) ?: array();
		// phpcs:enable

		$grouped = array_fill_keys( $missing, array() );
		foreach ( $rows as $row ) {
			$grouped[ (int) $row->download_id ][] = $row;
		}
		foreach ( $grouped as $id => $files ) {
			wp_cache_set( "files_for_download_{$id}", $files, self::CACHE_GROUP, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Rewrite the stored hash and size of a file row (content accepted as the
	 * new baseline). Returns false when the row does not exist.
	 */
	public function update_content( int $file_id, string $sha256, int $size ): bool {
		global $wpdb;
		$file = $this->get_file_uncached( $file_id );
		if ( ! $file ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$wpdb->update(
			$this->table,
			array(
				'file_hash' => $sha256,
				'file_size' => $size,
			),
			array( 'id' => $file_id ),
			array( '%s', '%d' ),
			array( '%d' )
		);
		self::bust_cache_for( (int) $file->download_id, $file_id );
		return true;
	}

	/**
	 * Rewrite a file row after its content was replaced: hash, size and
	 * type. Returns false when the row does not exist.
	 */
	public function replace_content( int $file_id, string $sha256, int $size, string $mime ): bool {
		global $wpdb;
		$file = $this->get_file_uncached( $file_id );
		if ( ! $file ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$wpdb->update(
			$this->table,
			array(
				'file_hash' => $sha256,
				'file_size' => $size,
				'file_mime' => sanitize_mime_type( $mime ),
			),
			array( 'id' => $file_id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);
		self::bust_cache_for( (int) $file->download_id, $file_id );
		return true;
	}

	/**
	 * Set or clear the "unavailable" flag (file kept, download refused).
	 * Returns false when the row does not exist.
	 */
	public function set_unavailable( int $file_id, bool $unavailable ): bool {
		global $wpdb;
		$file = $this->get_file_uncached( $file_id );
		if ( ! $file ) {
			return false;
		}
		if ( (bool) ( $file->is_unavailable ?? false ) === $unavailable ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$wpdb->update( $this->table, array( 'is_unavailable' => $unavailable ? 1 : 0 ), array( 'id' => $file_id ), array( '%d' ), array( '%d' ) );
		self::bust_cache_for( (int) $file->download_id, $file_id );

		/**
		 * Fires when a file is made unavailable or available again.
		 *
		 * @param int  $file_id     File row ID.
		 * @param int  $download_id Download post ID.
		 * @param bool $unavailable True when downloads of it are now refused.
		 */
		do_action( 'isoft_fmf_file_availability_changed', $file_id, (int) $file->download_id, $unavailable );
		isoft_fmf_content_changed( 'download', (int) $file->download_id );
		return true;
	}

	/**
	 * ID of a stored local file with this SHA-256, or 0.
	 */
	public function find_id_by_hash( string $sha256 ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dedup lookup on the write path; must be fresh.
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE file_hash = %s ORDER BY id ASC LIMIT 1', $this->table, $sha256 ) );
		return $id ? (int) $id : 0;
	}

	/**
	 * ID of the file row registered at this storage-relative path, or 0.
	 * The column is compared case-insensitively by the database, so the
	 * candidates are re-checked byte for byte.
	 */
	public function find_id_by_path( string $rel_path ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence lookup on the write path; must be fresh.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, file_path FROM %i WHERE file_path = %s ORDER BY id ASC LIMIT 20', $this->table, $rel_path ) );
		foreach ( (array) $rows as $row ) {
			if ( (string) $row->file_path === $rel_path ) {
				return (int) $row->id;
			}
		}
		return 0;
	}

	/**
	 * Local file rows in ID order, for sweeps in batches.
	 *
	 * @return object[] Columns: id, download_id, file_path, file_hash, file_size, is_missing.
	 */
	public function list_local_after( int $after_id, int $limit ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch sweep; callers want current rows.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, download_id, file_path, file_hash, file_size, is_missing FROM %i WHERE id > %d AND file_type = 'local' AND file_path IS NOT NULL AND file_path <> '' ORDER BY id ASC LIMIT %d",
				$this->table,
				$after_id,
				$limit
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get a single file record.
	 */
	public function get_file( int $file_id ): ?object {
		$key    = "file_{$file_id}";
		$cached = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached ?: null;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table read; cached below via wp_cache_set().
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$this->table,
				$file_id
			)
		) ?: null;

		wp_cache_set( $key, $row, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $row;
	}

	/**
	 * Insert a DB row for a physical file that already lives under isoft_fmf_files_dir().
	 * $args['file_path'] must be relative to isoft_fmf_files_dir().
	 */
	public function add_local_file( int $download_id, array $args ): int|false {
		global $wpdb;

		// Capture inode for rename-recovery fast path. Gated on the
		// 'isoft_fmf_integrity_use_inode' setting (default on; admins on Windows hosting
		// should turn this off — Windows does not provide stable POSIX inodes).
		$inode    = null;
		$rel_path = (string) ( $args['file_path'] ?? '' );
		if ( '' !== $rel_path && (bool) get_option( 'isoft_fmf_integrity_use_inode', 1 ) ) {
			$abs = isoft_fmf_files_dir() . '/' . $rel_path;
			if ( is_readable( $abs ) ) {
				$ino = @fileinode( $abs );
				if ( $ino && $ino > 0 ) {
					$inode = (int) $ino;
				}
			}
		}

		$data    = array(
			'download_id' => $download_id,
			'file_type'   => 'local',
			'title'       => sanitize_text_field( $args['title'] ?? '' ),
			'description' => wp_kses_post( $args['description'] ?? '' ),
			'file_name'   => sanitize_file_name( $args['file_name'] ?? '' ),
			'file_path'   => sanitize_text_field( $rel_path ),
			'file_size'   => (int) ( $args['file_size'] ?? 0 ),
			'file_mime'   => sanitize_mime_type( $args['file_mime'] ?? '' ),
			'file_hash'   => sanitize_text_field( $args['file_hash'] ?? '' ),
			'sort_order'  => absint( $args['sort_order'] ?? 0 ),
		);
		$formats = array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d' );
		if ( null !== $inode ) {
			$data['inode'] = $inode;
			$formats[]     = '%d';
		}
		// Site time, not the column default: MySQL's clock may run in another
		// time zone, and dates set later are checked against site time (FD-9).
		$data['created_at'] = ! empty( $args['created_at'] ) ? (string) $args['created_at'] : current_time( 'mysql' );
		$formats[]          = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$result = $wpdb->insert( $this->table, $data, $formats );

		if ( false === $result ) {
			return false;
		}

		$file_id = (int) $wpdb->insert_id;
		self::bust_cache_for( $download_id, $file_id );
		do_action( 'isoft_fmf_file_uploaded', $file_id, $download_id );
		isoft_fmf_content_changed( 'download', $download_id );
		return $file_id;
	}

	/**
	 * Add an external link (or mirror) to a download.
	 */
	public function add_external_link( int $download_id, string $url, array $args = array() ): int|false {
		global $wpdb;

		$data    = array(
			'download_id'  => $download_id,
			'file_type'    => 'external',
			'title'        => sanitize_text_field( $args['title'] ?? $url ),
			'description'  => wp_kses_post( $args['description'] ?? '' ),
			'external_url' => esc_url_raw( $url ),
			'is_mirror'    => (int) ( $args['is_mirror'] ?? 0 ),
			'sort_order'   => absint( $args['sort_order'] ?? 0 ),
		);
		$formats = array( '%d', '%s', '%s', '%s', '%s', '%d', '%d' );
		// Site time, not the column default: MySQL's clock may run in another
		// time zone, and dates set later are checked against site time (FD-9).
		$data['created_at'] = ! empty( $args['created_at'] ) ? (string) $args['created_at'] : current_time( 'mysql' );
		$formats[]          = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$result = $wpdb->insert( $this->table, $data, $formats );

		if ( false === $result ) {
			return false;
		}

		$file_id = (int) $wpdb->insert_id;
		self::bust_cache_for( $download_id, $file_id );
		do_action( 'isoft_fmf_file_uploaded', $file_id, $download_id );
		isoft_fmf_content_changed( 'download', $download_id );
		return $file_id;
	}

	/**
	 * Add a file whose content lives elsewhere. No path or URL is stored: the
	 * plugin that owns it answers isoft_fmf_resolve_remote_file.
	 *
	 * @param array{title:string, file_name:string, file_size:int, file_mime:string, created_at?:string} $data Already cleaned.
	 */
	public function add_remote_file( int $download_id, array $data ): int|false {
		global $wpdb;

		$row               = array(
			'download_id' => $download_id,
			'file_type'   => 'remote',
			'title'       => $data['title'],
			'file_name'   => $data['file_name'],
			'file_size'   => $data['file_size'],
			'file_mime'   => $data['file_mime'],
		);
		$formats           = array( '%d', '%s', '%s', '%s', '%d', '%s' );
		$row['created_at'] = ! empty( $data['created_at'] ) ? (string) $data['created_at'] : current_time( 'mysql' );
		$formats[]         = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$result = $wpdb->insert( $this->table, $row, $formats );
		if ( false === $result ) {
			return false;
		}

		$file_id = (int) $wpdb->insert_id;
		self::bust_cache_for( $download_id, $file_id );
		do_action( 'isoft_fmf_file_uploaded', $file_id, $download_id );
		isoft_fmf_content_changed( 'download', $download_id );
		return $file_id;
	}

	/**
	 * Update a remote file's name, title, size or type.
	 *
	 * @param array<string, string|int> $data Already cleaned; only these columns change.
	 */
	public function update_remote_file( object $file, array $data ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$result = $wpdb->update( $this->table, $data, array( 'id' => (int) $file->id ) );
		if ( false === $result ) {
			return false;
		}
		self::bust_cache_for( (int) $file->download_id, (int) $file->id );
		isoft_fmf_content_changed( 'download', (int) $file->download_id );
		return true;
	}

	/**
	 * Update editable metadata on a file record (title + description).
	 * Does not touch file_path, file_name, file_size, file_hash, or file_mime —
	 * those are derived from the physical file and must not drift.
	 */
	public function update_meta( int $file_id, string $title, string $description ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$result = $wpdb->update(
			$this->table,
			array(
				'title'       => sanitize_text_field( $title ),
				'description' => wp_kses_post( $description ),
			),
			array( 'id' => $file_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		if ( false !== $result ) {
			$row = $this->get_file_uncached( $file_id );
			if ( $row ) {
				self::bust_cache_for( (int) $row->download_id, $file_id );
				isoft_fmf_content_changed( 'download', (int) $row->download_id );
			} else {
				wp_cache_delete( "file_{$file_id}", self::CACHE_GROUP );
			}
		}
		return false !== $result;
	}

	/**
	 * Bypass the cache layer when the manager itself needs the canonical row
	 * (e.g. to look up download_id during an invalidation).
	 */
	private function get_file_uncached( int $file_id ): ?object {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache-bypass lookup used during cache invalidation; caching here would defeat the purpose.
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d',
				$this->table,
				$file_id
			)
		) ?: null;
	}

	/**
	 * Remove a file record only; the physical file on disk is left in place.
	 * An editor's delete goes through ISOFT_FMF_Files_Service::delete(),
	 * which also removes the stored file.
	 */
	public function delete_file( int $file_id ): bool {
		global $wpdb;

		$file = $this->get_file( $file_id );
		if ( ! $file ) {
			return false;
		}

		do_action( 'isoft_fmf_file_deleted', $file_id, (int) $file->download_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$result = $wpdb->delete( $this->table, array( 'id' => $file_id ), array( '%d' ) );
		if ( false !== $result ) {
			self::bust_cache_for( (int) $file->download_id, $file_id );
			if ( ! empty( $file->is_missing ) ) {
				delete_transient( 'isoft_fmf_missing_count' );
			}
			isoft_fmf_content_changed( 'download', (int) $file->download_id );
		}
		return false !== $result;
	}

	/**
	 * Increment per-file download count and update the post-level cached total.
	 */
	public function increment_count( int $file_id, int $download_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Counter increment on custom table; cache invalidated below.
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET download_count = download_count + 1 WHERE id = %d',
				$this->table,
				$file_id
			)
		);

		$this->refresh_total( $download_id, $file_id );
	}

	/**
	 * Set a file's download counter to an absolute value. False for a negative
	 * count or a file that does not exist.
	 */
	public function set_count( int $file_id, int $count ): bool {
		global $wpdb;

		$file = $count >= 0 ? $this->get_file( $file_id ) : null;
		if ( ! $file ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Counter write on custom table; cache invalidated below.
		$updated = $wpdb->update( $this->table, array( 'download_count' => $count ), array( 'id' => $file_id ), array( '%d' ), array( '%d' ) );
		if ( false === $updated ) {
			return false;
		}

		$this->refresh_total( (int) $file->download_id, $file_id );
		return true;
	}

	/**
	 * Change the date a file was added (its row's created_at). The value is
	 * already cleaned: `Y-m-d H:i:s` site time, not in the future.
	 */
	public function set_created_at( int $file_id, string $created_at ): bool {
		global $wpdb;

		$file = $this->get_file_uncached( $file_id );
		if ( ! $file ) {
			return false;
		}
		if ( (string) ( $file->created_at ?? '' ) === $created_at ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
		$updated = $wpdb->update( $this->table, array( 'created_at' => $created_at ), array( 'id' => $file_id ), array( '%s' ), array( '%d' ) );
		if ( false === $updated ) {
			return false;
		}

		self::bust_cache_for( (int) $file->download_id, $file_id );
		isoft_fmf_content_changed( 'download', (int) $file->download_id );
		return true;
	}

	/**
	 * Rewrite a download's cached total from its file rows.
	 */
	private function refresh_total( int $download_id, int $file_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over custom table immediately after write; freshness required.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT SUM(download_count) FROM %i WHERE download_id = %d',
				$this->table,
				$download_id
			)
		);
		update_post_meta( $download_id, '_isoft_fmf_download_count', $total );
		self::bust_cache_for( $download_id, $file_id );
	}

	/**
	 * How many files are marked unavailable.
	 */
	public function count_unavailable(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin list; freshness over cache.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE is_unavailable = 1', $this->table ) );
	}

	/**
	 * One page of the files marked unavailable, newest first.
	 *
	 * @return object[] Columns: id, download_id, file_name, title (an external link has no file name).
	 */
	public function get_unavailable( int $page, int $per_page ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin list; freshness over cache.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, download_id, file_name, title FROM %i WHERE is_unavailable = 1 ORDER BY id DESC LIMIT %d OFFSET %d',
				$this->table,
				$per_page,
				( max( 1, $page ) - 1 ) * $per_page
			)
		);
	}

	/**
	 * Check whether a file with the given SHA-256 hash is already stored.
	 */
	public function file_exists_by_hash( string $hash ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dedup check on custom table; one-shot query during upload, not worth caching.
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE file_hash = %s LIMIT 1',
				$this->table,
				$hash
			)
		);
	}

	/**
	 * Persist a new sort order for a set of file IDs.
	 *
	 * @param array<int,int> $order Map of file_id => sort_order
	 */
	public function update_sort_order( array $order ): void {
		global $wpdb;
		$download_ids = array();
		foreach ( $order as $file_id => $sort_order ) {
			$file_id = absint( $file_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; cache invalidated below.
			$wpdb->update(
				$this->table,
				array( 'sort_order' => absint( $sort_order ) ),
				array( 'id' => $file_id ),
				array( '%d' ),
				array( '%d' )
			);
			$row = $this->get_file_uncached( $file_id );
			if ( $row ) {
				$download_ids[ (int) $row->download_id ] = true;
			}
			wp_cache_delete( "file_{$file_id}", self::CACHE_GROUP );
		}
		foreach ( array_keys( $download_ids ) as $download_id ) {
			self::bust_cache_for( (int) $download_id );
			isoft_fmf_content_changed( 'download', (int) $download_id );
		}
	}
}
