<?php
/**
 * Moving a library between Foundation sites (Nomad, 0.20.0): reading and
 * writing what a move needs, the download log and daily statistics out and
 * in, and the log in WordPress's privacy tools.
 */
class LibraryTransferTest extends WP_UnitTestCase {

	private int $category_id;
	private int $download_id;
	private int $file_id;
	/** @var string[] */
	private array $cleanup = array();

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->prefix}isoft_fmf_download_log" );
		$wpdb->query( "DELETE FROM {$wpdb->prefix}isoft_fmf_download_daily" );
		update_option( 'isoft_fmf_enable_logging', 1 );
		isoft_fmf_get_settings( true );
		update_option( 'isoft_fmf_enable_detailed_logging', 0 );
		isoft_fmf_get_settings( true );

		$cat               = isoft_fmf_create_category( array( 'name' => 'Lib ' . wp_generate_password( 6, false ) ) );
		$this->category_id = $cat['term_id'];
		$this->download_id = self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $this->download_id, array( $this->category_id ), 'isoft_fmf_category' );
		$this->file_id = isoft_fmf_attach_file( $this->download_id, $this->source( 'content' ), array( 'original_name' => 'doc.txt' ) );
		$this->cleanup[] = isoft_fmf_files_dir() . '/' . isoft_fmf_get_file( $this->file_id )['rel_path'];
	}

	public function tear_down(): void {
		foreach ( $this->cleanup as $path ) {
			if ( is_file( $path ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink -- Test cleanup.
			}
		}
		delete_option( 'isoft_fmf_enable_detailed_logging' );
		update_option( 'isoft_fmf_enable_logging', 1 );
		isoft_fmf_get_settings( true );
		parent::tear_down();
	}

	private function source( string $content ): string {
		$path = sys_get_temp_dir() . '/isoft-fmf-lib-' . wp_generate_password( 8, false ) . '.txt';
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
		$this->cleanup[] = $path;
		return $path;
	}

	private function row( string $key, string $when = '2024-03-05 10:20:30', array $extra = array() ): array {
		return array_merge(
			array(
				'download_id'     => $this->download_id,
				'file_id'         => $this->file_id,
				'downloaded_at'   => $when,
				'idempotency_key' => $key,
			),
			$extra
		);
	}

	// --- write: dates, category icon and order ------------------------------

	public function test_a_moved_file_keeps_its_date(): void {
		$local  = isoft_fmf_attach_file( $this->download_id, $this->source( 'x' ), array( 'original_name' => 'old.txt', 'created_at' => '2019-04-01 08:00:00' ) );
		$link   = isoft_fmf_add_external_link( $this->download_id, 'https://example.org/a', array( 'created_at' => '2018-01-02 03:04:05' ) );
		$remote = isoft_fmf_attach_remote_file( $this->download_id, array( 'file_name' => 'r.pdf', 'created_at' => '2017-05-06 07:08:09' ) );
		$this->cleanup[] = isoft_fmf_files_dir() . '/' . isoft_fmf_get_file( $local )['rel_path'];

		$this->assertSame( '2019-04-01 08:00:00', isoft_fmf_get_file( $local )['created'] );
		$this->assertSame( '2018-01-02 03:04:05', isoft_fmf_get_file( $link )['created'] );
		$this->assertSame( '2017-05-06 07:08:09', isoft_fmf_get_file( $remote )['created'] );
	}

	public function test_a_bad_or_future_date_is_refused(): void {
		$this->assertWPError( isoft_fmf_add_external_link( $this->download_id, 'https://example.org/a', array( 'created_at' => '2019-02-30 00:00:00' ) ) );
		$this->assertWPError( isoft_fmf_add_external_link( $this->download_id, 'https://example.org/a', array( 'created_at' => 'yesterday' ) ) );
		$this->assertWPError( isoft_fmf_attach_remote_file( $this->download_id, array( 'file_name' => 'r.pdf', 'created_at' => gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS ) ) ) );
	}

	public function test_a_category_gets_its_icon_and_order(): void {
		$cat = isoft_fmf_create_category(
			array(
				'name'       => 'Icon ' . wp_generate_password( 6, false ),
				'icon'       => 'dashicons-media-document',
				'sort_order' => 4,
			)
		);

		$this->assertSame( 'dashicons-media-document', get_term_meta( $cat['term_id'], '_isoft_fmf_cat_icon', true ) );
		$this->assertSame( 4, (int) get_term_meta( $cat['term_id'], '_isoft_fmf_cat_sort_order', true ) );
	}

	public function test_licenses_are_listed_with_every_field(): void {
		$id = isoft_fmf_create_license(
			array(
				'title'     => 'Lic ' . wp_generate_password( 6, false ),
				'url'       => 'https://example.org/lic',
				'full_text' => 'Full',
			)
		);
		$found = wp_list_filter( isoft_fmf_get_licenses(), array( 'id' => $id ) );

		$this->assertCount( 1, $found );
		$license = array_shift( $found );
		$this->assertSame( 'https://example.org/lic', $license['url'] );
		$this->assertSame( 'Full', $license['full_text'] );
		$this->assertFalse( $license['is_default'] );
	}

	// --- download meta ---------------------------------------------------------

	public function test_download_fields_are_read_and_written_by_plain_name(): void {
		$after = isoft_fmf_set_download_meta(
			$this->download_id,
			array(
				'version'       => ' 2.1 <b>',
				'author_url'    => 'javascript:alert(1)',
				'featured'      => 1,
				'require_agree' => false,
				'agree_text'    => '<p>Ok</p><script>x</script>',
			)
		);

		$this->assertSame( '2.1', $after['version'] );
		$this->assertSame( '', $after['author_url'] );
		$this->assertTrue( $after['featured'] );
		$this->assertFalse( $after['require_agree'] );
		$this->assertStringNotContainsString( '<script>', $after['agree_text'] );
		$this->assertSame( $after, isoft_fmf_get_download_meta( $this->download_id ) );
	}

	public function test_an_unknown_field_refuses_the_whole_call(): void {
		$result = isoft_fmf_set_download_meta(
			$this->download_id,
			array(
				'version'     => '9',
				'access_role' => 'public',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( '', get_post_meta( $this->download_id, '_isoft_fmf_version', true ) );
		$this->assertNull( isoft_fmf_get_download_meta( 999999 ) );
	}

	// --- log transfer -----------------------------------------------------------

	public function test_imported_rows_are_stored_once_without_counting(): void {
		$count_before = (int) get_post_meta( $this->download_id, '_isoft_fmf_download_count', true );
		$fired        = 0;
		add_action(
			'isoft_fmf_download_logged',
			static function () use ( &$fired ): void {
				++$fired;
			}
		);
		$rows = array( $this->row( 'src.example:1' ), $this->row( 'src.example:2', '2024-03-06 11:00:00' ) );

		$first  = isoft_fmf_import_log_rows( $rows );
		$second = isoft_fmf_import_log_rows( $rows );

		$this->assertSame( 2, $first['inserted'] );
		$this->assertSame( 0, $second['inserted'] );
		$this->assertSame( 2, $second['skipped'] );
		$this->assertSame( 0, $fired );
		$this->assertSame( $count_before, (int) get_post_meta( $this->download_id, '_isoft_fmf_download_count', true ) );
		$log = isoft_fmf_export_log( 0, 10 );
		$this->assertCount( 2, $log );
		$this->assertSame( '2024-03-05 10:20:30', $log[0]['downloaded_at'] );
		$this->assertSame( '2024-03-05', $log[0]['log_date'] );
	}

	public function test_rows_that_do_not_fit_this_site_are_counted_as_invalid(): void {
		$other = self::factory()->post->create( array( 'post_type' => 'isoft_fmf_file' ) );

		$result = isoft_fmf_import_log_rows(
			array(
				$this->row( '' ),
				$this->row( 'k:1', 'not a date' ),
				$this->row( 'k:2', '2024-01-01 00:00:00', array( 'download_id' => 999999 ) ),
				$this->row( 'k:3', '2024-01-01 00:00:00', array( 'download_id' => $other ) ),
				$this->row( 'k:4', '2024-01-01 00:00:00', array( 'file_id' => 0 ) ),
			)
		);

		$this->assertSame( 4, $result['invalid'] );
		$this->assertSame( 1, $result['inserted'], 'file_id 0 is a ZIP bundle row' );
	}

	public function test_personal_fields_follow_this_sites_detailed_logging(): void {
		$extra = array(
			'ip_address' => '203.0.113.9',
			'user_agent' => 'Agent',
			'referer'    => 'https://example.org/page',
		);
		isoft_fmf_import_log_rows( array( $this->row( 'p:1', '2024-01-01 00:00:00', $extra ) ) );
		update_option( 'isoft_fmf_enable_detailed_logging', 1 );
		isoft_fmf_get_settings( true );
		isoft_fmf_import_log_rows( array( $this->row( 'p:2', '2024-01-01 00:00:00', $extra ) ) );

		$log = isoft_fmf_export_log( 0, 10 );
		$this->assertNull( $log[0]['ip_address'] );
		$this->assertSame( '203.0.113.9', $log[1]['ip_address'] );
		$this->assertSame( 'Agent', $log[1]['user_agent'] );
	}

	public function test_import_is_refused_when_the_log_is_off(): void {
		update_option( 'isoft_fmf_enable_logging', 0 );
		isoft_fmf_get_settings( true );

		$this->assertWPError( isoft_fmf_import_log_rows( array( $this->row( 'off:1' ) ) ) );
	}

	public function test_daily_rows_are_rebuilt_from_the_log_and_kept_for_purged_days(): void {
		isoft_fmf_import_log_rows( array( $this->row( 'd:1' ), $this->row( 'd:2' ), $this->row( 'd:3', '2024-03-06 09:00:00' ) ) );
		isoft_fmf_import_daily_rows(
			array(
				array(
					'download_id' => $this->download_id,
					'log_date'    => '2020-01-01',
					'count'       => 40,
				),
			)
		);

		$this->assertSame( 1, isoft_fmf_rebuild_daily( array( $this->download_id ) ) );

		$daily = array();
		foreach ( isoft_fmf_export_daily( 0, '', 100 ) as $row ) {
			$daily[ $row['log_date'] ] = $row['count'];
		}
		$this->assertSame(
			array(
				'2020-01-01' => 40,
				'2024-03-05' => 2,
				'2024-03-06' => 1,
			),
			$daily
		);
	}

	public function test_daily_rows_add_up_or_replace(): void {
		$day = array(
			'download_id' => $this->download_id,
			'log_date'    => '2021-02-03',
			'count'       => 5,
		);
		isoft_fmf_import_daily_rows( array( $day ) );
		isoft_fmf_import_daily_rows( array( $day ) );
		$this->assertSame( 10, isoft_fmf_export_daily( 0, '', 10 )[0]['count'] );

		isoft_fmf_import_daily_rows( array( $day ), true );
		$this->assertSame( 5, isoft_fmf_export_daily( 0, '', 10 )[0]['count'] );
	}

	public function test_export_pages_with_a_cursor(): void {
		isoft_fmf_import_log_rows( array( $this->row( 'c:1' ), $this->row( 'c:2' ), $this->row( 'c:3' ) ) );

		$first = isoft_fmf_export_log( 0, 2 );
		$rest  = isoft_fmf_export_log( (int) end( $first )['id'], 2 );

		$this->assertCount( 2, $first );
		$this->assertCount( 1, $rest );
		$this->assertSame( 'c:3', $rest[0]['idempotency_key'] );
	}

	// --- privacy tools ------------------------------------------------------------

	public function test_a_persons_rows_are_exported_and_erased_but_stay_counted(): void {
		update_option( 'isoft_fmf_enable_detailed_logging', 1 );
		isoft_fmf_get_settings( true );
		$user = self::factory()->user->create( array( 'user_email' => 'person@example.org' ) );
		isoft_fmf_import_log_rows(
			array(
				$this->row( 'u:1', '2024-01-01 00:00:00', array( 'user_id' => $user, 'ip_address' => '198.51.100.4' ) ),
				$this->row( 'u:2', '2024-01-02 00:00:00' ),
			)
		);

		$this->assertArrayHasKey( 'isoft-fm-foundation', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'isoft-fm-foundation', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );

		$export = ISOFT_FMF_Privacy::export( 'person@example.org' );
		$this->assertCount( 1, $export['data'] );
		$this->assertContains( '198.51.100.4', array_column( $export['data'][0]['data'], 'value' ) );

		$erased = ISOFT_FMF_Privacy::erase( 'person@example.org' );
		$this->assertTrue( $erased['items_removed'] );
		$this->assertTrue( $erased['done'] );

		$log = isoft_fmf_export_log( 0, 10 );
		$this->assertCount( 2, $log, 'rows stay, so statistics stay right' );
		$this->assertNull( $log[0]['user_id'] );
		$this->assertNull( $log[0]['ip_address'] );
		$this->assertSame( array(), ISOFT_FMF_Privacy::export( 'person@example.org' )['data'] );
	}

	public function test_features_are_announced(): void {
		foreach ( array( 'library_read', 'library_write', 'download_meta', 'log_transfer', 'privacy_tools' ) as $feature ) {
			$this->assertTrue( isoft_fmf_has_feature( $feature ), $feature );
		}
	}
}
