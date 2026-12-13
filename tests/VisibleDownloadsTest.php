<?php
/**
 * isoft_fmf_visible_downloads() (1.0.0): which stored download IDs the
 * current visitor would see in the listings.
 */
class VisibleDownloadsTest extends WP_UnitTestCase {

	private int $category_id;

	public function set_up(): void {
		parent::set_up();
		update_option( 'isoft_fmf_default_access_role', 'public' );
		$this->category_id = (int) wp_insert_term( 'Видљиво ' . wp_generate_password( 4, false ), 'isoft_fmf_category' )['term_id'];
		ISOFT_FMF_Category_Pending::flush();
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		ISOFT_FMF_Category_Pending::flush();
		parent::tear_down();
	}

	/** @param array<string, mixed> $post */
	private function download( string $role = 'public', array $post = array(), ?int $category = null ): int {
		$id = self::factory()->post->create(
			$post + array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
			)
		);
		wp_set_object_terms( $id, array( $category ?? $this->category_id ), 'isoft_fmf_category' );
		update_post_meta( $id, '_isoft_fmf_access_role', $role );
		( new ISOFT_FMF_Access_Control() )->recompute_effective_role( $id );
		return $id;
	}

	public function test_keeps_the_given_order_and_drops_what_a_visitor_may_not_see(): void {
		$public    = $this->download();
		$second    = $this->download();
		$members   = $this->download( 'subscriber' );
		$draft     = $this->download( 'public', array( 'post_status' => 'draft' ) );
		$protected = $this->download( 'public', array( 'post_password' => 'x' ) );
		$page      = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$asked = array( $second, $members, $draft, $page, $public, $protected, $second, 0, 999999 );
		$this->assertSame( array( $second, $public, $protected ), isoft_fmf_visible_downloads( $asked ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( array( $second, $members, $public, $protected ), isoft_fmf_visible_downloads( $asked ) );
	}

	public function test_a_role_from_the_category_counts(): void {
		$locked = (int) wp_insert_term( 'Закључано ' . wp_generate_password( 4, false ), 'isoft_fmf_category' )['term_id'];
		update_term_meta( $locked, '_isoft_fmf_cat_access_role', 'editor' );
		$id = $this->download( 'inherit', array(), $locked );

		$this->assertSame( array(), isoft_fmf_visible_downloads( array( $id ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array( $id ), isoft_fmf_visible_downloads( array( $id ) ) );
	}

	public function test_a_pending_category_hides_its_downloads(): void {
		$pending = (int) wp_insert_term( 'На чекању ' . wp_generate_password( 4, false ), 'isoft_fmf_category' )['term_id'];
		$id      = $this->download( 'public', array(), $pending );
		update_term_meta( $pending, ISOFT_FMF_Category_Pending::META, 1 );
		ISOFT_FMF_Category_Pending::flush();

		$this->assertSame( array(), isoft_fmf_visible_downloads( array( $id ) ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( $id ), isoft_fmf_visible_downloads( array( $id ) ) );
	}

	public function test_the_same_answer_on_an_admin_request(): void {
		$members = $this->download( 'subscriber' );
		set_current_screen( 'dashboard' );
		$this->assertSame( array(), isoft_fmf_visible_downloads( array( $members ) ) );
		set_current_screen( 'front' );
	}

	public function test_empty_input_and_the_feature(): void {
		$this->assertSame( array(), isoft_fmf_visible_downloads( array() ) );
		$this->assertTrue( isoft_fmf_has_feature( 'visible_downloads' ) );
		$this->assertTrue( isoft_fmf_has_feature( 'search_index_text' ) );
	}
}
