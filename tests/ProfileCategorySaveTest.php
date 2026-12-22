<?php
/**
 * FD-10: "Update User" on a profile must not wipe the user's allowed
 * categories. Only a form that carries the category field may change them.
 */

class ProfileCategorySaveTest extends WP_UnitTestCase {

	private int $editor;
	private int $cat;

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->cat    = (int) wp_insert_term( 'Odluke ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		update_user_meta( $this->editor, '_isoft_fmf_allowed_categories', array( $this->cat ) );
	}

	public function tear_down(): void {
		$_POST = array();
		parent::tear_down();
	}

	private function submit_profile( array $fields ): void {
		$_POST = array_merge( array( '_wpnonce' => wp_create_nonce( 'update-user_' . $this->editor ) ), $fields );
		do_action( 'edit_user_profile_update', $this->editor );
	}

	private function stored(): array {
		return array_map( 'intval', (array) get_user_meta( $this->editor, '_isoft_fmf_allowed_categories', true ) );
	}

	public function test_update_user_without_the_field_keeps_the_categories(): void {
		$this->submit_profile( array( 'email' => 'changed@example.org' ) );

		$this->assertSame( array( $this->cat ), $this->stored() );
	}

	public function test_the_form_field_still_saves_a_new_selection(): void {
		$other = (int) wp_insert_term( 'Opste ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];

		$this->submit_profile(
			array(
				'isoft_fmf_allowed_categories_sent' => '1',
				'isoft_fmf_allowed_categories'      => array( (string) $other ),
			)
		);

		$this->assertSame( array( $other ), $this->stored() );
	}

	public function test_the_form_field_with_nothing_ticked_clears_the_categories(): void {
		$this->submit_profile( array( 'isoft_fmf_allowed_categories_sent' => '1' ) );

		$this->assertSame( array(), $this->stored() );
	}

	public function test_the_fallback_tree_carries_the_marker(): void {
		ob_start();
		do_action( 'edit_user_profile', get_userdata( $this->editor ) );
		$html = (string) ob_get_clean();

		if ( false !== strpos( $html, 'isoft-fmf-profile-acl-root' ) ) {
			$this->markTestSkipped( 'The script picker is enqueued; the fallback tree is not rendered.' );
		}
		$this->assertStringContainsString( 'name="isoft_fmf_allowed_categories_sent"', $html );
	}
}
