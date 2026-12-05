<?php
/**
 * Category folder manager.
 *
 * Maps every isoft_fmf_category term to a physical folder under isoft_fmf_files_dir().
 * The folder name is the category slug; nesting mirrors the category tree.
 *
 * Folder lifecycle:
 *   created  → folder created on disk
 *   edited   → if slug or parent changed, old folder is renamed, all
 *               isoft_fmf_files.file_path rows with the old prefix are updated
 *   deleted  → refused while the category has downloads, subcategories or
 *               anything in its folder; otherwise the folder is removed
 */
defined( 'ABSPATH' ) || exit;

class ISOFT_FMF_Category_Folders {

	/** Captured before term edit so we can detect slug / parent changes. */
	private static array $pre_edit_path = array();

	private static function wp_fs() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem;
	}

	public function register_hooks(): void {
		// Intercept the slug inside wp_insert_term() before it is stored.
		add_filter( 'pre_term_slug', array( $this, 'filter_pre_term_slug' ), 10, 2 );

		// Priority PHP_INT_MAX so we are the *last* callback — nothing else
		// can overwrite the slug after we rewrite it.
		add_action( 'created_isoft_fmf_category', array( $this, 'on_created' ), PHP_INT_MAX, 2 );
		add_action( 'edit_term', array( $this, 'before_edit' ), 10, 3 );
		add_action( 'edited_isoft_fmf_category', array( $this, 'on_edited' ), PHP_INT_MAX, 2 );
		add_action( 'pre_delete_term', array( $this, 'on_pre_delete' ), 10, 2 );
		// 'delete-tag' is WP core's own AJAX action for term deletion in the
		// admin (not our prefix). We hook in at priority 0 to short-circuit the
		// request when the category still has downloads attached.
		add_action( 'wp_ajax_delete-tag', array( $this, 'ajax_guard_delete' ), 0 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_delete_message' ) );

		// Move files on disk when a download's category assignment changes.
		add_action( 'set_object_terms', array( $this, 'on_object_terms_set' ), 10, 6 );
	}

	/**
	 * Force-latinize the slug at the moment wp_insert_term() sanitizes it.
	 * If the user left the slug blank, wp_insert_term() derives it from the
	 * term name via sanitize_title(), which passes Cyrillic through unchanged.
	 */
	public function filter_pre_term_slug( string $slug, string $taxonomy ): string {
		if ( 'isoft_fmf_category' !== $taxonomy ) {
			return $slug;
		}

		// Empty slug → derive from the posted term name so we can transliterate
		// the raw Cyrillic *before* sanitize_title() URL-encodes it.
		if ( '' === $slug ) {
			$raw_name = '';
			// Nonce verified by WP core term creation/edit form.
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			if ( ! empty( $_POST['tag-name'] ) ) {
				$raw_name = sanitize_text_field( wp_unslash( $_POST['tag-name'] ) );
			} elseif ( ! empty( $_POST['name'] ) ) {
				$raw_name = sanitize_text_field( wp_unslash( $_POST['name'] ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			if ( '' !== $raw_name ) {
				$slug = sanitize_title( isoft_fmf_cyrillic_to_latin( $raw_name ) );
			}
		} else {
			// Non-empty slug — may already be URL-encoded Cyrillic.
			$decoded = urldecode( $slug );
			if ( preg_match( '/\p{Cyrillic}/u', $decoded ) ) {
				$slug = sanitize_title( isoft_fmf_cyrillic_to_latin( $decoded ) );
			}
		}

		return $slug;
	}

	/**
	 * Force a term's slug to ASCII-safe Latin by transliterating Cyrillic
	 * directly in the DB. Handles uniqueness by appending -2, -3, … on
	 * collision. Returns true when the slug was changed.
	 *
	 * This runs at the database level so it is immune to filter chains
	 * being disrupted by caching plugins, object-cache layers, or other
	 * code that replaces the slug after wp_insert_term_data fires.
	 */
	private static function force_latin_slug( int $term_id ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Slug inspection on wp_terms; WP core caches are busted via clean_term_cache() below.
		$current = $wpdb->get_var(
			$wpdb->prepare( "SELECT slug FROM {$wpdb->terms} WHERE term_id = %d", $term_id )
		);
		if ( ! $current ) {
			return false;
		}

		// sanitize_title() URL-encodes non-ASCII characters, so Cyrillic lands
		// in the DB as %d0%bf%d1%80… sequences. Decode before inspecting.
		$decoded = urldecode( $current );

		if ( ! preg_match( '/\p{Cyrillic}/u', $decoded ) ) {
			return false; // Nothing to do.
		}

		$latin = sanitize_title( isoft_fmf_cyrillic_to_latin( $decoded ) );

		if ( ! $latin || $latin === $current || $latin === $decoded ) {
			return false;
		}

		// Ensure uniqueness across all terms (WP enforces unique slugs globally).
		$unique = $latin;
		$i      = 2;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Slug uniqueness loop + direct update on wp_terms; WP core term cache flushed via clean_term_cache() below.
		while ( $wpdb->get_var(
			$wpdb->prepare(
				"SELECT term_id FROM {$wpdb->terms} WHERE slug = %s AND term_id <> %d LIMIT 1",
				$unique,
				$term_id
			)
		) ) {
			$unique = "{$latin}-{$i}";
			++$i;
		}

		$result = $wpdb->update(
			$wpdb->terms,
			array( 'slug' => $unique ),
			array( 'term_id' => $term_id ),
			array( '%s' ),
			array( '%d' )
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		clean_term_cache( $term_id, 'isoft_fmf_category' );
		return true;
	}

	// -------------------------------------------------------------------------
	// Hooks
	// -------------------------------------------------------------------------

	/**
	 * Create folder when a new category is saved for the first time.
	 * Unconditionally rewrites any Cyrillic slug to Latin at the DB level.
	 */
	public function on_created( int $term_id, int $tt_id ): void {
		unset( $tt_id );
		self::force_latin_slug( $term_id );
		self::ensure( $term_id );
	}

	/**
	 * Capture the current relative path BEFORE WordPress writes the update.
	 * At this point get_term() still returns the old slug / parent.
	 */
	public function before_edit( int $term_id, int $tt_id, string $taxonomy ): void {
		unset( $tt_id );
		if ( 'isoft_fmf_category' !== $taxonomy ) {
			return;
		}
		self::$pre_edit_path[ $term_id ] = isoft_fmf_category_folder_path( $term_id );
	}

	/**
	 * After a category is updated: rewrite slug if Cyrillic, rename folder
	 * and update DB paths if the slug or parent changed.
	 */
	public function on_edited( int $term_id, int $tt_id ): void {
		unset( $tt_id );

		// Re-apply Latin slug enforcement on every edit.
		self::force_latin_slug( $term_id );

		if ( ! isset( self::$pre_edit_path[ $term_id ] ) ) {
			return;
		}

		$old_rel = self::$pre_edit_path[ $term_id ];
		$new_rel = isoft_fmf_category_folder_path( $term_id );

		unset( self::$pre_edit_path[ $term_id ] );

		// Always ensure the target folder exists (covers categories created
		// before this version that never got a folder).
		$new_fs = isoft_fmf_files_dir() . '/' . $new_rel;

		if ( $old_rel === $new_rel ) {
			if ( ! file_exists( $new_fs ) ) {
				wp_mkdir_p( $new_fs );
			}
			return;
		}

		$old_fs = isoft_fmf_files_dir() . '/' . $old_rel;

		if ( file_exists( $old_fs ) ) {
			wp_mkdir_p( dirname( $new_fs ) );

			if ( ! self::wp_fs()->move( $old_fs, $new_fs, false ) ) {
				add_action(
					'admin_notices',
					function () use ( $old_rel, $new_rel ): void {
						echo '<div class="notice notice-error"><p>' . sprintf(
						/* translators: 1: old folder path  2: new folder path */
							esc_html__( 'I-Soft File Manager: Foundation: could not rename folder "%1$s" to "%2$s". Please rename it manually, then re-save the category.', 'isoft-fm-foundation' ),
							esc_html( $old_rel ),
							esc_html( $new_rel )
						) . '</p></div>';
					}
				);
				return; // Don't update DB — paths still point to old location
			}
		} else {
			// Old folder never existed; create the new one.
			wp_mkdir_p( $new_fs );
		}

		// Update file_path records: replace old prefix with new prefix.
		global $wpdb;
		$old_prefix = "{$old_rel}/";
		$new_prefix = "{$new_rel}/";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Which downloads the rename touches, read before the paths change.
		$moved = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT download_id FROM {$wpdb->prefix}isoft_fmf_files WHERE file_path LIKE %s",
				$wpdb->esc_like( $old_prefix ) . '%'
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk path rewrite on custom isoft_fmf_files table after folder rename; cache flushed below.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}isoft_fmf_files
				    SET file_path = CONCAT( %s, SUBSTRING( file_path, %d ) )
				  WHERE file_path LIKE %s",
				$new_prefix,
				// SUBSTRING() counts characters, not bytes.
				mb_strlen( $old_prefix, 'UTF-8' ) + 1,
				$wpdb->esc_like( $old_prefix ) . '%'
			)
		);
		// Bulk update touched an unknown number of rows across multiple downloads — flush
		// the whole cache group so every download_id key is re-read on next hit.
		wp_cache_flush_group( ISOFT_FMF_File_Manager::CACHE_GROUP );

		/*
		 * Every download whose files moved (in this category and below it):
		 * its cached ZIP is dropped and the change announced, so static builds
		 * and caches pick up the new paths.
		 */
		$bundles = new ISOFT_FMF_Bundle_Handler();
		foreach ( array_map( 'intval', (array) $moved ) as $download_id ) {
			$bundles->delete_cache_for_post( $download_id );
			isoft_fmf_content_changed( 'download', $download_id );
		}

		do_action( 'isoft_fmf_category_folder_renamed', $term_id, $old_rel, $new_rel );
	}

	/**
	 * AJAX guard: intercept delete-tag requests for isoft_fmf_category before WP core
	 * processes them. A refusal answers with a JSON error; the script added by
	 * enqueue_delete_message() shows its message above the list (core's own
	 * handler only knows "1" and shows nothing useful otherwise).
	 */
	public function ajax_guard_delete(): void {
		// Taxonomy gate first so non-isfm deletes pass through untouched (we
		// must not consume their nonce or fail on it).
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Taxonomy gate only; nonce checked below for our own deletes.
		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_key( wp_unslash( $_POST['taxonomy'] ) ) : '';
		if ( 'isoft_fmf_category' !== $taxonomy ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Term ID needed for the nonce action below; check_ajax_referer() follows.
		$term_id = isset( $_POST['tag_ID'] ) ? absint( wp_unslash( $_POST['tag_ID'] ) ) : 0;
		if ( ! $term_id ) {
			return;
		}

		check_ajax_referer( 'delete-tag_' . $term_id );
		if ( ! current_user_can( 'delete_term', $term_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions to delete this category.', 'isoft-fm-foundation' ) ), 403 );
		}

		$message = $this->delete_blocker( $term_id );
		if ( '' === $message ) {
			return;
		}

		wp_send_json_error( array( 'message' => $message ) );
	}

	/**
	 * On the category list, show why a quick Delete was refused.
	 */
	public function enqueue_delete_message( string $hook_suffix ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$taxonomy = isset( $_GET['taxonomy'] ) ? sanitize_key( wp_unslash( $_GET['taxonomy'] ) ) : '';
		if ( 'edit-tags.php' !== $hook_suffix || 'isoft_fmf_category' !== $taxonomy ) {
			return;
		}
		wp_add_inline_script(
			'admin-tags',
			<<<'JS'
jQuery( document ).ajaxComplete( function ( event, xhr, settings ) {
	var data = settings && typeof settings.data === 'string' ? settings.data : '';
	if ( data.indexOf( 'action=delete-tag' ) === -1 || data.indexOf( 'taxonomy=isoft_fmf_category' ) === -1 ) {
		return;
	}
	var response = xhr.responseJSON;
	if ( ! response || response.success !== false || ! response.data || ! response.data.message ) {
		return;
	}
	var notice = jQuery( '<div class="notice notice-error is-dismissible isoft-fmf-delete-refused"><p></p></div>' );
	notice.find( 'p' ).text( response.data.message );
	jQuery( '.isoft-fmf-delete-refused' ).remove();
	jQuery( '#ajax-response' ).empty();
	jQuery( '.wp-header-end' ).first().after( notice );
	jQuery( 'html, body' ).scrollTop( 0 );
} );
JS
		);
	}

	/**
	 * Before a term is deleted: refuse while the category still has downloads,
	 * subcategories or anything in its folder; otherwise remove the folder.
	 * The folder is removed here, before the term goes, so a folder that cannot
	 * be removed (something arrived in the meantime, a mount point) keeps the
	 * category too.
	 */
	public function on_pre_delete( int $term_id, string $taxonomy ): void {
		if ( 'isoft_fmf_category' !== $taxonomy ) {
			return;
		}
		// Uninstall deletes every category and then the whole storage folder.
		if ( defined( 'WP_UNINSTALL_PLUGIN' ) && ISOFT_FMF_PLUGIN_BASENAME === WP_UNINSTALL_PLUGIN ) {
			return;
		}

		$message = $this->delete_blocker( $term_id );
		if ( '' === $message ) {
			$message = $this->remove_folder( $term_id );
		}
		if ( '' === $message ) {
			return;
		}

		wp_die(
			esc_html( $message ),
			esc_html__( 'Category Not Empty', 'isoft-fm-foundation' ),
			array(
				'back_link' => true,
				'response'  => 409,
			)
		);
	}

	/**
	 * Why this category cannot be deleted yet, or '' when it can.
	 */
	private function delete_blocker( int $term_id ): string {
		$term = get_term( $term_id, 'isoft_fmf_category' );
		$name = $term && ! is_wp_error( $term ) ? $term->name : "#{$term_id}";

		$count = $this->count_downloads_in_category( $term_id );
		if ( $count > 0 ) {
			return sprintf(
				/* translators: 1: category name, 2: number of downloads */
				_n(
					'Cannot delete "%1$s": %2$d download is still in this category. Move or delete it first.',
					'Cannot delete "%1$s": %2$d downloads are still in this category. Move or delete them first.',
					$count,
					'isoft-fm-foundation'
				),
				$name,
				$count
			);
		}

		$children = get_terms(
			array(
				'taxonomy'                  => 'isoft_fmf_category',
				'parent'                    => $term_id,
				'hide_empty'                => false,
				'fields'                    => 'ids',
				'isoft_fmf_include_pending' => true,
			)
		);
		$children = is_array( $children ) ? count( $children ) : 0;
		if ( $children > 0 ) {
			return sprintf(
				/* translators: 1: category name, 2: number of subcategories */
				_n(
					'Cannot delete "%1$s": it has %2$d subcategory. Move or delete it first.',
					'Cannot delete "%1$s": it has %2$d subcategories. Move or delete them first.',
					$children,
					'isoft-fm-foundation'
				),
				$name,
				$children
			);
		}

		$items = self::folder_items( isoft_fmf_category_fs_path( $term_id ) );
		if ( $items ) {
			return sprintf(
				/* translators: 1: category name, 2: number of items, 3: up to five file or folder names */
				_n(
					'Cannot delete "%1$s": its folder still contains %2$d item (%3$s). Remove it from the folder first. Files of downloads in the Trash count too, and a folder kept in sync from elsewhere has to be emptied at the source.',
					'Cannot delete "%1$s": its folder still contains %2$d items (%3$s). Remove them from the folder first. Files of downloads in the Trash count too, and a folder kept in sync from elsewhere has to be emptied at the source.',
					count( $items ),
					'isoft-fm-foundation'
				),
				$name,
				count( $items ),
				implode( ', ', array_slice( $items, 0, 5 ) ) . ( count( $items ) > 5 ? ', ...' : '' )
			);
		}

		return '';
	}

	/**
	 * Names in a folder that keep it from being empty: everything except the
	 * system clutter file managers leave behind (removed with the folder).
	 *
	 * @return string[]
	 */
	private static function folder_items( string $path ): array {
		if ( ! is_dir( $path ) ) {
			return array();
		}
		$names = scandir( $path );
		if ( false === $names ) {
			return array( '?' );
		}
		return array_values( array_diff( $names, array( '.', '..' ), self::clutter() ) );
	}

	/**
	 * File names that do not count as content in a category folder.
	 *
	 * @return string[]
	 */
	private static function clutter(): array {
		/**
		 * File names a category folder may contain and still count as empty
		 * when the category is deleted. They are removed with the folder.
		 *
		 * @param string[] $names Default: .DS_Store, Thumbs.db, desktop.ini.
		 */
		return (array) apply_filters( 'isoft_fmf_category_folder_clutter', array( '.DS_Store', 'Thumbs.db', 'desktop.ini' ) );
	}

	/**
	 * Remove an empty category folder (and its clutter). '' on success or when
	 * there is no folder; otherwise why it could not be removed.
	 */
	private function remove_folder( int $term_id ): string {
		$path = isoft_fmf_category_fs_path( $term_id );
		if ( ! file_exists( $path ) && ! is_link( $path ) ) {
			return '';
		}
		if ( is_dir( $path ) && ! is_link( $path ) ) {
			foreach ( self::clutter() as $name ) {
				if ( is_file( "{$path}/{$name}" ) ) {
					wp_delete_file( "{$path}/{$name}" );
				}
			}
			if ( self::wp_fs()->rmdir( $path, false ) || ! file_exists( $path ) ) {
				return '';
			}
		}
		return sprintf(
			/* translators: %s: folder path */
			__( 'Cannot delete this category: its folder "%s" could not be removed. It may have received files just now, or be a link or a mounted drive. Check the folder and try again.', 'isoft-fm-foundation' ),
			$path
		);
	}

	/**
	 * When a download's isoft_fmf_category assignment changes, move its files from
	 * the old category folder to the new one.
	 *
	 * Signature: set_object_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids )
	 */
	public function on_object_terms_set(
		int $object_id,
		array $terms,
		array $tt_ids,
		string $taxonomy,
		bool $append,
		array $old_tt_ids
	): void {
		unset( $terms, $append );
		if ( 'isoft_fmf_category' !== $taxonomy ) {
			return;
		}
		if ( 'isoft_fmf_file' !== get_post_type( $object_id ) ) {
			return;
		}

		// Compare term_taxonomy_ids — if no change, nothing to do.
		sort( $tt_ids );
		sort( $old_tt_ids );
		if ( $tt_ids === $old_tt_ids ) {
			return;
		}

		// A download lives in exactly one category — take the first new one.
		if ( empty( $tt_ids ) ) {
			return;
		}

		$new_tt_id = (int) $tt_ids[0];
		$new_term  = get_term_by( 'term_taxonomy_id', $new_tt_id, 'isoft_fmf_category' );
		if ( ! $new_term || is_wp_error( $new_term ) ) {
			return;
		}

		$result = self::move_download_files( $object_id, (int) $new_term->term_id );

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			add_action(
				'admin_notices',
				function () use ( $message ): void {
					echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
				}
			);
		}
	}

	private function count_downloads_in_category( int $term_id ): int {
		global $wpdb;
		// Join wp_posts and exclude trashed / non-existent rows so the guard
		// matches what the admin can actually see. Without the join, trashed
		// downloads and orphaned term_relationships rows (post deleted but
		// relationship leaked) would block the delete even though the
		// category looks empty in every listing.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Pre-delete guard on core taxonomy tables; freshness required to block orphaning.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*)
				   FROM {$wpdb->term_relationships} tr
				   JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				   JOIN {$wpdb->posts} p ON tr.object_id = p.ID
				  WHERE tt.term_id = %d
				    AND tt.taxonomy = 'isoft_fmf_category'
				    AND p.post_status != 'trash'",
				$term_id
			)
		);
	}

	// -------------------------------------------------------------------------
	// Static helpers
	// -------------------------------------------------------------------------

	/**
	 * Ensure a category folder exists on disk.
	 * Call this before any upload to handle categories created before v0.2.1.
	 *
	 * @return bool  True if the folder exists (or was just created).
	 */
	public static function ensure( int $term_id ): bool {
		$path = isoft_fmf_category_fs_path( $term_id );
		if ( file_exists( $path ) ) {
			return true;
		}
		return wp_mkdir_p( $path );
	}

	/**
	 * Move all files belonging to a download from one category folder to another.
	 * Called when a download's category assignment changes.
	 *
	 * @return true|WP_Error
	 */
	public static function move_download_files( int $download_id, int $new_category_id ): true|WP_Error {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Category reassign walks files of one download; cache busted at end of loop.
		$files = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, file_path, file_name FROM {$wpdb->prefix}isoft_fmf_files WHERE download_id = %d",
				$download_id
			)
		);

		if ( empty( $files ) ) {
			return true;
		}

		self::ensure( $new_category_id );
		$new_folder = isoft_fmf_category_fs_path( $new_category_id );
		$base       = isoft_fmf_files_dir();

		// Check every file before moving any, so a name clash on the second
		// file cannot leave the first one already moved.
		$moves = array();
		foreach ( $files as $file ) {
			if ( empty( $file->file_path ) ) {
				continue;
			}

			$old_abs = "{$base}/{$file->file_path}";
			$new_abs = "{$new_folder}/{$file->file_name}";

			if ( ! file_exists( $old_abs ) || $old_abs === $new_abs ) {
				continue; // Missing (skip, don't block) or already in place.
			}

			// Guard against overwriting an existing file in the target folder.
			if ( file_exists( $new_abs ) ) {
				return new WP_Error(
					'isoft_fmf_collision',
					sprintf(
						/* translators: %s: filename */
						__( 'Cannot move "%s" — a file with that name already exists in the target category folder.', 'isoft-fm-foundation' ),
						esc_html( $file->file_name )
					)
				);
			}
			$moves[] = array( $file, $old_abs, $new_abs );
		}

		$done = array();
		foreach ( $moves as list( $file, $old_abs, $new_abs ) ) {
			if ( ! self::wp_fs()->move( $old_abs, $new_abs, false ) ) {
				// Put back what already moved, so the files stay together.
				foreach ( array_reverse( $done ) as list( $moved, $from, $to ) ) {
					if ( self::wp_fs()->move( $to, $from, false ) ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restoring the row written above; cache busted below.
						$wpdb->update(
							"{$wpdb->prefix}isoft_fmf_files",
							array( 'file_path' => $moved->file_path ),
							array( 'id' => (int) $moved->id ),
							array( '%s' ),
							array( '%d' )
						);
					}
				}
				ISOFT_FMF_File_Manager::bust_cache_for( $download_id );
				return new WP_Error(
					'isoft_fmf_rename_failed',
					sprintf(
						/* translators: %s: filename */
						__( 'Failed to move "%s" to the new category folder. Check folder permissions.', 'isoft-fm-foundation' ),
						esc_html( $file->file_name )
					)
				);
			}

			// Update the stored path
			$new_rel = isoft_fmf_category_folder_path( $new_category_id ) . '/' . $file->file_name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Path rewrite on custom isoft_fmf_files table; cache busted below.
			$wpdb->update(
				"{$wpdb->prefix}isoft_fmf_files",
				array( 'file_path' => $new_rel ),
				array( 'id' => (int) $file->id ),
				array( '%s' ),
				array( '%d' )
			);
			$done[] = array( $file, $old_abs, $new_abs );
		}

		ISOFT_FMF_File_Manager::bust_cache_for( $download_id );
		return true;
	}
}
