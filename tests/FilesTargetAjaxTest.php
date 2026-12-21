<?php
/**
 * isoft_fmf_files_target (1.0.1): after a block-editor save the Files box
 * asks where uploads go and unlocks itself, with no manual reload.
 */

class FilesTargetAjaxTest extends WP_Ajax_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		if ( ! has_action( 'wp_ajax_isoft_fmf_files_target' ) ) {
			( new ISOFT_FMF_Admin_Meta_Boxes() )->register_hooks();
		}
	}

	private function ask( int $download_id ): array {
		$_POST['nonce']       = wp_create_nonce( 'isoft_fmf_admin' );
		$_POST['download_id'] = (string) $download_id;
		try {
			$this->_handleAjax( 'isoft_fmf_files_target' );
		} catch ( WPAjaxDieContinueException | WPAjaxDieStopException $e ) {
			unset( $e );
		}
		return (array) json_decode( $this->_last_response, true );
	}

	public function test_a_saved_download_with_a_category_is_open(): void {
		$this->_setRole( 'administrator' );
		$name = 'Target ' . wp_generate_password( 6, false );
		$cat  = (int) wp_insert_term( $name, 'isoft_fmf_category' )['term_id'];
		$id   = (int) isoft_fmf_create_draft_download( array( 'title' => 'Saved' ) );
		wp_set_object_terms( $id, array( $cat ), 'isoft_fmf_category' );

		$response = $this->ask( $id );

		$this->assertTrue( $response['success'] );
		$this->assertTrue( $response['data']['ready'] );
		$this->assertSame( $name, $response['data']['name'] );
		$this->assertSame( isoft_fmf_category_folder_path( $cat ), $response['data']['path'] );
	}

	public function test_a_download_without_a_category_stays_locked(): void {
		$this->_setRole( 'administrator' );
		$id = (int) isoft_fmf_create_draft_download( array( 'title' => 'No category' ) );

		$response = $this->ask( $id );

		$this->assertTrue( $response['success'] );
		$this->assertFalse( $response['data']['ready'] );
		$this->assertSame( '', $response['data']['name'] );
	}

	public function test_someone_who_cannot_edit_the_download_is_refused(): void {
		$id = (int) isoft_fmf_create_draft_download( array( 'title' => 'Not yours' ) );
		$this->_setRole( 'subscriber' );

		$response = $this->ask( $id );

		$this->assertFalse( $response['success'] );
	}
}
