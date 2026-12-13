<?php
/**
 * Hooks for add-ons on pages Foundation renders (1.1.0): a section on the
 * single download page, and add-on attributes on the list block.
 */
class AddonHooksTest extends WP_UnitTestCase {

	private int $download_id;
	private int $category_id;

	public function set_up(): void {
		parent::set_up();
		update_option( 'isoft_fmf_default_access_role', 'public' );
		$this->category_id = (int) wp_insert_term( 'Hooks ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		$this->download_id = self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
				'post_title'  => 'Statute',
			)
		);
		wp_set_object_terms( $this->download_id, array( $this->category_id ), 'isoft_fmf_category' );
		( new ISOFT_FMF_Access_Control() )->recompute_effective_role( $this->download_id );
	}

	public function test_an_add_on_prints_a_section_on_the_single_download_page(): void {
		$seen    = 0;
		$section = static function ( WP_Post $post ) use ( &$seen ): void {
			$seen = $post->ID;
			echo '<section class="addon-record">In force</section>';
		};
		add_action( 'isoft_fmf_single_download_extras', $section );

		$this->go_to( get_permalink( $this->download_id ) );
		the_post();
		$html = apply_filters( 'the_content', get_post()->post_content );

		remove_action( 'isoft_fmf_single_download_extras', $section );

		$this->assertSame( $this->download_id, $seen );
		$this->assertStringContainsString( '<section class="addon-record">In force</section>', $html );
	}

	public function test_an_add_on_attribute_on_the_list_block_reaches_the_listing_query(): void {
		$received = null;
		$seen     = null;
		$to_atts  = static function ( array $atts, array $attributes ) use ( &$seen ): array {
			$seen = $attributes;
			return $atts + array(
				'status' => 'all',
				'layout' => 'evil',
				'bad'    => 'x]y[z',
			);
		};
		$accept   = static fn( array $out, array $pairs, array $atts ): array => $out + array(
			'status' => $atts['status'] ?? '',
			'bad'    => $atts['bad'] ?? '',
		);
		$capture  = static function ( array $args, array $atts ) use ( &$received ): array {
			$received = $atts;
			return $args;
		};
		add_filter( 'isoft_fmf_list_block_atts', $to_atts, 10, 2 );
		add_filter( 'shortcode_atts_isoft_fmf_list', $accept, 10, 3 );
		add_filter( 'isoft_fmf_listing_query_args', $capture, 10, 2 );

		render_block(
			array(
				'blockName'    => 'isoft-fm-foundation/download-list',
				'attrs'        => array(
					'category' => $this->category_id,
				),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);

		remove_filter( 'isoft_fmf_list_block_atts', $to_atts, 10 );
		remove_filter( 'shortcode_atts_isoft_fmf_list', $accept, 10 );
		remove_filter( 'isoft_fmf_listing_query_args', $capture, 10 );

		$this->assertSame( $this->category_id, (int) $seen['category'] );
		$this->assertIsArray( $received );
		$this->assertSame( 'all', $received['status'] );
		$this->assertSame( 'xyz', $received['bad'] );
		$this->assertNotSame( 'evil', $received['layout'], "Foundation's own attributes keep Foundation's values" );
	}
}
