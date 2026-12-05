<?php
/**
 * File details for extensions, the collision lookup and replacing a stored
 * file (Sentinel's same-name review, 0.20.0), plus the "Updated" mark.
 */
class ReplaceFileTest extends WP_UnitTestCase {

	private int $category_id;
	private int $download_id;
	private ISOFT_FMF_File_Manager $files;
	/** @var string[] */
	private array $cleanup = array();

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}isoft_fmf_files" );
		$this->files       = new ISOFT_FMF_File_Manager();
		$this->category_id = (int) wp_insert_term( 'Repl ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		ISOFT_FMF_Category_Folders::ensure( $this->category_id );
		$this->download_id = $this->download( 'draft' );
	}

	public function tear_down(): void {
		foreach ( $this->cleanup as $path ) {
			if ( is_file( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Test cleanup.
			}
		}
		remove_all_filters( 'isoft_fmf_pre_attach_file' );
		delete_option( 'isoft_fmf_updated_badge_days' );
		parent::tear_down();
	}

	private function download( string $status ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'     => 'isoft_fmf_file',
				'post_status'   => $status,
				'post_date'     => '2025-01-01 10:00:00',
				'post_date_gmt' => '2025-01-01 10:00:00',
			)
		);
		wp_set_object_terms( $id, array( $this->category_id ), 'isoft_fmf_category' );
		update_post_meta( $id, '_isoft_fmf_access_role', 'subscriber' );
		return $id;
	}

	private function source( string $content, string $name = 'src.txt' ): string {
		$path = sys_get_temp_dir() . '/isoft-fmf-repl-' . wp_generate_password( 8, false ) . '-' . $name;
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$this->cleanup[] = $path;
		return $path;
	}

	private function stored( string $name, string $content ): int {
		$id = isoft_fmf_attach_file(
			$this->download_id,
			$this->source( $content ),
			array(
				'mode'          => 'move',
				'original_name' => $name,
			)
		);
		$this->assertIsInt( $id );
		$this->cleanup[] = $this->abs( $id );
		return $id;
	}

	private function abs( int $file_id ): string {
		return isoft_fmf_files_dir() . '/' . $this->files->get_file( $file_id )->file_path;
	}

	// --- reading ---------------------------------------------------------

	public function test_a_file_on_a_restricted_draft_is_returned_in_the_public_shape(): void {
		$id = $this->stored( 'plan.txt', 'hello' );
		$this->files->set_count( $id, 7 );

		$file = isoft_fmf_get_file( $id );

		$this->assertSame( $id, $file['id'] );
		$this->assertSame( $this->download_id, $file['download_id'] );
		$this->assertSame( 'local', $file['type'] );
		$this->assertSame( 'plan.txt', $file['name'] );
		$this->assertStringEndsWith( '/plan.txt', $file['rel_path'] );
		$this->assertSame( 5, $file['size'] );
		$this->assertSame( hash( 'sha256', 'hello' ), $file['sha256'] );
		$this->assertSame( 7, $file['download_count'] );
		$this->assertNotSame( '', $file['created'] );
		$this->assertNull( isoft_fmf_get_file( 999999 ) );
	}

	public function test_a_download_lists_every_kind_of_file(): void {
		$this->stored( 'a.txt', 'a' );
		isoft_fmf_add_external_link( $this->download_id, 'https://example.org/b.pdf' );
		isoft_fmf_attach_remote_file( $this->download_id, array( 'file_name' => 'c.pdf' ) );

		$types = array_column( isoft_fmf_get_download_files( $this->download_id ), 'type' );

		$this->assertSame( array( 'local', 'external', 'remote' ), $types );
	}

	public function test_a_name_finds_the_file_it_collides_with(): void {
		$id = $this->stored( 'plan.txt', 'x' );

		$this->assertSame( $id, isoft_fmf_file_for_name( 'Plan.TXT', $this->category_id ) );
		$this->assertSame( 0, isoft_fmf_file_for_name( 'plan-v2.txt', $this->category_id ) );
		$this->assertSame( 0, isoft_fmf_file_for_name( 'plan.txt', 999999 ) );
	}

	// --- replacing -------------------------------------------------------

	public function test_replacing_keeps_the_path_and_changes_hash_size_and_modified_date(): void {
		$id      = $this->stored( 'plan.txt', 'old' );
		$path    = $this->files->get_file( $id )->file_path;
		$events  = array();
		$changed = array();
		add_action(
			'isoft_fmf_file_replaced',
			static function ( $file_id ) use ( &$events ): void {
				$events[] = $file_id;
			}
		);
		add_action(
			'isoft_fmf_content_changed',
			static function ( $type, $object_id ) use ( &$changed ): void {
				$changed[] = $type . ':' . $object_id;
			},
			10,
			2
		);
		$source = $this->source( 'new content' );

		$result = isoft_fmf_replace_file( $id, $source );

		$this->assertIsArray( $result );
		$this->assertSame( hash( 'sha256', 'new content' ), $result['file_hash'] );
		$this->assertSame( 11, $result['file_size'] );
		$this->assertSame( hash( 'sha256', 'old' ), $result['previous_hash'] );
		$row = $this->files->get_file( $id );
		$this->assertSame( $path, $row->file_path );
		$this->assertSame( 'new content', file_get_contents( $this->abs( $id ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test read.
		$this->assertFileExists( $source, 'copy leaves the source' );
		$this->assertSame( array( $id ), $events );
		$this->assertContains( 'download:' . $this->download_id, $changed );
		$this->assertGreaterThan( strtotime( '2025-06-01' ), strtotime( get_post( $this->download_id )->post_modified_gmt . ' UTC' ) );
		$this->assertGreaterThan( 0, isoft_fmf_download_updated_at( $this->download_id ) );
	}

	public function test_move_removes_the_source_only_after_success(): void {
		$id     = $this->stored( 'plan.txt', 'old' );
		$source = $this->source( 'new' );

		isoft_fmf_replace_file( $id, $source, array( 'mode' => 'move' ) );

		$this->assertFileDoesNotExist( $source );
	}

	public function test_a_veto_leaves_the_old_file_and_row_untouched(): void {
		$id     = $this->stored( 'plan.txt', 'old' );
		$before = (array) $this->files->get_file( $id );
		$seen   = array();
		add_filter(
			'isoft_fmf_pre_attach_file',
			static function ( $allowed, $path, $context ) use ( &$seen ) {
				$seen = $context;
				return new WP_Error( 'nope', 'Refused' );
			},
			10,
			3
		);
		$source = $this->source( 'bad' );

		$result = isoft_fmf_replace_file( $id, $source, array( 'mode' => 'move' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'replace', $seen['origin'] );
		$this->assertSame( $id, $seen['file_id'] );
		$this->assertSame( 'old', file_get_contents( $this->abs( $id ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test read.
		$this->assertEquals( $before, (array) $this->files->get_file( $id ) );
		$this->assertFileExists( $source );
		$this->assertSame( 0, isoft_fmf_download_updated_at( $this->download_id ) );
	}

	public function test_a_source_inside_storage_is_refused(): void {
		$id    = $this->stored( 'plan.txt', 'mine' );
		$other = $this->stored( 'other.txt', 'theirs' );

		$result = isoft_fmf_replace_file( $id, $this->abs( $other ), array( 'mode' => 'move' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'isoft_fmf_source_in_storage', $result->get_error_code() );
		$this->assertFileExists( $this->abs( $other ) );
		$this->assertSame( 'mine', file_get_contents( $this->abs( $id ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test read.
	}

	public function test_remote_and_external_files_are_refused(): void {
		$link   = isoft_fmf_add_external_link( $this->download_id, 'https://example.org/x.pdf' );
		$remote = isoft_fmf_attach_remote_file( $this->download_id, array( 'file_name' => 'r.pdf' ) );
		$source = $this->source( 'x' );

		$this->assertWPError( isoft_fmf_replace_file( $link, $source ) );
		$this->assertWPError( isoft_fmf_replace_file( $remote, $source ) );
		$this->assertWPError( isoft_fmf_replace_file( 999999, $source ) );
	}

	public function test_a_missing_file_is_restored_and_marked_healthy(): void {
		$id = $this->stored( 'plan.txt', 'old' );
		unlink( $this->abs( $id ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture.
		global $wpdb;
		$wpdb->update( "{$wpdb->prefix}isoft_fmf_files", array( 'is_missing' => 1 ), array( 'id' => $id ) );
		ISOFT_FMF_File_Manager::bust_cache_for( $this->download_id, $id );

		$this->assertIsArray( isoft_fmf_replace_file( $id, $this->source( 'back' ) ) );

		$this->assertFalse( isoft_fmf_get_file( $id )['is_missing'] );
		$this->assertSame( 'back', file_get_contents( $this->abs( $id ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test read.
	}

	public function test_no_temporary_file_is_left_behind(): void {
		$id = $this->stored( 'plan.txt', 'old' );

		isoft_fmf_replace_file( $id, $this->source( 'new' ) );

		$this->assertSame( array(), glob( dirname( $this->abs( $id ) ) . '/.*isoft-replace-*' ) );
	}

	// --- the "Updated" mark -------------------------------------------------

	public function test_the_updated_mark_is_off_until_the_site_sets_days(): void {
		$id = $this->stored( 'plan.txt', 'old' );
		isoft_fmf_replace_file( $id, $this->source( 'new' ) );

		$this->assertFalse( isoft_fmf_download_is_updated( $this->download_id ) );

		update_option( 'isoft_fmf_updated_badge_days', 7 );
		$this->assertTrue( isoft_fmf_download_is_updated( $this->download_id ) );

		update_post_meta( $this->download_id, '_isoft_fmf_updated_at', time() - 8 * DAY_IN_SECONDS );
		$this->assertFalse( isoft_fmf_download_is_updated( $this->download_id ) );
	}

	public function test_features_are_announced(): void {
		foreach ( array( 'file_info', 'replace_file', 'updated_mark' ) as $feature ) {
			$this->assertTrue( isoft_fmf_has_feature( $feature ), $feature );
		}
	}
}
