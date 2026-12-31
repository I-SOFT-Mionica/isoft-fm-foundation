<?php
/**
 * FD-11: an editor limited to some categories is stopped on the edit
 * screen of a download outside them, with a reason, not only on save.
 */

class EditScreenGuardTest extends WP_UnitTestCase {

	private int $mine;
	private int $other_download;
	private int $own_download;
	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->mine   = (int) wp_insert_term( 'Odluke ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		$other        = (int) wp_insert_term( 'Opste ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $this->editor, '_isoft_fmf_allowed_categories', array( $this->mine ) );

		$this->own_download   = self::factory()->post->create( array( 'post_type' => 'isoft_fmf_file' ) );
		$this->other_download = self::factory()->post->create( array( 'post_type' => 'isoft_fmf_file' ) );
		wp_set_object_terms( $this->own_download, array( $this->mine ), 'isoft_fmf_category' );
		wp_set_object_terms( $this->other_download, array( $other ), 'isoft_fmf_category' );
	}

	public function tear_down(): void {
		$_GET = array();
		parent::tear_down();
	}

	private function open( int $post_id ): void {
		$_GET = array(
			'post'   => (string) $post_id,
			'action' => 'edit',
		);
		do_action( 'load-post.php' );
	}

	public function test_the_capability_itself_refuses_another_category(): void {
		wp_set_current_user( $this->editor );

		$this->assertFalse( current_user_can( 'edit_post', $this->other_download ) );
		$this->assertTrue( current_user_can( 'edit_post', $this->own_download ) );
	}

	public function test_an_editor_is_stopped_on_a_download_outside_their_categories(): void {
		wp_set_current_user( $this->editor );

		$this->expectException( 'WPDieException' );
		$this->expectExceptionMessage( 'not assigned to you' );
		$this->open( $this->other_download );
	}

	public function test_an_editor_opens_a_download_in_their_category(): void {
		wp_set_current_user( $this->editor );

		$this->open( $this->own_download );
		$this->assertTrue( true );
	}

	public function test_an_administrator_opens_any_download(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->open( $this->other_download );
		$this->assertTrue( true );
	}

	public function test_other_post_types_are_not_touched(): void {
		wp_set_current_user( $this->editor );

		$this->open( self::factory()->post->create() );
		$this->assertTrue( true );
	}
}
