<?php
/**
 * 0.20.1: parent category roles reach downloads in subcategories, the
 * statistics first paint, clean links with encoded names, "External links
 * only" in shortcodes, and the whole-storage search used by Broken Links.
 */
class Fixes0201Test extends WP_UnitTestCase {

	/** @var string[] */
	private array $cleanup = array();

	public function tear_down(): void {
		foreach ( $this->cleanup as $path ) {
			if ( is_file( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Test cleanup.
			}
		}
		foreach ( array( 'isoft_fmf_clean_links', 'isoft_fmf_default_access_role', ISOFT_FMF_Access_Control::RECOMPUTE_FLAG ) as $option ) {
			delete_option( $option );
		}
		parent::tear_down();
	}

	private function category( string $name, int $parent = 0, string $role = '' ): int {
		$id = (int) wp_insert_term( $name . ' ' . wp_generate_password( 5, false ), 'isoft_fmf_category', array( 'parent' => $parent ) )['term_id'];
		if ( '' !== $role ) {
			update_term_meta( $id, '_isoft_fmf_cat_access_role', $role );
		}
		return $id;
	}

	private function download( int $category, string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => $status,
			)
		);
		update_post_meta( $id, '_isoft_fmf_access_role', 'inherit' );
		wp_set_object_terms( $id, array( $category ), 'isoft_fmf_category' );
		return $id;
	}

	private function attach( int $download_id, string $content, string $name ): int {
		$src = sys_get_temp_dir() . '/isoft-fmf-0201-' . wp_generate_password( 8, false ) . '.txt';
		file_put_contents( $src, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$id = isoft_fmf_attach_file(
			$download_id,
			$src,
			array(
				'mode'          => 'move',
				'original_name' => $name,
			)
		);
		$this->assertIsInt( $id );
		$this->cleanup[] = isoft_fmf_files_dir() . '/' . isoft_fmf_get_file( $id )['rel_path'];
		return $id;
	}

	private function role( int $download_id ): string {
		return ( new ISOFT_FMF_Access_Control() )->recompute_effective_role( $download_id );
	}

	// --- 1.1 parent category roles -------------------------------------------

	public function test_a_subcategory_inherits_its_parents_restriction(): void {
		update_option( 'isoft_fmf_default_access_role', 'public' );
		$members = $this->category( 'Members', 0, 'subscriber' );
		$child   = $this->category( 'Child', $members );
		$grand   = $this->category( 'Grandchild', $child );

		$this->assertSame( 'subscriber', $this->role( $this->download( $child ) ) );
		$this->assertSame( 'subscriber', $this->role( $this->download( $grand ) ) );
		$this->assertFalse( isoft_fmf_category_is_public( $grand ), 'same rule as the category listing' );
	}

	public function test_a_public_subcategory_does_not_open_a_restricted_parent(): void {
		$staff = $this->category( 'Staff', 0, 'editor' );
		$open  = $this->category( 'Open', $staff, 'public' );

		$this->assertSame( 'editor', $this->role( $this->download( $open ) ) );
	}

	public function test_a_stricter_subcategory_wins(): void {
		$members = $this->category( 'Members', 0, 'subscriber' );
		$admins  = $this->category( 'Admins', $members, 'administrator' );

		$this->assertSame( 'administrator', $this->role( $this->download( $admins ) ) );
	}

	public function test_restricting_a_parent_reaches_downloads_in_its_subcategories(): void {
		update_option( 'isoft_fmf_default_access_role', 'public' );
		$parent = $this->category( 'Parent' );
		$child  = $this->category( 'Child', $parent );
		$id     = $this->download( $child );
		$this->assertSame( 'public', $this->role( $id ) );

		update_term_meta( $parent, '_isoft_fmf_cat_access_role', 'subscriber' );
		( new ISOFT_FMF_Access_Control() )->on_category_edited( $parent );

		$this->assertSame( 'subscriber', get_post_meta( $id, ISOFT_FMF_Access_Control::EFFECTIVE_META_KEY, true ) );
	}

	public function test_the_upgrade_recomputes_existing_downloads_once(): void {
		$members = $this->category( 'Members', 0, 'subscriber' );
		$child   = $this->category( 'Child', $members );
		$id      = $this->download( $child );
		// What 0.20.0 and earlier stored for it.
		update_post_meta( $id, ISOFT_FMF_Access_Control::EFFECTIVE_META_KEY, 'public' );
		update_option( ISOFT_FMF_Access_Control::RECOMPUTE_FLAG, 1 );

		( new ISOFT_FMF_Access_Control() )->maybe_recompute_subcategories();

		$this->assertSame( 'subscriber', get_post_meta( $id, ISOFT_FMF_Access_Control::EFFECTIVE_META_KEY, true ) );
		$this->assertFalse( get_option( ISOFT_FMF_Access_Control::RECOMPUTE_FLAG ) );
	}

	// --- 1.2 statistics first paint ------------------------------------------

	public function test_the_statistics_first_paint_has_the_refresh_shape(): void {
		$payload = ISOFT_FMF_Rest_Api::stats_payload();

		$this->assertArrayHasKey( 'logging_enabled', $payload );
		foreach ( $payload['daily_30d'] as $day => $count ) {
			$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}$/', (string) $day );
			$this->assertIsInt( $count );
		}
	}

	// --- 1.3 clean links -----------------------------------------------------

	public function test_an_encoded_slug_is_not_encoded_twice(): void {
		global $wpdb;
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'isoft_fmf_clean_links', 1 );
		$id = $this->download( $this->category( 'Links' ) );
		// A slug kept percent-encoded, as migrated sites have them.
		$wpdb->update( $wpdb->posts, array( 'post_name' => '%d0%be%d0%b4%d0%bb%d1%83%d0%ba%d0%b0' ), array( 'ID' => $id ) );
		clean_post_cache( $id );

		$url = isoft_fmf_get_bundle_url( $id );

		$this->assertStringNotContainsString( '%25', $url );
		$this->assertStringContainsString( '/zip/' . $id . '/%D0%BE%D0%B4%D0%BB%D1%83%D0%BA%D0%B0.zip', $url );
	}

	// --- 1.4 "External links only" -------------------------------------------

	public function test_shortcodes_offer_only_the_external_link(): void {
		update_option( 'isoft_fmf_default_access_role', 'public' );
		$id       = $this->download( $this->category( 'Ext' ) );
		$local    = $this->attach( $id, 'backup copy', 'backup.txt' );
		$external = isoft_fmf_add_external_link( $id, 'https://example.org/plan.pdf' );
		update_post_meta( $id, '_isoft_fmf_external_only', 1 );
		$this->role( $id );

		// The button for the external link goes through the counted address
		// (0.20.3), never to the local backup.
		$button = do_shortcode( '[isoft_fmf_download id="' . $id . '" style="button-only"]' );
		$this->assertStringContainsString( 'isoft_fmf_download=' . $external, $button );
		$this->assertStringNotContainsString( 'isoft_fmf_download=' . $local, $button );

		$this->assertSame( '', do_shortcode( '[isoft_fmf_button file_id="' . $local . '"]' ) );
		$this->assertNotSame( '', do_shortcode( '[isoft_fmf_button file_id="' . $external . '"]' ) );
	}

	public function test_no_button_for_a_draft(): void {
		update_option( 'isoft_fmf_default_access_role', 'public' );
		$id   = $this->download( $this->category( 'Draft' ), 'draft' );
		$file = $this->attach( $id, 'draft content', 'draft.txt' );
		$this->role( $id );

		$this->assertSame( '', do_shortcode( '[isoft_fmf_button file_id="' . $file . '"]' ) );
	}

	// --- review follow-up -----------------------------------------------------

	public function test_the_download_attribute_survives_kses(): void {
		// WordPress core allows `download` on links (valueless); the second
		// review said it was stripped. This keeps the answer checked.
		$html = '<a href="https://example.org/f.pdf" class="x" download rel="nofollow">F</a>';

		$this->assertStringContainsString( ' download', wp_kses( $html, isoft_fmf_allowed_html() ) );
	}

	public function test_exports_follow_the_log_screen_limits(): void {
		global $wpdb;
		$mine   = $this->category( 'Mine' );
		$theirs = $this->category( 'Theirs' );
		$in     = $this->download( $mine );
		$out    = $this->download( $theirs );
		foreach ( array( $in, $out ) as $download_id ) {
			$wpdb->insert(
				$wpdb->prefix . 'isoft_fmf_download_log',
				array(
					'download_id'   => $download_id,
					'file_id'       => 0,
					'ip_address'    => '203.0.113.9',
					'user_agent'    => 'Agent',
					'downloaded_at' => current_time( 'mysql' ),
					'log_date'      => current_time( 'Y-m-d' ),
				)
			);
		}
		delete_option( 'isoft_fmf_enable_detailed_logging' );
		$editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $editor, '_isoft_fmf_allowed_categories', array( $mine ) );
		ISOFT_FMF_Category_Acl::flush_user( $editor );
		get_user_by( 'id', $editor )->add_cap( 'isoft_fmf_export_logs' );
		wp_set_current_user( $editor );

		$rows = json_decode( ( new ISOFT_FMF_Maintenance_Service() )->export_json(), true )['rows'];

		$this->assertSame( array( $in ), array_map( 'intval', array_column( $rows, 'download_id' ) ), 'only the categories of the editor' );
		$this->assertNull( $rows[0]['ip_address'], 'no IP without detailed logging' );
		$this->assertNull( $rows[0]['user_agent'] );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$all = json_decode( ( new ISOFT_FMF_Maintenance_Service() )->export_json(), true )['rows'];
		$this->assertGreaterThanOrEqual( 2, count( $all ) );
		$this->assertContains( '203.0.113.9', array_column( $all, 'ip_address' ) );
	}

	// --- whole-storage search (Broken Links) ---------------------------------

	public function test_the_storage_search_skips_other_records_and_hidden_folders(): void {
		// Unique content: files other tests leave on disk belong to no record.
		$bytes = 'same bytes ' . wp_generate_password( 24, false );
		$cat   = $this->category( 'Search' );
		$mine  = $this->attach( $this->download( $cat ), $bytes, 'mine.txt' );
		$other = $this->attach( $this->download( $cat ), $bytes, 'other.txt' );
		$row   = ( new ISOFT_FMF_File_Manager() )->get_file( $mine );
		unlink( isoft_fmf_files_dir() . '/' . $row->file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.

		$cache = isoft_fmf_files_dir() . '/.bundle-cache';
		wp_mkdir_p( $cache );
		file_put_contents( $cache . '/copy.txt', $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$this->cleanup[] = $cache . '/copy.txt';

		$this->assertNull( ISOFT_FMF_File_Integrity::find_by_hash_anywhere( $row ), 'neither the other record nor the cache' );
		$this->assertStringEndsWith( '/other.txt', isoft_fmf_get_file( $other )['rel_path'] );

		$loose = isoft_fmf_category_fs_path( $cat ) . '/moved.txt';
		file_put_contents( $loose, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$this->cleanup[] = $loose;

		$this->assertSame( str_replace( '\\', '/', $loose ), str_replace( '\\', '/', (string) ISOFT_FMF_File_Integrity::find_by_hash_anywhere( $row ) ) );
	}
}
