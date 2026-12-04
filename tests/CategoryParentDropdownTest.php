<?php
/**
 * 0.19.5: the Parent dropdown on the category screens offers a limited
 * editor only parents they can save.
 */

class CategoryParentDropdownTest extends WP_UnitTestCase {

	private int $mine;
	private int $mine_sub;
	private int $theirs;
	private int $editor;

	public function set_up(): void {
		parent::set_up();
		$this->mine     = (int) wp_insert_term( 'Mine ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category' )['term_id'];
		$this->mine_sub = (int) wp_insert_term( 'Mine sub ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category', array( 'parent' => $this->mine ) )['term_id'];
		$this->theirs   = (int) wp_insert_term( 'Theirs ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category' )['term_id'];
		$this->editor   = (int) self::factory()->user->create( array( 'role' => 'editor' ) );
		update_user_meta( $this->editor, '_isoft_fmf_allowed_categories', array( $this->mine ) );
		ISOFT_FMF_Category_Acl::flush_user( $this->editor );
	}

	private function dropdown( array $args, string $context ): array {
		return apply_filters( 'taxonomy_parent_dropdown_args', $args, 'isoft_fmf_category', $context );
	}

	private function base_args( int $selected = 0 ): array {
		return array(
			'taxonomy'         => 'isoft_fmf_category',
			'hide_empty'       => 0,
			'name'             => 'parent',
			'selected'         => $selected,
			'show_option_none' => 'None',
		);
	}

	public function test_new_category_offers_only_own_parents_without_none(): void {
		wp_set_current_user( $this->editor );
		$args = $this->dropdown( $this->base_args(), 'new' );

		$include = array_map( 'intval', $args['include'] );
		sort( $include );
		$expected = array( $this->mine, $this->mine_sub );
		sort( $expected );
		$this->assertSame( $expected, $include );
		$this->assertArrayNotHasKey( 'show_option_none', $args );

		$html = wp_dropdown_categories( array_merge( $args, array( 'echo' => 0 ) ) );
		$this->assertStringContainsString( 'value="' . $this->mine . '"', $html );
		$this->assertStringNotContainsString( 'value="' . $this->theirs . '"', $html );
	}

	public function test_edit_keeps_current_parent_and_none_for_top_level(): void {
		wp_set_current_user( $this->editor );

		// Editing their top-level category: "None" is its current parent.
		$args = $this->dropdown( $this->base_args( 0 ), 'edit' );
		$this->assertSame( 'None', $args['show_option_none'] );
		$this->assertNotContains( $this->theirs, array_map( 'intval', $args['include'] ) );

		// A current parent outside their tree stays selectable, "None" goes.
		$args = $this->dropdown( $this->base_args( $this->theirs ), 'edit' );
		$this->assertContains( $this->theirs, array_map( 'intval', $args['include'] ) );
		$this->assertArrayNotHasKey( 'show_option_none', $args );
	}

	public function test_edit_leaves_out_the_category_and_its_subcategories(): void {
		wp_set_current_user( $this->editor );
		$grandchild = (int) wp_insert_term( 'Grandchild ' . wp_generate_password( 4, false, false ), 'isoft_fmf_category', array( 'parent' => $this->mine_sub ) )['term_id'];

		// Editing Mine: none of its own tree may be offered as its parent.
		$args                 = $this->base_args( 0 );
		$args['exclude_tree'] = $this->mine;
		$args                 = $this->dropdown( $args, 'edit' );
		$this->assertSame( array( 0 ), $args['include'] );

		// Editing Mine sub: Mine stays, Mine sub and its child go.
		$args                 = $this->base_args( $this->mine );
		$args['exclude_tree'] = $this->mine_sub;
		$args                 = $this->dropdown( $args, 'edit' );
		$this->assertSame( array( $this->mine ), array_map( 'intval', $args['include'] ) );
		$this->assertNotContains( $grandchild, array_map( 'intval', $args['include'] ) );
	}

	public function test_editor_without_categories_gets_an_empty_list(): void {
		delete_user_meta( $this->editor, '_isoft_fmf_allowed_categories' );
		ISOFT_FMF_Category_Acl::flush_user( $this->editor );
		wp_set_current_user( $this->editor );

		$args = $this->dropdown( $this->base_args(), 'new' );
		$this->assertSame( array( 0 ), $args['include'] );
	}

	public function test_administrator_and_no_user_see_every_category(): void {
		$base = $this->base_args();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( $base, $this->dropdown( $base, 'new' ) );

		wp_set_current_user( 0 );
		$this->assertSame( $base, $this->dropdown( $base, 'new' ) );
	}

	public function test_other_taxonomies_are_untouched(): void {
		wp_set_current_user( $this->editor );
		$base = array(
			'taxonomy'         => 'category',
			'show_option_none' => 'None',
		);
		$this->assertSame( $base, apply_filters( 'taxonomy_parent_dropdown_args', $base, 'category', 'new' ) );
	}
}
