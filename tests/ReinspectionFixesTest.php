<?php
/**
 * 0.19.4: fixes from the 0.19.3 re-inspection. Agreement formatting in
 * lists and compact embeds, pending categories in the single-download
 * shortcodes, category limits on the categories themselves, IP addresses
 * in the log for non-administrators, multi-file moves that check every
 * file before moving any, and who may save a shortcode category icon.
 */

class ReinspectionFixesTest extends WP_UnitTestCase {

	private int $mine;
	private int $theirs;
	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->mine   = (int) wp_insert_term( 'Mine ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category' )['term_id'];
		$this->theirs = (int) wp_insert_term( 'Theirs ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category' )['term_id'];
		$this->editor = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $this->editor, '_isoft_fmf_allowed_categories', array( $this->mine ) );
		ISOFT_FMF_Category_Acl::flush_user( $this->editor );
	}

	private function download_in( int $term_id ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $id, array( $term_id ), 'isoft_fmf_category' );
		return $id;
	}

	private function external_file( int $download_id ): int {
		global $wpdb;
		$wpdb->insert(
			$wpdb->prefix . 'isoft_fmf_files',
			array(
				'download_id'  => $download_id,
				'file_type'    => 'external',
				'file_name'    => 'doc.pdf',
				'external_url' => 'https://example.org/doc.pdf',
			)
		);
		ISOFT_FMF_File_Manager::bust_cache_for( $download_id );
		return (int) $wpdb->insert_id;
	}

	// 1. Agreement formatting --------------------------------------------

	public function test_compact_embed_keeps_agreement_formatting(): void {
		$id = $this->download_in( $this->mine );
		$this->external_file( $id );
		update_post_meta( $id, '_isoft_fmf_require_agree', 1 );
		update_post_meta( $id, '_isoft_fmf_agree_text', '<p><strong>Terms</strong></p><ul><li>One</li></ul>' );

		$html = ( new ISOFT_FMF_Shortcodes() )->download_shortcode(
			array(
				'id'    => $id,
				'style' => 'compact',
			)
		);
		$this->assertStringContainsString( '<strong>Terms</strong>', $html );
		$this->assertStringContainsString( '<li>One</li>', $html );
		// Attribute order differs between WordPress 7.1 and 7.2.
		$this->assertMatchesRegularExpression( '/<div(?=[^>]*\sid="isoft-fmf-agree-content-\d+")(?=[^>]*\sclass="isoft-fmf-agree-content")(?=[^>]*\shidden[\s>])/', $html );
	}

	// 1. Pending categories in the single-download shortcodes -------------

	public function test_single_download_shortcodes_hide_pending_downloads(): void {
		$id      = $this->download_in( $this->theirs );
		$file_id = $this->external_file( $id );
		update_term_meta( $this->theirs, ISOFT_FMF_Category_Pending::META, 1 );
		ISOFT_FMF_Category_Pending::flush();
		wp_set_current_user( 0 );

		$shortcodes = new ISOFT_FMF_Shortcodes();
		$this->assertSame( '', $shortcodes->download_shortcode( array( 'id' => $id ) ) );
		$this->assertSame( '', $shortcodes->button_shortcode( array( 'file_id' => $file_id ) ) );
	}

	// 2. Category limits on the categories themselves ---------------------

	public function test_limited_editor_edits_only_own_categories(): void {
		$child = (int) wp_insert_term( 'Child', 'isoft_fmf_category', array( 'parent' => $this->mine ) )['term_id'];
		ISOFT_FMF_Category_Acl::flush_user( $this->editor );
		wp_set_current_user( $this->editor );

		$this->assertTrue( current_user_can( 'edit_term', $this->mine ) );
		$this->assertTrue( current_user_can( 'edit_term', $child ) );
		$this->assertFalse( current_user_can( 'edit_term', $this->theirs ) );
		$this->assertFalse( current_user_can( 'delete_term', $this->theirs ) );

		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertTrue( user_can( $admin, 'edit_term', $this->theirs ) );
	}

	public function test_limited_editor_creates_categories_only_inside_own(): void {
		wp_set_current_user( $this->editor );

		$top = wp_insert_term( 'Top ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category' );
		$this->assertWPError( $top );
		$this->assertSame( 'isoft_fmf_category_forbidden', $top->get_error_code() );

		$elsewhere = wp_insert_term( 'X ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category', array( 'parent' => $this->theirs ) );
		$this->assertWPError( $elsewhere );

		$inside = wp_insert_term( 'Y ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category', array( 'parent' => $this->mine ) );
		$this->assertIsArray( $inside );

		// Background jobs (no user) are not limited.
		wp_set_current_user( 0 );
		$this->assertIsArray( wp_insert_term( 'Z ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category' ) );
	}

	public function test_limited_editor_cannot_move_a_category_out_of_own_tree(): void {
		$child = (int) wp_insert_term( 'Sub', 'isoft_fmf_category', array( 'parent' => $this->mine ) )['term_id'];
		ISOFT_FMF_Category_Acl::flush_user( $this->editor );
		wp_set_current_user( $this->editor );

		wp_update_term( $child, 'isoft_fmf_category', array( 'parent' => $this->theirs ) );
		$this->assertSame( $this->mine, (int) get_term( $child, 'isoft_fmf_category' )->parent );

		wp_update_term( $child, 'isoft_fmf_category', array( 'parent' => 0 ) );
		$this->assertSame( $this->mine, (int) get_term( $child, 'isoft_fmf_category' )->parent );
	}

	// Polish: IP addresses in the log ---------------------------------------

	public function test_editors_do_not_see_ips_when_detailed_logging_is_off(): void {
		global $wpdb;
		$id = $this->download_in( $this->mine );
		$wpdb->insert(
			$wpdb->prefix . 'isoft_fmf_download_log',
			array(
				'download_id'   => $id,
				'file_id'       => 0,
				'ip_address'    => '203.0.113.7',
				'user_agent'    => 'Test',
				'downloaded_at' => current_time( 'mysql' ),
				'log_date'      => current_time( 'Y-m-d' ),
			)
		);
		update_option( ISOFT_FMF_Log_Access::OPTION, 1 );
		delete_option( 'isoft_fmf_enable_detailed_logging' );

		wp_set_current_user( $this->editor );
		$rows = ISOFT_FMF_Log_Access::page( $id, '', 10, 0 )['rows'];
		$this->assertCount( 1, $rows );
		$this->assertNull( $rows[0]->user_ip );
		$this->assertSame( 0, ISOFT_FMF_Log_Access::page( $id, '203.0.113', 10, 0 )['total'] );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '203.0.113.7', ISOFT_FMF_Log_Access::page( $id, '', 10, 0 )['rows'][0]->user_ip );
	}

	// Polish: multi-file moves --------------------------------------------

	public function test_name_clash_on_a_later_file_moves_nothing(): void {
		global $wpdb;
		ISOFT_FMF_Category_Folders::ensure( $this->mine );
		ISOFT_FMF_Category_Folders::ensure( $this->theirs );
		$from = isoft_fmf_category_fs_path( $this->mine );
		$to   = isoft_fmf_category_fs_path( $this->theirs );

		$id  = $this->download_in( $this->mine );
		$ids = array();
		foreach ( array( 'a.txt', 'b.txt' ) as $name ) {
			file_put_contents( "{$from}/{$name}", $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.
			$wpdb->insert(
				$wpdb->prefix . 'isoft_fmf_files',
				array(
					'download_id' => $id,
					'file_type'   => 'local',
					'file_name'   => $name,
					'file_path'   => isoft_fmf_category_folder_path( $this->mine ) . '/' . $name,
				)
			);
			$ids[ $name ] = (int) $wpdb->insert_id;
		}
		file_put_contents( "{$to}/b.txt", 'already there' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixture.

		$result = ISOFT_FMF_Category_Folders::move_download_files( $id, $this->theirs );

		$this->assertWPError( $result );
		$this->assertFileExists( "{$from}/a.txt" );
		$this->assertFileDoesNotExist( "{$to}/a.txt" );
		$this->assertSame(
			isoft_fmf_category_folder_path( $this->mine ) . '/a.txt',
			$wpdb->get_var( $wpdb->prepare( "SELECT file_path FROM {$wpdb->prefix}isoft_fmf_files WHERE id = %d", $ids['a.txt'] ) )
		);
	}

	// Category icons and term meta -----------------------------------------

	public function test_category_meta_is_read_only_over_rest(): void {
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/isoft_fmf_category/' . $this->theirs );
		$request->set_body_params( array( 'meta' => array( '_isoft_fmf_cat_access_role' => 'public' ) ) );
		$response = rest_do_request( $request );
		$wp_rest_server = null;

		// Refused (403) or ignored, depending on how the field is exposed: never written.
		$this->assertSame( '', (string) get_term_meta( $this->theirs, '_isoft_fmf_cat_access_role', true ), (string) wp_json_encode( $response->get_data() ) );
	}

	public function test_shortcode_icon_needs_unfiltered_html(): void {
		$deny = static fn( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST['_wpnonce'] = wp_create_nonce( 'update-tag_' . $this->mine );
		$taxonomy          = new ISOFT_FMF_Taxonomy();

		add_filter( 'map_meta_cap', $deny, 10, 2 );
		$_POST['isoft_fmf_cat_icon'] = '[gallery]';
		$taxonomy->save_term_fields( $this->mine );
		$this->assertSame( '', (string) get_term_meta( $this->mine, '_isoft_fmf_cat_icon', true ) );

		// A plain icon is still saved without that right.
		$_POST['isoft_fmf_cat_icon'] = 'dashicons-media-document';
		$taxonomy->save_term_fields( $this->mine );
		$this->assertSame( 'dashicons-media-document', get_term_meta( $this->mine, '_isoft_fmf_cat_icon', true ) );
		remove_filter( 'map_meta_cap', $deny, 10 );

		$_POST['isoft_fmf_cat_icon'] = '[gallery]';
		$taxonomy->save_term_fields( $this->mine );
		$this->assertSame( '[gallery]', get_term_meta( $this->mine, '_isoft_fmf_cat_icon', true ) );
		unset( $_POST['_wpnonce'], $_POST['isoft_fmf_cat_icon'] );
	}

	public function test_the_add_category_form_saves_foundation_fields(): void {
		// The Add form (edit-tags.php, wp_ajax_add_tag) sends its nonce as
		// _wpnonce_add-tag, not _wpnonce: before 0.20.0 every field was lost.
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST['_wpnonce_add-tag']          = wp_create_nonce( 'add-tag' );
		$_POST['isoft_fmf_cat_icon']        = 'dashicons-portfolio';
		$_POST['isoft_fmf_cat_access_role'] = 'subscriber';
		$_POST['isoft_fmf_cat_sort_order']  = '4';

		$term = (int) wp_insert_term( 'Added ' . wp_generate_password( 5, false ), 'isoft_fmf_category' )['term_id'];

		$this->assertSame( 'dashicons-portfolio', get_term_meta( $term, '_isoft_fmf_cat_icon', true ) );
		$this->assertSame( 'subscriber', get_term_meta( $term, '_isoft_fmf_cat_access_role', true ) );
		$this->assertSame( '4', (string) get_term_meta( $term, '_isoft_fmf_cat_sort_order', true ) );

		unset( $_POST['_wpnonce_add-tag'], $_POST['isoft_fmf_cat_icon'], $_POST['isoft_fmf_cat_access_role'], $_POST['isoft_fmf_cat_sort_order'] );
	}

	public function test_no_valid_nonce_saves_nothing(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST['_wpnonce_add-tag']          = 'forged';
		$_POST['isoft_fmf_cat_access_role'] = 'subscriber';

		$term = (int) wp_insert_term( 'Forged ' . wp_generate_password( 5, false ), 'isoft_fmf_category' )['term_id'];

		$this->assertSame( '', (string) get_term_meta( $term, '_isoft_fmf_cat_access_role', true ) );
		unset( $_POST['_wpnonce_add-tag'], $_POST['isoft_fmf_cat_access_role'] );
	}
}
