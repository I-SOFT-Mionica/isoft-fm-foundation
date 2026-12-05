<?php
/**
 * Download and ZIP links without a query string (0.20.0, opt-in), the ZIP
 * cache noticing renamed or replaced files, and a category rename
 * announcing the downloads whose files moved.
 */
class CleanLinksTest extends WP_UnitTestCase {

	private int $category_id;
	private int $download_id;
	private int $file_id;
	/** @var string[] */
	private array $cleanup = array();

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'isoft_fmf_cache_friendly_links', 1 );
		$cat               = isoft_fmf_create_category( array( 'name' => 'Links ' . wp_generate_password( 6, false ) ) );
		$this->category_id = $cat['term_id'];
		$this->download_id = self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
				'post_name'   => 'annual-report',
			)
		);
		wp_set_object_terms( $this->download_id, array( $this->category_id ), 'isoft_fmf_category' );
		update_post_meta( $this->download_id, '_isoft_fmf_access_role', 'public' );
		( new ISOFT_FMF_Access_Control() )->recompute_effective_role( $this->download_id );

		$src = sys_get_temp_dir() . '/isoft-fmf-links-' . wp_generate_password( 8, false ) . '.txt';
		file_put_contents( $src, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$this->file_id   = isoft_fmf_attach_file( $this->download_id, $src, array( 'mode' => 'move', 'original_name' => 'report.txt' ) );
		$this->cleanup[] = isoft_fmf_files_dir() . '/' . isoft_fmf_get_file( $this->file_id )['rel_path'];
	}

	public function tear_down(): void {
		foreach ( $this->cleanup as $path ) {
			if ( is_file( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Test cleanup.
			}
		}
		foreach ( array( 'isoft_fmf_clean_links', 'isoft_fmf_clean_links_base', 'isoft_fmf_cache_friendly_links' ) as $option ) {
			delete_option( $option );
		}
		parent::tear_down();
	}

	public function test_links_keep_the_query_string_by_default(): void {
		$this->assertSame( home_url( '/?isoft_fmf_download=' . $this->file_id ), isoft_fmf_get_download_url( $this->file_id ) );
		$this->assertSame( home_url( '/?isoft_fmf_bundle=' . $this->download_id ), isoft_fmf_get_bundle_url( $this->download_id ) );
	}

	public function test_clean_links_carry_the_id_and_the_file_name(): void {
		update_option( 'isoft_fmf_clean_links', 1 );

		$this->assertSame( home_url( '/file/' . $this->file_id . '/report.txt' ), isoft_fmf_get_download_url( $this->file_id ) );
		$this->assertSame( home_url( '/file/zip/' . $this->download_id . '/annual-report.zip' ), isoft_fmf_get_bundle_url( $this->download_id ) );

		update_option( 'isoft_fmf_clean_links_base', 'Preuzmi' );
		$this->assertSame( home_url( '/preuzmi/' . $this->file_id . '/report.txt' ), isoft_fmf_get_download_url( $this->file_id ) );
	}

	public function test_a_restricted_download_keeps_its_token(): void {
		update_option( 'isoft_fmf_clean_links', 1 );
		update_option( 'isoft_fmf_cache_friendly_links', 0 );

		$url = isoft_fmf_get_download_url( $this->file_id );

		$this->assertStringStartsWith( home_url( '/file/' . $this->file_id . '/report.txt?nonce=' ), $url );
	}

	public function test_plain_permalinks_keep_the_classic_links(): void {
		update_option( 'isoft_fmf_clean_links', 1 );
		$this->set_permalink_structure( '' );

		$this->assertStringContainsString( 'isoft_fmf_download=', isoft_fmf_get_download_url( $this->file_id ) );
	}

	public function test_a_clean_link_resolves_to_the_download_query_var(): void {
		update_option( 'isoft_fmf_clean_links', 1 );
		ISOFT_FMF_Download_Handler::add_clean_link_rules();
		flush_rewrite_rules( false );

		$this->go_to( home_url( '/file/' . $this->file_id . '/report.txt' ) );
		$this->assertSame( (string) $this->file_id, (string) get_query_var( 'isoft_fmf_download' ) );
		$this->assertFalse( ISOFT_FMF_Download_Handler::keep_download_url( home_url( '/' ) ) );

		$this->go_to( home_url( '/file/zip/' . $this->download_id . '/annual-report.zip' ) );
		$this->assertSame( (string) $this->download_id, (string) get_query_var( 'isoft_fmf_bundle' ) );
	}

	public function test_the_zip_cache_notices_a_renamed_or_replaced_file(): void {
		$handler   = new ISOFT_FMF_Bundle_Handler();
		$signature = new ReflectionMethod( $handler, 'current_file_signature' );
		$match     = new ReflectionMethod( $handler, 'signatures_match' );
		$files     = ( new ISOFT_FMF_File_Manager() )->get_files( $this->download_id );
		$cached    = $signature->invoke( $handler, $files );

		$this->assertTrue( $match->invoke( $handler, $cached, $cached ) );

		$renamed               = clone $files[0];
		$renamed->file_name    = 'renamed.txt';
		$this->assertFalse( $match->invoke( $handler, $signature->invoke( $handler, array( $renamed ) ), $cached ) );

		$replaced            = clone $files[0];
		$replaced->file_hash = str_repeat( 'a', 64 );
		$this->assertFalse( $match->invoke( $handler, $signature->invoke( $handler, array( $replaced ) ), $cached ) );

		unset( $cached['content'] );
		$this->assertFalse( $match->invoke( $handler, $signature->invoke( $handler, $files ), $cached ), 'an older sidecar rebuilds once' );
	}

	public function test_a_category_rename_announces_the_downloads_whose_files_moved(): void {
		$folders = new ISOFT_FMF_Category_Folders();
		$changed = array();
		add_action(
			'isoft_fmf_content_changed',
			static function ( $type, $id ) use ( &$changed ): void {
				$changed[] = $type . ':' . $id;
			},
			10,
			2
		);

		$folders->before_edit( $this->category_id, 0, 'isoft_fmf_category' );
		wp_update_term( $this->category_id, 'isoft_fmf_category', array( 'slug' => 'renamed-' . strtolower( wp_generate_password( 6, false, false ) ) ) );
		$folders->on_edited( $this->category_id, 0 );
		$this->cleanup[] = isoft_fmf_files_dir() . '/' . isoft_fmf_get_file( $this->file_id )['rel_path'];

		$this->assertContains( 'download:' . $this->download_id, $changed );
		$this->assertStringStartsWith( isoft_fmf_category_folder_path( $this->category_id ) . '/', isoft_fmf_get_file( $this->file_id )['rel_path'] );
	}

	public function test_the_feature_is_announced(): void {
		$this->assertTrue( isoft_fmf_has_feature( 'clean_links' ) );
	}
}
