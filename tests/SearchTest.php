<?php
/**
 * Download search in both scripts (1.0.0): isoft_fmf_search(), its index,
 * and the search form and public API that use the same matching.
 */
class SearchTest extends WP_UnitTestCase {

	private int $category_id;

	public function set_up(): void {
		parent::set_up();
		update_option( 'isoft_fmf_default_access_role', 'public' );
		// Earlier test classes leave changes behind that no request end ever
		// flushed; start from none so this class's downloads are indexed first.
		( new ReflectionProperty( ISOFT_FMF_Search::class, 'dirty' ) )->setValue( null, array() );
		$this->category_id = $this->category( 'Одлуке ' . wp_generate_password( 4, false ) );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		delete_option( 'isoft_fmf_public_api_enabled' );
		unset( $_GET['isoft_fmf_s'] );
		parent::tear_down();
	}

	private function category( string $name ): int {
		return (int) wp_insert_term( $name, 'isoft_fmf_category' )['term_id'];
	}

	/** @param array<string, mixed> $post */
	private function download( string $title, array $post = array(), ?int $category = null, string $role = 'public' ): int {
		$id = self::factory()->post->create(
			$post + array(
				'post_type'   => 'isoft_fmf_file',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		wp_set_object_terms( $id, array( $category ?? $this->category_id ), 'isoft_fmf_category' );
		update_post_meta( $id, '_isoft_fmf_access_role', $role );
		( new ISOFT_FMF_Access_Control() )->recompute_effective_role( $id );
		return $id;
	}

	/** @return int[] */
	private function ids( string $q, array $args = array() ): array {
		return array_column( isoft_fmf_search( $q, $args )['items'], 'id' );
	}

	public function test_normalising_brings_both_scripts_to_plain_latin(): void {
		$this->assertSame( 'resenje', ISOFT_FMF_Search::normalize( 'Решење' ) );
		$this->assertSame( 'resenje', ISOFT_FMF_Search::normalize( 'Rešenje' ) );
		$this->assertSame( 'budzet', ISOFT_FMF_Search::normalize( 'Буџет' ) );
		$this->assertSame( 'budzet', ISOFT_FMF_Search::normalize( 'Budžet' ) );
		$this->assertSame( 'djordje', ISOFT_FMF_Search::normalize( 'Ђорђе' ) );
		$this->assertSame( 'djordje', ISOFT_FMF_Search::normalize( 'Đorđe' ) );
		$this->assertSame( 'ljubav njiva', ISOFT_FMF_Search::normalize( 'Љубав, њива!' ) );
		$this->assertSame( 'plan 2025 2030', ISOFT_FMF_Search::normalize( 'План 2025–2030' ) );
	}

	public function test_cyrillic_latin_and_latin_without_diacritics_find_the_same_download(): void {
		$id = $this->download( 'Решење о дозволи' );

		foreach ( array( 'решење', 'rešenje', 'resenje', 'RESENJE', 'dozv' ) as $q ) {
			$this->assertSame( array( $id ), $this->ids( $q ), $q );
		}
	}

	public function test_a_latin_download_is_found_from_cyrillic(): void {
		$id = $this->download( 'Poreska prijava' );
		$this->assertSame( array( $id ), $this->ids( 'пореска' ) );
	}

	public function test_attached_file_names_are_searched(): void {
		$id = $this->download( 'Образац 7' );
		isoft_fmf_add_external_link( $id, 'https://example.org/a.pdf', array( 'title' => 'poreska-prijava.pdf' ) );

		$result = isoft_fmf_search( 'poreska prijava' );
		$this->assertSame( array( $id ), array_column( $result['items'], 'id' ) );
		$this->assertSame( array( 'file_name' ), $result['items'][0]['matched_in'] );
	}

	public function test_category_and_tag_names_are_searched_and_words_may_match_in_different_places(): void {
		$cat = $this->category( 'Седнице скупштине' );
		$id  = $this->download( 'Записник 2025', array(), $cat );
		wp_set_object_terms( $id, array( 'Буџет' ), 'isoft_fmf_tag' );

		$this->assertSame( array( $id ), $this->ids( 'sednice' ) );
		$this->assertSame( array( $id ), $this->ids( 'budzet' ) );
		$this->assertSame( array( $id ), $this->ids( 'sednice 2025' ) );
		$this->assertSame( array(), $this->ids( 'sednice 2024' ) );

		$matched = isoft_fmf_search( 'sednice budzet zapisnik' )['items'][0]['matched_in'];
		$this->assertSame( array( 'title', 'category', 'tag' ), $matched );
	}

	public function test_a_renamed_category_is_found_by_its_new_name(): void {
		$cat = $this->category( 'Стари назив' );
		$id  = $this->download( 'Документ', array(), $cat );
		$this->assertSame( array( $id ), $this->ids( 'stari' ) );

		wp_update_term( $cat, 'isoft_fmf_category', array( 'name' => 'Нови назив' ) );

		$this->assertSame( array( $id ), $this->ids( 'novi' ) );
		$this->assertSame( array(), $this->ids( 'stari' ) );
	}

	public function test_only_the_start_of_a_word_matches(): void {
		$id = $this->download( 'Буџет општине' );
		$this->assertSame( array( $id ), $this->ids( 'budz' ) );
		$this->assertSame( array(), $this->ids( 'udzet' ) );
	}

	public function test_title_hits_rank_first_then_whole_words_then_newer(): void {
		$in_text  = $this->download( 'Извештај', array( 'post_content' => 'О буџету за 2026.' ) );
		$prefix   = $this->download( 'Буџетски календар' );
		$older    = $this->download( 'Буџет', array( 'post_date' => '2020-01-01 10:00:00' ) );
		$newer    = $this->download( 'Буџет', array( 'post_date' => '2024-01-01 10:00:00' ) );

		$this->assertSame( array( $newer, $older, $prefix, $in_text ), $this->ids( 'budzet' ) );
	}

	public function test_only_what_the_visitor_may_open(): void {
		$open    = $this->download( 'Јавни конкурс' );
		$members = $this->download( 'Јавни конкурс за запослене', array(), null, 'subscriber' );
		$draft   = $this->download( 'Јавни конкурс нацрт', array( 'post_status' => 'draft' ) );

		$result = isoft_fmf_search( 'konkurs' );
		$this->assertSame( array( $open ), array_column( $result['items'], 'id' ) );
		$this->assertSame( 1, $result['total'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertEqualsCanonicalizing( array( $open, $members ), $this->ids( 'konkurs' ) );
		$this->assertNotContains( $draft, $this->ids( 'konkurs' ) );
	}

	public function test_a_deleted_download_leaves_the_index(): void {
		$id = $this->download( 'Привремени документ' );
		$this->assertSame( array( $id ), $this->ids( 'privremeni' ) );

		wp_delete_post( $id, true );
		$this->assertSame( array(), $this->ids( 'privremeni' ) );
	}

	public function test_empty_and_one_letter_queries_find_nothing(): void {
		$this->download( 'А документ' );
		$this->assertSame(
			array(
				'total' => 0,
				'items' => array(),
			),
			isoft_fmf_search( '' )
		);
		$this->assertSame( array(), $this->ids( 'a' ) );
		$this->assertSame( array(), $this->ids( ' - ' ) );
	}

	public function test_paging_and_category_filter(): void {
		$other = $this->category( 'Друго' );
		for ( $i = 1; $i <= 3; $i++ ) {
			$this->download( "План $i", array( 'post_date' => "2024-01-0$i 10:00:00" ) );
		}
		$elsewhere = $this->download( 'План 9', array(), $other );

		$page = isoft_fmf_search( 'plan', array( 'per_page' => 2, 'page' => 2 ) );
		$this->assertSame( 4, $page['total'] );
		$this->assertCount( 2, $page['items'] );

		$this->assertSame( array( $elsewhere ), $this->ids( 'plan', array( 'category' => $other ) ) );
	}

	public function test_the_result_shape(): void {
		$id   = $this->download( 'Статут општине', array( 'post_excerpt' => 'Најважнији акт.' ) );
		$file = (int) isoft_fmf_add_external_link( $id, 'https://example.org/statut.pdf', array( 'title' => 'statut.pdf' ) );

		$item = isoft_fmf_search( 'statut' )['items'][0];
		$this->assertSame( array( 'id', 'title', 'url', 'excerpt', 'date', 'score', 'matched_in', 'categories', 'files' ), array_keys( $item ) );
		$this->assertSame( 'Статут општине', $item['title'] );
		$this->assertSame( get_permalink( $id ), $item['url'] );
		$this->assertSame( 'Најважнији акт.', $item['excerpt'] );
		$this->assertSame( $this->category_id, $item['categories'][0]['id'] );
		$this->assertSame( $file, $item['files'][0]['id'] );
		$this->assertSame( isoft_fmf_get_download_url( $file, $id ), $item['files'][0]['url'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $item['date'] );
	}

	public function test_add_ons_can_add_fields_and_reorder_but_not_change_foundations_fields(): void {
		$first  = $this->download( 'Одлука о такси', array( 'post_date' => '2024-01-01 10:00:00' ) );
		$second = $this->download( 'Одлука о таксама', array( 'post_date' => '2020-01-01 10:00:00' ) );

		$item = static fn( array $item, WP_Post $post ): array => array(
			'title'     => 'changed',
			'chronicle' => array( 'status' => 'in_force' ),
		) + $item;
		$score = static fn( int $score, WP_Post $post ): int => $post->ID === $second ? $score + 1000 : $score;
		add_filter( 'isoft_fmf_search_item', $item, 10, 2 );
		add_filter( 'isoft_fmf_search_score', $score, 10, 2 );

		$items = isoft_fmf_search( 'odluka' )['items'];

		remove_filter( 'isoft_fmf_search_item', $item, 10 );
		remove_filter( 'isoft_fmf_search_score', $score, 10 );

		$this->assertSame( array( $second, $first ), array_column( $items, 'id' ) );
		$this->assertSame( 'Одлука о таксама', $items[0]['title'] );
		$this->assertSame( array( 'status' => 'in_force' ), $items[0]['chronicle'] );
	}

	public function test_the_feature_is_announced(): void {
		$this->assertTrue( isoft_fmf_has_feature( 'search' ) );
	}

	public function test_the_search_form_uses_the_same_matching(): void {
		$id = $this->download( 'Решење о упису' );
		isoft_fmf_add_external_link( $id, 'https://example.org/upis.pdf', array( 'title' => 'Решење о упису' ) );
		$_GET['isoft_fmf_s'] = 'resenje';

		$html = do_shortcode( '[isoft_fmf_search]' );
		$this->assertStringContainsString( 'Решење о упису', $html );
		$this->assertStringContainsString( '1 result', $html );
	}

	public function test_an_add_on_can_add_words_to_the_index(): void {
		$number = static fn( string $text, WP_Post $post ): string => 'Одлука о таксама' === $post->post_title ? $text . ' 02-15/2025' : $text;
		add_filter( 'isoft_fmf_search_index_text', $number, 10, 2 );
		$id    = $this->download( 'Одлука о таксама' );
		$other = $this->download( 'Одлука о грбу' );
		ISOFT_FMF_Search::flush();
		remove_filter( 'isoft_fmf_search_index_text', $number, 10 );

		$this->assertSame( array( $id ), $this->ids( '02-15' ) );
		$this->assertSame( array( $id ), $this->ids( '02-15/2025' ) );
		$this->assertSame( array( 'description' ), isoft_fmf_search( '02-15' )['items'][0]['matched_in'] );
		$this->assertNotContains( $other, $this->ids( '2025' ) );
	}

	public function test_a_hit_without_files_still_shows_its_title(): void {
		$id = $this->download( 'Записник без прилога' );
		$_GET['isoft_fmf_s'] = 'zapisnik';

		$html = do_shortcode( '[isoft_fmf_search]' );
		$this->assertStringContainsString( 'Записник без прилога', $html );
		$this->assertStringContainsString( esc_url( get_permalink( $id ) ), $html );
		$this->assertStringContainsString( 'No files available.', $html );
	}

	public function test_a_card_without_files_still_carries_add_on_meta(): void {
		$this->download( 'Записник без прилога' );
		$_GET['isoft_fmf_s'] = 'zapisnik';
		$printer = static function (): void {
			echo '<span class="addon-line">add-on line</span>';
		};
		add_action( 'isoft_fmf_card_meta_extras', $printer );

		$html = do_shortcode( '[isoft_fmf_search]' );
		remove_action( 'isoft_fmf_card_meta_extras', $printer );

		$this->assertSame( 1, substr_count( $html, 'add-on line' ) );
	}

	public function test_the_list_search_box_filters_the_list_itself(): void {
		$this->download( 'Пореска пријава' );
		$this->download( 'Уговор о закупу' );
		$shortcode = '[isoft_fmf_list category="' . $this->category_id . '" show_search="1"]';

		$all = do_shortcode( $shortcode );
		$this->assertStringContainsString( 'Пореска пријава', $all );
		$this->assertStringContainsString( 'Уговор о закупу', $all );

		$_GET['isoft_fmf_s'] = 'poreska';
		$html = do_shortcode( $shortcode );
		$this->assertStringContainsString( 'Пореска пријава', $html );
		$this->assertStringNotContainsString( 'Уговор о закупу', $html );
		$this->assertStringContainsString( '1 result', $html );
		$this->assertSame( 1, substr_count( $html, 'isoft-fmf-search-form' ), 'one form, no second result block' );
		$this->assertStringNotContainsString( 'isoft-fmf-search-results', $html );

		$_GET['isoft_fmf_s'] = 'x';
		$this->assertStringNotContainsString( 'Пореска пријава', do_shortcode( $shortcode ) );
	}

	public function test_the_public_api_matches_the_same_way(): void {
		$id = $this->download( 'Решење о упису' );
		update_option( 'isoft_fmf_public_api_enabled', 1 );

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		$request = new WP_REST_Request( 'GET', '/isoft-fm-foundation/v1/public/downloads' );
		$request->set_query_params( array( 'search' => 'resenje' ) );
		$this->assertSame( array( $id ), array_column( $wp_rest_server->dispatch( $request )->get_data(), 'id' ) );

		$request = new WP_REST_Request( 'GET', '/isoft-fm-foundation/v1/public/search' );
		$request->set_query_params( array( 'q' => 'упис' ) );
		$response = $wp_rest_server->dispatch( $request );
		$this->assertSame( array( $id ), array_column( $response->get_data(), 'id' ) );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );
	}

	public function test_a_rebuild_indexes_every_download(): void {
		global $wpdb;
		$id = $this->download( 'Стари уговор' );
		ISOFT_FMF_Search::flush();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Test: empty the index.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', ISOFT_FMF_Search::table() ) );
		$this->assertSame( array(), $this->ids( 'ugovor' ) );

		ISOFT_FMF_Search::start_rebuild();
		$this->assertTrue( ISOFT_FMF_Search::work( new ISOFT_FMF_Task_Budget( 'search_index', 30.0 ) ) );
		$this->assertFalse( ISOFT_FMF_Search::rebuilding() );
		$this->assertSame( array( $id ), $this->ids( 'ugovor' ) );
	}
}
