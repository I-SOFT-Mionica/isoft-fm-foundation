<?php
/**
 * Every rendering of an outside link goes through the download handler, so
 * the click is checked and counted (0.20.3; reported by a site that lost
 * the counts of its button links).
 */
class OutsideLinkCountedTest extends WP_UnitTestCase {

	private int $download_id;
	private int $file_id;
	private int $category_id;

	public function set_up(): void {
		parent::set_up();
		update_option( 'isoft_fmf_default_access_role', 'public' );
		$this->category_id = (int) wp_insert_term( 'Outside ' . wp_generate_password( 6, false ), 'isoft_fmf_category' )['term_id'];
		$this->download_id = self::factory()->post->create(
			array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
				'post_title'  => 'Register form',
			)
		);
		wp_set_object_terms( $this->download_id, array( $this->category_id ), 'isoft_fmf_category' );
		$this->file_id = (int) isoft_fmf_add_external_link( $this->download_id, 'https://example.org/form.pdf' );
		( new ISOFT_FMF_Access_Control() )->recompute_effective_role( $this->download_id );
	}

	/** @return array<string, array{0: string}> */
	public static function renderings(): array {
		return array(
			'button'                => array( '[isoft_fmf_button file_id="%file%"]' ),
			'download, button-only' => array( '[isoft_fmf_download id="%download%" style="button-only"]' ),
			'download, compact'     => array( '[isoft_fmf_download id="%download%" style="compact"]' ),
			'list, table'           => array( '[isoft_fmf_list category="%category%" layout="table"]' ),
		);
	}

	/** @dataProvider renderings */
	public function test_the_link_is_the_counted_address( string $shortcode ): void {
		$html = do_shortcode(
			strtr(
				$shortcode,
				array(
					'%file%'     => (string) $this->file_id,
					'%download%' => (string) $this->download_id,
					'%category%' => (string) $this->category_id,
				)
			)
		);

		$this->assertStringContainsString( 'isoft_fmf_download=' . $this->file_id, $html );
		$this->assertStringNotContainsString( 'href="https://example.org/form.pdf"', $html );
	}

	public function test_an_outside_link_still_opens_as_configured(): void {
		update_option( 'isoft_fmf_external_link_target', '_blank' );
		$html = do_shortcode( '[isoft_fmf_button file_id="' . $this->file_id . '"]' );

		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringNotContainsString( ' download ', $html );
	}
}
