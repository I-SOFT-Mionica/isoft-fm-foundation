<?php
/**
 * ISOFT_FMF_File_Integrity tests — missing detection, inode relink, auto-republish.
 *
 * These tests create real files under isoft_fmf_files_dir() so inode/hash behavior is
 * exercised end-to-end. POSIX inode recovery is skipped on Windows runners.
 */

class IntegrityTest extends WP_UnitTestCase {

	private ISOFT_FMF_File_Integrity $integrity;
	private int $download_id;
	private int $term_id;
	private string $category_dir;

	public function set_up(): void {
		parent::set_up();
		$this->integrity = new ISOFT_FMF_File_Integrity();

		// Create category + its folder.
		$term           = wp_insert_term( 'Integrity Cat', 'isoft_fmf_category', array( 'slug' => 'integrity-cat' ) );
		$this->term_id  = (int) $term['term_id'];
		$this->category_dir = isoft_fmf_category_fs_path( $this->term_id );
		if ( ! is_dir( $this->category_dir ) ) {
			wp_mkdir_p( $this->category_dir );
		}

		$this->download_id = (int) isoft_fmf_create_draft_download( array( 'title' => 'Integrity Host' ) );
		wp_set_object_terms( $this->download_id, array( $this->term_id ), 'isoft_fmf_category' );
		wp_update_post(
			array(
				'ID'          => $this->download_id,
				'post_status' => 'publish',
			)
		);

		// Ensure inode option is on for these tests — turned off individually where needed.
		update_option( 'isoft_fmf_integrity_use_inode', 1 );
		update_option( 'isoft_fmf_integrity_autorelink', 1 );
	}

	public function tear_down(): void {
		// Remove leftover files from the category folder.
		if ( is_dir( $this->category_dir ) ) {
			foreach ( (array) @scandir( $this->category_dir ) as $e ) {
				if ( '.' === $e || '..' === $e ) {
					continue;
				}
				@unlink( $this->category_dir . '/' . $e );
			}
		}
		parent::tear_down();
	}

	// ─────────────────────────────────────────────────────────────────────────
	// Helpers
	// ─────────────────────────────────────────────────────────────────────────

	/** Create a real file on disk and a matching wp_isoft_fmf_files row; returns row id. */
	private function make_local_file( string $name, string $contents ): int {
		global $wpdb;
		$abs      = $this->category_dir . '/' . $name;
		file_put_contents( $abs, $contents );
		$rel      = ltrim( str_replace( isoft_fmf_files_dir(), '', $abs ), '/\\' );
		$rel      = str_replace( '\\', '/', $rel );
		$hash     = hash_file( 'sha256', $abs );
		$inode    = (int) @fileinode( $abs );

		$wpdb->insert(
			$wpdb->prefix . 'isoft_fmf_files',
			array(
				'download_id' => $this->download_id,
				'file_type'   => 'local',
				'file_name'   => $name,
				'file_path'   => $rel,
				'file_size'   => filesize( $abs ),
				'file_hash'   => $hash,
				'inode'       => $inode ?: null,
				'title'       => $name,
				'is_missing'  => 0,
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%d' )
		);
		return (int) $wpdb->insert_id;
	}

	private function get_row( int $id ): object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}isoft_fmf_files WHERE id = %d", $id ) );
	}

	// ─────────────────────────────────────────────────────────────────────────
	// Tests
	// ─────────────────────────────────────────────────────────────────────────

	public function test_is_missing_flag_defaults_zero_on_insert(): void {
		$id  = $this->make_local_file( 'a.txt', 'alpha' );
		$row = $this->get_row( $id );
		$this->assertSame( 0, (int) $row->is_missing );
		$this->assertNull( $row->missing_since );
	}

	public function test_handle_missing_marks_row_and_sets_timestamp(): void {
		$id  = $this->make_local_file( 'b.txt', 'beta' );
		$row = $this->get_row( $id );
		unlink( $this->category_dir . '/b.txt' );

		$mode = ISOFT_FMF_File_Integrity::handle_missing( $row, $this->download_id );
		$this->assertSame( 'unpublished', $mode );

		$row = $this->get_row( $id );
		$this->assertSame( 1, (int) $row->is_missing );
		$this->assertNotNull( $row->missing_since );
	}

	public function test_handle_missing_is_idempotent(): void {
		$id  = $this->make_local_file( 'c.txt', 'gamma' );
		$row = $this->get_row( $id );
		unlink( $this->category_dir . '/c.txt' );

		ISOFT_FMF_File_Integrity::handle_missing( $row, $this->download_id );
		$first_notices = count( (array) get_option( 'isoft_fmf_admin_notices', array() ) );

		// Second call must not re-queue (pass the post-update row, which now has is_missing=1).
		$row2 = $this->get_row( $id );
		ISOFT_FMF_File_Integrity::handle_missing( $row2, $this->download_id );
		$second_notices = count( (array) get_option( 'isoft_fmf_admin_notices', array() ) );

		$this->assertSame( $first_notices, $second_notices );
	}

	public function test_handle_missing_unpublishes_when_all_files_missing(): void {
		$id  = $this->make_local_file( 'd.txt', 'delta' );
		$row = $this->get_row( $id );
		unlink( $this->category_dir . '/d.txt' );

		ISOFT_FMF_File_Integrity::handle_missing( $row, $this->download_id );
		$this->assertSame( 'draft', get_post_status( $this->download_id ) );
		$this->assertNotEmpty( get_post_meta( $this->download_id, '_isoft_fmf_auto_unpublished_at', true ) );
	}

	public function test_handle_missing_does_not_unpublish_when_other_files_healthy(): void {
		$id1 = $this->make_local_file( 'e1.txt', 'e1' );
		$id2 = $this->make_local_file( 'e2.txt', 'e2' );
		$row1 = $this->get_row( $id1 );
		unlink( $this->category_dir . '/e1.txt' );

		$mode = ISOFT_FMF_File_Integrity::handle_missing( $row1, $this->download_id );
		$this->assertSame( 'partial', $mode );
		$this->assertSame( 'publish', get_post_status( $this->download_id ) );
		$this->assertEmpty( get_post_meta( $this->download_id, '_isoft_fmf_auto_unpublished_at', true ) );
	}

	public function test_try_relink_by_inode_updates_path(): void {
		if ( 0 === (int) @fileinode( __FILE__ ) ) {
			$this->markTestSkipped( 'Filesystem does not expose POSIX inodes.' );
		}

		$id = $this->make_local_file( 'f.txt', 'foxtrot' );
		// Rename in place — inode stable on POSIX.
		rename( $this->category_dir . '/f.txt', $this->category_dir . '/f-renamed.txt' );

		$row = $this->get_row( $id );
		$ok  = $this->integrity->try_relink_by_inode( $row );
		$this->assertTrue( $ok );

		$row = $this->get_row( $id );
		$this->assertSame( 'f-renamed.txt', $row->file_name );
		$this->assertStringContainsString( 'f-renamed.txt', (string) $row->file_path );
	}

	public function test_try_relink_returns_false_when_inode_absent(): void {
		$id  = $this->make_local_file( 'g.txt', 'golf' );
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'isoft_fmf_files', array( 'inode' => null ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
		unlink( $this->category_dir . '/g.txt' );

		$row = $this->get_row( $id );
		$this->assertFalse( $this->integrity->try_relink_by_inode( $row ) );
	}

	public function test_integrity_scan_heals_previously_missing_file_when_restored(): void {
		$id  = $this->make_local_file( 'h.txt', 'hotel' );
		global $wpdb;
		// Pretend the row was flagged missing previously.
		$wpdb->update(
			$wpdb->prefix . 'isoft_fmf_files',
			array(
				'is_missing'    => 1,
				'missing_since' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		// File is present at its expected path, so the scan should heal it.
		$summary = $this->integrity->run_scheduled_check();
		$this->assertGreaterThanOrEqual( 1, $summary['healed'] );

		$row = $this->get_row( $id );
		$this->assertSame( 0, (int) $row->is_missing );
		$this->assertNull( $row->missing_since );
	}

	private function summary_notices(): array {
		return array_values(
			array_filter(
				(array) get_option( 'isoft_fmf_admin_notices', array() ),
				static function ( $notice ) {
					return false !== strpos( (string) ( $notice['message'] ?? '' ), 'File integrity check' );
				}
			)
		);
	}

	public function test_clean_run_queues_no_summary_notice(): void {
		$this->make_local_file( 'quiet.txt', 'nothing to report' );
		delete_option( 'isoft_fmf_admin_notices' );

		$summary = $this->integrity->run_scheduled_check();

		$this->assertGreaterThanOrEqual( 1, $summary['checked'] );
		$this->assertSame( array(), $this->summary_notices(), 'a clean run is not news' );
	}

	public function test_run_with_news_queues_a_summary_notice(): void {
		$id = $this->make_local_file( 'back.txt', 'restored' );
		global $wpdb;
		$wpdb->update( $wpdb->prefix . 'isoft_fmf_files', array( 'is_missing' => 1 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
		delete_option( 'isoft_fmf_admin_notices' );

		$this->integrity->run_scheduled_check();

		$this->assertCount( 1, $this->summary_notices() );
	}

	public function test_unseen_summaries_fold_into_one(): void {
		global $wpdb;
		$id = $this->make_local_file( 'gone.txt', 'stays missing' );
		delete_option( 'isoft_fmf_admin_notices' );

		// Two nights with the file missing, nobody visiting the admin.
		$away = trailingslashit( get_temp_dir() ) . 'isoft-fmf-gone-' . wp_generate_password( 8, false );
		rename( $this->category_dir . '/gone.txt', $away ); // Outside storage, so the moved-file search cannot relink it.
		$this->integrity->run_scheduled_check();
		$this->integrity->run_scheduled_check();
		$notices = $this->summary_notices();
		$this->assertCount( 1, $notices, 'one notice, not one per night' );
		$this->assertStringContainsString( '2 runs since your last visit: 0 healed, 0 relinked, 1 still missing', $notices[0]['message'] );
		$this->assertSame( 'warning', $notices[0]['type'] );

		// Third night: the file is back. Healed adds up, missing is the latest count.
		rename( $away, $this->category_dir . '/gone.txt' );
		$this->integrity->run_scheduled_check();
		$notices = $this->summary_notices();
		$this->assertCount( 1, $notices );
		$this->assertStringContainsString( '3 runs since your last visit: 1 healed, 0 relinked, 0 still missing', $notices[0]['message'] );
		$this->assertSame( 'info', $notices[0]['type'] );
		$this->assertSame( 0, (int) $this->get_row( $id )->is_missing );

		// Once seen, the next run starts a fresh notice.
		delete_option( 'isoft_fmf_admin_notices' );
		$wpdb->update( $wpdb->prefix . 'isoft_fmf_files', array( 'is_missing' => 1 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
		$this->integrity->run_scheduled_check();
		$this->assertSame( 'File integrity check: 1 healed, 0 relinked, 0 still missing.', $this->summary_notices()[0]['message'] );
	}

	public function test_scheduled_check_reschedules_on_option_change(): void {
		update_option( 'isoft_fmf_integrity_check_enabled', 1 );
		update_option( 'isoft_fmf_integrity_check_time', '03:15' );
		$this->integrity->maybe_schedule();
		$this->assertNotFalse( wp_next_scheduled( 'isoft_fmf_integrity_check' ) );

		update_option( 'isoft_fmf_integrity_check_enabled', 0 );
		$this->integrity->reschedule();
		$this->assertFalse( wp_next_scheduled( 'isoft_fmf_integrity_check' ) );
	}

	public function test_auto_republish_only_fires_when_auto_unpublished_flag_set(): void {
		$id  = $this->make_local_file( 'i.txt', 'india' );
		$row = $this->get_row( $id );
		unlink( $this->category_dir . '/i.txt' );
		ISOFT_FMF_File_Integrity::handle_missing( $row, $this->download_id );
		$this->assertSame( 'draft', get_post_status( $this->download_id ) );

		// Restore the file contents and run the scan — should heal + auto-republish.
		file_put_contents( $this->category_dir . '/i.txt', 'india' );
		$this->integrity->run_scheduled_check();
		$this->assertSame( 'publish', get_post_status( $this->download_id ) );
		$this->assertEmpty( get_post_meta( $this->download_id, '_isoft_fmf_auto_unpublished_at', true ) );

		// Separately: a manually drafted post must NOT be auto-republished.
		$manual = (int) isoft_fmf_create_draft_download( array( 'title' => 'Manual Draft' ) );
		wp_set_object_terms( $manual, array( $this->term_id ), 'isoft_fmf_category' );
		$id2 = $this->make_local_file( 'j.txt', 'juliet' );
		global $wpdb;
		$wpdb->update(
			$wpdb->prefix . 'isoft_fmf_files',
			array(
				'download_id' => $manual,
				'is_missing'  => 1,
			),
			array( 'id' => $id2 ),
			array( '%d', '%d' ),
			array( '%d' )
		);
		// No _isoft_fmf_auto_unpublished_at meta — run scan, should heal but not publish.
		$this->integrity->run_scheduled_check();
		$this->assertSame( 'draft', get_post_status( $manual ) );
	}

	public function test_hash_relink_skips_an_identical_file_owned_by_another_record(): void {
		$mine  = $this->make_local_file( 'mine.pdf', 'same content' );
		$other = $this->make_local_file( 'other.pdf', 'same content' );
		unlink( $this->category_dir . '/mine.pdf' );

		$this->assertFalse( $this->integrity->try_relink_by_hash( $this->get_row( $mine ) ) );
		$this->assertStringEndsWith( '/mine.pdf', $this->get_row( $mine )->file_path );
		$this->assertStringEndsWith( '/other.pdf', $this->get_row( $other )->file_path );
	}

	public function test_hash_relink_still_finds_a_renamed_file_nobody_owns(): void {
		$mine = $this->make_local_file( 'old-name.pdf', 'renamed content' );
		rename( $this->category_dir . '/old-name.pdf', $this->category_dir . '/new-name.pdf' );

		$this->assertTrue( $this->integrity->try_relink_by_hash( $this->get_row( $mine ) ) );
		$this->assertStringEndsWith( '/new-name.pdf', $this->get_row( $mine )->file_path );
	}
}
