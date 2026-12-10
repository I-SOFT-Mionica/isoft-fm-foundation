<?php
/**
 * 0.19.3: fixes from the pre-1.0 audit. Category ACL on block-editor (REST)
 * saves, download log access, pending categories on the site itself, file
 * reorder ownership, X-Accel path, rate-limit window, CSV cells, the
 * agreement markup allowlist and the rewrite flush on slug changes.
 */

class AuditFixesTest extends WP_UnitTestCase {

	private int $allowed_cat;
	private int $other_cat;
	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->allowed_cat = (int) wp_insert_term( 'Allowed ' . wp_generate_password( 4, false ), 'isoft_fmf_category' )['term_id'];
		$this->other_cat   = (int) wp_insert_term( 'Other ' . wp_generate_password( 4, false ), 'isoft_fmf_category' )['term_id'];
		$this->editor      = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $this->editor, '_isoft_fmf_allowed_categories', array( $this->allowed_cat ) );
		ISOFT_FMF_Category_Acl::flush_user( $this->editor );
		delete_option( ISOFT_FMF_Log_Access::OPTION );

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	private function download_in( int $term_id, string $status = 'publish' ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => $status,
			)
		);
		wp_set_object_terms( $id, array( $term_id ), 'isoft_fmf_category' );
		return $id;
	}

	// 1.1 ------------------------------------------------------------------

	public function test_rest_create_in_a_forbidden_category_is_rejected(): void {
		wp_set_current_user( $this->editor );
		$request = new WP_REST_Request( 'POST', '/wp/v2/isoft-fmf-downloads' );
		$request->set_body_params(
			array(
				'title'              => 'Sneaky',
				'status'             => 'draft',
				'isoft_fmf_category' => array( $this->other_cat ),
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'isoft_fmf_category_forbidden', $response->get_data()['code'] );
	}

	public function test_rest_move_out_of_own_category_is_rejected(): void {
		$id = $this->download_in( $this->allowed_cat, 'draft' );
		wp_set_current_user( $this->editor );
		$request = new WP_REST_Request( 'POST', '/wp/v2/isoft-fmf-downloads/' . $id );
		$request->set_body_params( array( 'isoft_fmf_category' => array( $this->other_cat ) ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->assertSame( array( $this->allowed_cat ), wp_get_object_terms( $id, 'isoft_fmf_category', array( 'fields' => 'ids' ) ) );
	}

	public function test_rest_save_in_own_category_works(): void {
		wp_set_current_user( $this->editor );
		$request = new WP_REST_Request( 'POST', '/wp/v2/isoft-fmf-downloads' );
		$request->set_body_params(
			array(
				'title'              => 'Fine',
				'status'             => 'draft',
				'isoft_fmf_category' => array( $this->allowed_cat ),
			)
		);
		$this->assertSame( 201, rest_do_request( $request )->get_status() );
	}

	// 1.5 ------------------------------------------------------------------

	public function test_log_is_administrators_only_by_default(): void {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertTrue( ISOFT_FMF_Log_Access::can_view( $admin ) );
		$this->assertFalse( ISOFT_FMF_Log_Access::can_view( $this->editor ) );

		wp_set_current_user( $this->editor );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/isoft-fm-foundation/v1/logs' ) )->get_status() );
		// Statistics stay open to editors.
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/isoft-fm-foundation/v1/stats/overview' ) )->get_status() );
	}

	public function test_setting_opens_the_log_to_editors_for_their_categories(): void {
		global $wpdb;
		update_option( ISOFT_FMF_Log_Access::OPTION, 1 );
		$mine   = $this->download_in( $this->allowed_cat );
		$theirs = $this->download_in( $this->other_cat );
		foreach ( array( $mine, $theirs ) as $id ) {
			$wpdb->insert(
				$wpdb->prefix . 'isoft_fmf_download_log',
				array(
					'download_id'   => $id,
					'file_id'       => 0,
					'downloaded_at' => current_time( 'mysql' ),
					'log_date'      => current_time( 'Y-m-d' ),
				)
			);
		}

		wp_set_current_user( $this->editor );
		$this->assertTrue( ISOFT_FMF_Log_Access::can_view() );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/isoft-fm-foundation/v1/logs' ) );
		$this->assertSame( 200, $response->get_status() );
		$ids = array_map( static fn( $row ) => (int) $row->download_id, $response->get_data()['items'] );
		$this->assertContains( $mine, $ids );
		$this->assertNotContains( $theirs, $ids );
	}

	// 2.1 ------------------------------------------------------------------

	public function test_downloads_in_a_pending_category_are_hidden_on_the_site(): void {
		$id = $this->download_in( $this->other_cat );
		update_term_meta( $this->other_cat, ISOFT_FMF_Category_Pending::META, 1 );
		ISOFT_FMF_Category_Pending::flush();
		wp_set_current_user( 0 );

		$this->assertTrue( ISOFT_FMF_Category_Pending::hides_download( $id ) );
		$found = ( new WP_Query(
			array(
				'post_type'      => 'isoft_fmf_file',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		) )->posts;
		$this->assertNotContains( $id, array_map( 'intval', $found ) );

		// Category managers still see it.
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( ISOFT_FMF_Category_Pending::hides_download( $id ) );
	}

	// 1.2 ------------------------------------------------------------------

	public function test_reorder_skips_files_of_downloads_the_user_cannot_edit(): void {
		global $wpdb;
		$foreign = $this->download_in( $this->other_cat );
		$wpdb->insert(
			$wpdb->prefix . 'isoft_fmf_files',
			array(
				'download_id' => $foreign,
				'file_type'   => 'external',
				'sort_order'  => 5,
			)
		);
		$file_id = (int) $wpdb->insert_id;

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$_POST['nonce']             = wp_create_nonce( 'isoft_fmf_admin' );
		$_REQUEST['nonce']          = $_POST['nonce'];
		$_POST['order']             = array( $file_id => 0 );
		add_filter( 'wp_die_ajax_handler', static fn() => static function () {} );
		add_filter( 'wp_doing_ajax', '__return_true' );
		ob_start();
		( new ISOFT_FMF_Admin_Meta_Boxes() )->ajax_save_order();
		ob_end_clean();
		wp_cache_flush();

		$this->assertSame( 5, (int) $wpdb->get_var( $wpdb->prepare( "SELECT sort_order FROM {$wpdb->prefix}isoft_fmf_files WHERE id = %d", $file_id ) ) );
	}

	// 2.2, 2.3, 1.4, 2.4, 2.5 ----------------------------------------------

	public function test_xaccel_path_keeps_category_folders(): void {
		$base = isoft_fmf_files_dir();
		wp_mkdir_p( $base . '/zakoni/2026' );
		$this->assertSame( 'zakoni/2026/odluka%20br%201.pdf', ISOFT_FMF_Download_Handler::internal_path( $base . '/zakoni/2026/odluka br 1.pdf' ) );
	}

	public function test_rate_limit_window_does_not_slide_and_head_is_not_counted(): void {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertFalse( ISOFT_FMF_Download_Handler::rate_limited( 2 ) );
		$this->assertFalse( ISOFT_FMF_Download_Handler::rate_limited( 2 ) );
		$this->assertTrue( ISOFT_FMF_Download_Handler::rate_limited( 2 ) );

		// Two counted so far. HEAD requests are checked but not counted.
		$_SERVER['REQUEST_METHOD'] = 'HEAD';
		$this->assertFalse( ISOFT_FMF_Download_Handler::rate_limited( 3 ) );
		$this->assertFalse( ISOFT_FMF_Download_Handler::rate_limited( 3 ) );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$this->assertFalse( ISOFT_FMF_Download_Handler::rate_limited( 3 ) );
		$this->assertTrue( ISOFT_FMF_Download_Handler::rate_limited( 3 ) );
	}

	public function test_csv_cells_cannot_start_a_formula(): void {
		$this->assertSame( "'=HYPERLINK(\"x\")", isoft_fmf_csv_cell( '=HYPERLINK("x")' ) );
		$this->assertSame( "'@SUM(A1)", isoft_fmf_csv_cell( '@SUM(A1)' ) );
		$this->assertSame( 'Mozilla/5.0', isoft_fmf_csv_cell( 'Mozilla/5.0' ) );
		$this->assertSame( 42, isoft_fmf_csv_cell( 42 ) );
	}

	public function test_agreement_container_survives_kses(): void {
		$html = '<div id="isoft-fmf-agree-content-1" class="isoft-fmf-agree-content" hidden>Terms</div>';
		$out  = wp_kses( $html, isoft_fmf_allowed_html() );

		// WordPress 7.2 may reorder attributes; each must survive.
		$this->assertStringContainsString( 'id="isoft-fmf-agree-content-1"', $out );
		$this->assertStringContainsString( 'class="isoft-fmf-agree-content"', $out );
		$this->assertMatchesRegularExpression( '/<div[^>]*\shidden[\s>]/', $out );
		$this->assertStringContainsString( '>Terms</div>', $out );
	}

	public function test_changing_a_slug_queues_a_rewrite_flush(): void {
		( new ISOFT_FMF_Post_Type() )->register_hooks();
		delete_option( 'isoft_fmf_flush_rewrite_rules' );
		update_option( 'isoft_fmf_category_slug', 'kategorije-' . wp_generate_password( 4, false, false ) );
		$this->assertSame( 1, (int) get_option( 'isoft_fmf_flush_rewrite_rules' ) );
	}
}
