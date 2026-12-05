<?php
defined( 'ABSPATH' ) || exit;

/**
 * File rows for extensions: one documented shape for reading a file, the
 * collision lookup, and replacing a stored file's content safely. Behind
 * isoft_fmf_get_file(), isoft_fmf_get_download_files(),
 * isoft_fmf_file_for_name() and isoft_fmf_replace_file().
 */
class ISOFT_FMF_File_Api {

	/**
	 * A file row in the public shape.
	 *
	 * @return array{id:int, download_id:int, type:string, title:string, description:string, name:string, rel_path:string, size:int, mime:string, sha256:string, external_url:string, is_mirror:bool, is_missing:bool, is_unavailable:bool, missing_since:string, download_count:int, sort_order:int, created:string}
	 */
	public static function shape( object $row ): array {
		$type = (string) $row->file_type;
		return array(
			'id'             => (int) $row->id,
			'download_id'    => (int) $row->download_id,
			'type'           => $type,
			'title'          => (string) $row->title,
			'description'    => (string) ( $row->description ?? '' ),
			'name'           => (string) ( $row->file_name ?? '' ),
			'rel_path'       => 'local' === $type ? (string) ( $row->file_path ?? '' ) : '',
			'size'           => (int) ( $row->file_size ?? 0 ),
			'mime'           => (string) ( $row->file_mime ?? '' ),
			'sha256'         => (string) ( $row->file_hash ?? '' ),
			'external_url'   => 'external' === $type ? (string) ( $row->external_url ?? '' ) : '',
			'is_mirror'      => ! empty( $row->is_mirror ),
			'is_missing'     => ! empty( $row->is_missing ),
			'is_unavailable' => ! empty( $row->is_unavailable ),
			'missing_since'  => (string) ( $row->missing_since ?? '' ),
			'download_count' => (int) ( $row->download_count ?? 0 ),
			'sort_order'     => (int) ( $row->sort_order ?? 0 ),
			'created'        => (string) ( $row->created_at ?? '' ),
		);
	}

	/**
	 * ID of the stored local file that a file with this name would collide
	 * with in a category, or 0. Same rule as the collision check: the
	 * sanitized name inside the category's folder.
	 */
	public static function file_for_name( string $original_name, int $category_id ): int {
		if ( $category_id <= 0 || ! get_term( $category_id, 'isoft_fmf_category' ) instanceof WP_Term ) {
			return 0;
		}
		$sanitized = isoft_fmf_sanitize_filename( sanitize_file_name( $original_name ) );
		if ( $sanitized['error'] || '' === $sanitized['slug'] ) {
			return 0;
		}
		return isoft_fmf_file_for_path( isoft_fmf_category_folder_path( $category_id ) . '/' . $sanitized['slug'] );
	}

	/**
	 * Replace a stored local file's content with a file from elsewhere on the
	 * server. The stored name and path stay. The veto runs on the source
	 * before storage is touched; the new content is written next to the old
	 * file and renamed over it, so a failure leaves the old file in place.
	 *
	 * @param array<string,mixed> $args mode ('copy' default, or 'move'), original_name, context.
	 * @return array{file_hash:string, file_size:int, previous_hash:string}|WP_Error
	 */
	public static function replace( int $file_id, string $source_abs, array $args = array() ): array|WP_Error {
		$manager = new ISOFT_FMF_File_Manager();
		$file    = $manager->get_file( $file_id );
		if ( ! $file ) {
			return new WP_Error( 'isoft_fmf_file_not_found', __( 'File not found.', 'isoft-fm-foundation' ), array( 'status' => 404 ) );
		}
		if ( 'local' !== $file->file_type || empty( $file->file_path ) ) {
			return new WP_Error( 'isoft_fmf_not_local', __( 'Only a stored file can be replaced.', 'isoft-fm-foundation' ), array( 'status' => 400 ) );
		}

		$mode = (string) ( $args['mode'] ?? 'copy' );
		if ( ! in_array( $mode, array( 'copy', 'move' ), true ) ) {
			return new WP_Error( 'isoft_fmf_bad_mode', __( 'Unknown replace mode.', 'isoft-fm-foundation' ), array( 'status' => 400 ) );
		}

		$source = self::checked_source( $source_abs );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$target = self::target_path( (string) $file->file_path );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$context = array_merge(
			(array) ( $args['context'] ?? array() ),
			array(
				'download_id'   => (int) $file->download_id,
				'file_id'       => $file_id,
				'origin'        => 'replace',
				'original_name' => sanitize_file_name( (string) ( $args['original_name'] ?? basename( $source ) ) ),
				'mode'          => $mode,
			)
		);
		$refused = ISOFT_FMF_Files_Service::check_attach_allowed( $source, $context );
		if ( $refused ) {
			return $refused;
		}

		$written = self::write_over( $source, $target, false );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		$previous = (string) $file->file_hash;
		$hash     = (string) hash_file( 'sha256', $target );
		$size     = (int) filesize( $target );
		$mime     = function_exists( 'mime_content_type' ) ? (string) mime_content_type( $target ) : '';
		$manager->replace_content( $file_id, $hash, $size, '' !== $mime ? $mime : (string) $file->file_mime );
		ISOFT_FMF_Broken_Links_Service::refresh_inode( $file_id, $target );
		ISOFT_FMF_Broken_Links_Service::mark_healthy( $file_id, (int) $file->download_id );

		self::mark_download_updated( (int) $file->download_id );

		/** This action is documented in includes/class-broken-links-service.php */
		do_action( 'isoft_fmf_file_replaced', $file_id, (int) $file->download_id );
		isoft_fmf_content_changed( 'download', (int) $file->download_id );

		if ( 'move' === $mode ) {
			wp_delete_file( $source );
		}

		return array(
			'file_hash'     => $hash,
			'file_size'     => $size,
			'previous_hash' => $previous,
		);
	}

	/**
	 * A source file a caller may hand to Foundation: a readable regular file,
	 * not a symlink, and not inside Foundation's own storage (a 'move' must
	 * never take another download's file).
	 *
	 * @return string|WP_Error The resolved path.
	 */
	public static function checked_source( string $source_abs ): string|WP_Error {
		$bad = new WP_Error( 'isoft_fmf_bad_source', __( 'The source is not a readable regular file.', 'isoft-fm-foundation' ), array( 'status' => 400 ) );
		if ( is_link( $source_abs ) || ! is_file( $source_abs ) || ! is_readable( $source_abs ) ) {
			return $bad;
		}
		$source = realpath( $source_abs );
		if ( false === $source ) {
			return $bad;
		}
		$base = realpath( isoft_fmf_files_dir() );
		if ( $base && isoft_fmf_path_within( $source, $base ) ) {
			return new WP_Error( 'isoft_fmf_source_in_storage', __( 'The source is inside the file storage; use a file from outside it.', 'isoft-fm-foundation' ), array( 'status' => 400 ) );
		}
		return $source;
	}

	/**
	 * Absolute path of a stored file's place, with its folder created when
	 * missing, checked to lie inside storage. The file itself may be missing
	 * (a replacement restores it), but it may not be a symlink.
	 */
	private static function target_path( string $rel_path ): string|WP_Error {
		$base = realpath( isoft_fmf_files_dir() );
		$rel  = ltrim( str_replace( '\\', '/', $rel_path ), '/' );
		$bad  = new WP_Error( 'isoft_fmf_bad_target', __( 'The stored file\'s place is not inside the file storage.', 'isoft-fm-foundation' ), array( 'status' => 400 ) );
		if ( ! $base || '' === $rel || in_array( '..', explode( '/', $rel ), true ) ) {
			return $bad;
		}
		$dir = dirname( $base . '/' . $rel );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'isoft_fmf_move_failed', __( 'The folder for this file could not be created.', 'isoft-fm-foundation' ), array( 'status' => 500 ) );
		}
		$real_dir = realpath( $dir );
		if ( ! $real_dir || ! isoft_fmf_path_within( $real_dir, $base ) ) {
			return $bad;
		}
		$target = $real_dir . '/' . basename( $rel );
		if ( is_link( $target ) ) {
			return $bad;
		}
		return $target;
	}

	/**
	 * Put $source's content at $target without a moment where $target is
	 * gone or half written: copy (or move) to a hidden temporary file in the
	 * same folder, then rename it over $target. On failure $target is as it
	 * was and the temporary file is removed.
	 *
	 * @param bool $consume Move the source into place instead of copying it
	 *                      (for an upload's temporary file).
	 */
	public static function write_over( string $source, string $target, bool $consume ): bool|WP_Error {
		$tmp = dirname( $target ) . '/.' . basename( $target ) . '.isoft-replace-' . strtolower( wp_generate_password( 8, false, false ) );

		// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename,WordPress.PHP.NoSilencedErrors.Discouraged -- Atomic replace inside our storage: WP_Filesystem has no rename-over primitive.
		$placed = $consume ? @rename( $source, $tmp ) : @copy( $source, $tmp );
		if ( ! $placed && $consume ) {
			$placed = @copy( $source, $tmp );
			if ( $placed ) {
				wp_delete_file( $source );
			}
		}
		if ( ! $placed ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'isoft_fmf_move_failed', __( 'Failed to write the new file next to the old one. Check write permissions on the file storage.', 'isoft-fm-foundation' ), array( 'status' => 500 ) );
		}
		if ( ! @rename( $tmp, $target ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'isoft_fmf_move_failed', __( 'Failed to put the new file in place of the old one; the old file is unchanged.', 'isoft-fm-foundation' ), array( 'status' => 500 ) );
		}
		// phpcs:enable
		return true;
	}

	/**
	 * Mark a download as updated now: its modified date moves to now and it
	 * remembers when its content was last replaced (the "Updated" mark).
	 * Saves no other field and fires no save hooks.
	 */
	public static function mark_download_updated( int $download_id ): bool {
		if ( 'isoft_fmf_file' !== get_post_type( $download_id ) ) {
			return false;
		}
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the modified date, without wp_update_post()'s save hooks; post cache cleaned below.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => wp_date( 'Y-m-d H:i:s', $now ),
				'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', $now ),
			),
			array( 'ID' => $download_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		clean_post_cache( $download_id );
		update_post_meta( $download_id, '_isoft_fmf_updated_at', $now );
		return true;
	}
}
