<?php
/**
 * The notice on Downloads > Categories for an editor limited to some
 * categories (1.0.1): it names their categories, or says none are assigned.
 */

class CategoryScopeNoticeTest extends WP_UnitTestCase {

	private function notice_for( int $user_id ): string {
		wp_set_current_user( $user_id );
		ob_start();
		do_action( 'isoft_fmf_category_pre_add_form', 'isoft_fmf_category' );
		return (string) ob_get_clean();
	}

	public function test_an_editor_without_categories_is_told_so(): void {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertStringContainsString( 'No categories are assigned to you', $this->notice_for( $editor ) );
	}

	public function test_an_editor_sees_the_names_of_their_categories(): void {
		$own    = (int) wp_insert_term( 'Urbanizam ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		$other  = (int) wp_insert_term( 'Finansije ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $editor, '_isoft_fmf_allowed_categories', array( $own ) );

		$html = $this->notice_for( $editor );

		$this->assertStringContainsString( esc_html( get_term( $own )->name ), $html );
		$this->assertStringNotContainsString( esc_html( get_term( $other )->name ), $html );
	}

	public function test_an_administrator_sees_no_notice(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->assertSame( '', $this->notice_for( $admin ) );
	}
}
