<?php
/**
 * TP-1 (0.20.4): on a classic theme, single downloads keep the theme's own
 * template (header and footer), even when the theme declares
 * block-templates support.
 */
class SingleTemplateTest extends WP_UnitTestCase {

	private const TEMPLATE = 'isoft-fm-foundation//single-isoft_fmf_file';

	public function tear_down(): void {
		if ( class_exists( 'WP_Block_Templates_Registry' ) && WP_Block_Templates_Registry::get_instance()->is_registered( self::TEMPLATE ) ) {
			unregister_block_template( self::TEMPLATE );
		}
		remove_theme_support( 'block-templates' );
		parent::tear_down();
	}

	public function test_a_classic_theme_with_block_template_support_gets_no_block_template(): void {
		if ( ! function_exists( 'register_block_template' ) ) {
			$this->markTestSkipped( 'register_block_template() needs WordPress 6.7.' );
		}
		$this->assertFalse( wp_is_block_theme() );
		add_theme_support( 'block-templates' );

		( new ISOFT_FMF_Blocks() )->register_block_template();

		$this->assertFalse( WP_Block_Templates_Registry::get_instance()->is_registered( self::TEMPLATE ) );
	}

	public function test_a_single_download_keeps_the_themes_template_on_a_classic_theme(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
			)
		);
		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_singular( 'isoft_fmf_file' ) );

		$this->assertSame( '/theme/single.php', apply_filters( 'template_include', '/theme/single.php' ) );
	}
}
