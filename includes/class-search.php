<?php
/**
 * Download search that matches Cyrillic, Latin and Latin without
 * diacritics alike (1.0.0).
 *
 * Every download keeps one row in {prefix}isoft_fmf_search with its title,
 * description, file names, category names and tag names, each normalised
 * to plain lower-case Latin (see normalize()). A query is normalised the
 * same way, and every query word must match the start of a word somewhere
 * in that text (AND, prefix). So `resenje`, `rešenje` and `решење` find the
 * same downloads.
 *
 * Matching runs inside an ordinary WP_Query (query var isoft_fmf_match),
 * so every listing filter applies unchanged: access roles, the category
 * ACL, pending categories, and whatever a language plugin adds.
 *
 * The index is kept current from isoft_fmf_content_changed() (downloads,
 * file rows, term assignments), from category and tag renames and
 * deletions, and rebuilt in budgeted chunks when it is new or its format
 * changes: on admin requests, after the daily cron, from Settings >
 * Maintenance and from WP-CLI. It never depends on WP-Cron alone.
 *
 * Public entry point: isoft_fmf_search() in functions.php.
 */

defined( 'ABSPATH' ) || exit;

final class ISOFT_FMF_Search {

	/** Bump when normalize() or the indexed fields change: forces a rebuild. */
	public const INDEX_VERSION = 1;

	public const VERSION_OPTION = 'isoft_fmf_search_index_version';

	/** Last download ID a running rebuild has indexed; absent when no rebuild runs. */
	public const CURSOR_OPTION = 'isoft_fmf_search_rebuild_cursor';

	/** Download IDs waiting to be reindexed (overflow from one request). */
	public const QUEUE_OPTION = 'isoft_fmf_search_queue';

	/** WP_Query var carrying the normalised query words. */
	public const QUERY_VAR = 'isoft_fmf_match';

	public const MAX_PER_PAGE = 50;

	/** Query words used at most; the rest are ignored. */
	private const MAX_WORDS = 8;

	/** Downloads reindexed at the end of one request before the rest is queued. */
	private const REQUEST_LIMIT = 200;

	/** Downloads per rebuild chunk. */
	private const CHUNK = 100;

	/** Seconds an ordinary admin request may spend on the rebuild. */
	private const ADMIN_SECONDS = 3.0;

	private const TAXONOMIES = array( 'isoft_fmf_category', 'isoft_fmf_tag' );

	/** @var array<int, true> Downloads changed in this request. */
	private static array $dirty = array();

	private static bool $flush_hooked = false;

	/** @var array<int, string> Term names before an edit, by term ID. */
	private static array $names_before = array();

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'isoft_fmf_search';
	}

	public function register_hooks(): void {
		add_filter( 'posts_clauses', array( $this, 'match_clauses' ), 10, 2 );
		add_action( 'edit_terms', array( $this, 'remember_term_name' ), 10, 2 );
		add_action( 'edited_term', array( $this, 'term_edited' ), 10, 3 );
		add_action( 'pre_delete_term', array( $this, 'term_deleting' ), 10, 2 );
		add_action( 'init', array( self::class, 'maybe_start_rebuild' ), 30 );
		add_action( 'admin_init', array( self::class, 'continue_in_admin' ) );
		add_action( 'isoft_fmf_daily_cron_complete', array( self::class, 'continue_after_cron' ) );
		add_action( 'admin_post_isoft_fmf_search_rebuild', array( self::class, 'handle_rebuild_now' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			WP_CLI::add_command( 'isoft-fmf search-index', array( self::class, 'cli' ) );
		}
	}

	// -------------------------------------------------------------------------
	// Normalising
	// -------------------------------------------------------------------------

	/**
	 * Plain lower-case Latin without diacritics, words separated by single
	 * spaces. Cyrillic is transliterated (љ → lj, њ → nj, џ → dž), then
	 * č ć → c, š → s, ž → z, đ → dj (so dž → dz); anything that is not a
	 * letter or a digit becomes a space.
	 */
	public static function normalize( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = mb_strtolower( $text, 'UTF-8' );
		$text = isoft_fmf_cyrillic_to_latin( $text );
		$text = strtr(
			$text,
			array(
				'dž' => 'dz',
				'đ'  => 'dj',
				'č'  => 'c',
				'ć'  => 'c',
				'š'  => 's',
				'ž'  => 'z',
			)
		);
		$text = remove_accents( $text );
		$text = (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text );
		return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * The query's words, normalised, at least 2 characters each, without
	 * duplicates, at most MAX_WORDS.
	 *
	 * @return string[]
	 */
	public static function words( string $query ): array {
		$normal = self::normalize( $query );
		if ( '' === $normal ) {
			return array();
		}
		$words = array_values(
			array_unique(
				array_filter(
					explode( ' ', $normal ),
					static fn( string $w ): bool => mb_strlen( $w, 'UTF-8' ) >= 2
				)
			)
		);
		return array_slice( $words, 0, self::MAX_WORDS );
	}

	// -------------------------------------------------------------------------
	// Matching inside WP_Query
	// -------------------------------------------------------------------------

	/**
	 * Restrict a query that carries isoft_fmf_match to downloads whose
	 * indexed text has every word at the start of a word.
	 */
	public function match_clauses( array $clauses, WP_Query $query ): array {
		$words = $query->get( self::QUERY_VAR );
		if ( ! is_array( $words ) || ! $words ) {
			return $clauses;
		}

		global $wpdb;
		$clauses['join'] .= $wpdb->prepare(
			' INNER JOIN %i AS isoft_fmf_si ON (%i.ID = isoft_fmf_si.download_id)',
			self::table(),
			$wpdb->posts
		);
		foreach ( $words as $word ) {
			$clauses['where'] .= $wpdb->prepare(
				' AND isoft_fmf_si.all_text LIKE %s',
				'% ' . $wpdb->esc_like( (string) $word ) . '%'
			);
		}
		return $clauses;
	}

	// -------------------------------------------------------------------------
	// Searching
	// -------------------------------------------------------------------------

	/**
	 * See isoft_fmf_search() for the contract.
	 *
	 * @param array<string, mixed> $args per_page, page, category, include_subcategories.
	 * @return array{total: int, items: array<int, array<string, mixed>>}
	 */
	public static function search( string $q, array $args = array() ): array {
		$empty = array(
			'total' => 0,
			'items' => array(),
		);

		$words = self::words( $q );
		if ( ! $words ) {
			return $empty;
		}

		// Changes made earlier in this request are searchable at once.
		self::flush();

		$per_page = min( self::MAX_PER_PAGE, max( 1, (int) ( $args['per_page'] ?? 10 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$category = max( 0, (int) ( $args['category'] ?? 0 ) );

		$ids = self::matching_ids( $words, $category, (bool) ( $args['include_subcategories'] ?? true ) );
		if ( ! $ids ) {
			return $empty;
		}

		$ranked = self::rank( $ids, $words, $q );
		$total  = count( $ranked );
		$slice  = array_slice( $ranked, ( $page - 1 ) * $per_page, $per_page );

		$items = array();
		$files = new ISOFT_FMF_File_Manager();
		$files->prime_files( array_column( $slice, 'id' ) );
		$access = new ISOFT_FMF_Access_Control();
		foreach ( $slice as $hit ) {
			$post = get_post( $hit['id'] );
			// Defence in depth: the query already applied the access rules.
			if ( ! $post instanceof WP_Post || ! $access->can_access_download( $post->ID ) ) {
				--$total;
				continue;
			}
			$items[] = self::item( $post, $hit, $files );
		}

		return array(
			'total' => max( 0, $total ),
			'items' => $items,
		);
	}

	/**
	 * Every download the current visitor may see that matches all words.
	 *
	 * @param string[] $words Normalised words.
	 * @return int[]
	 */
	private static function matching_ids( array $words, int $category, bool $include_children ): array {
		$query_args = array(
			'post_type'           => 'isoft_fmf_file',
			'post_status'         => 'publish',
			'has_password'        => false,
			'fields'              => 'ids',
			'posts_per_page'      => -1,
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			// WordPress caches query results and invalidates them on post
			// changes only; this query also reads the index (a renamed
			// category changes no post), so it must never be served cached.
			'cache_results'       => false,
			'orderby'             => 'date',
			'order'               => 'DESC',
			self::QUERY_VAR       => $words,
		);

		$tax_query = array();
		if ( ISOFT_FMF_Category_Pending::enforcing() && ISOFT_FMF_Category_Pending::hidden_ids() ) {
			$tax_query[] = array(
				'taxonomy'         => 'isoft_fmf_category',
				'field'            => 'term_id',
				'terms'            => ISOFT_FMF_Category_Pending::hidden_ids(),
				'operator'         => 'NOT IN',
				'include_children' => false,
			);
		}
		if ( $category > 0 ) {
			$tax_query[] = array(
				'taxonomy'         => 'isoft_fmf_category',
				'field'            => 'term_id',
				'terms'            => $category,
				'include_children' => $include_children,
			);
		}
		if ( $tax_query ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Category filter and pending categories, as the listings do.
			$query_args['tax_query'] = $tax_query;
		}

		$ids = array_map( 'intval', ( new WP_Query( $query_args ) )->posts );

		// The listing filters run on front-end requests only. Called from an
		// admin context by someone who is not an administrator, check each
		// download so the total is still the visitor's own.
		if ( $ids && is_admin() && ! current_user_can( 'manage_options' ) ) {
			$access = new ISOFT_FMF_Access_Control();
			$ids    = array_values( array_filter( $ids, array( $access, 'can_access_download' ) ) );
		}

		return $ids;
	}

	/**
	 * Score and order the matches: title hits first, whole words over
	 * word starts, then newer first.
	 *
	 * @param int[]    $ids   Matching download IDs.
	 * @param string[] $words Normalised words.
	 * @return array<int, array{id: int, score: int, matched_in: string[], date: string}>
	 */
	private static function rank( array $ids, array $words, string $q ): array {
		global $wpdb;

		$ranked = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$in = implode( ',', array_map( 'intval', $chunk ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own index table; $in is a list of integers built above.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT s.download_id, s.title_text, s.description_text, s.files_text, s.categories_text, s.tags_text, p.post_date FROM %i AS s INNER JOIN %i AS p ON p.ID = s.download_id WHERE s.download_id IN ({$in})", self::table(), $wpdb->posts ) );
			foreach ( (array) $rows as $row ) {
				$ranked[] = self::score_row( $row, $words );
			}
		}

		if ( has_filter( 'isoft_fmf_search_score' ) ) {
			foreach ( array_chunk( array_column( $ranked, 'id' ), 200 ) as $chunk ) {
				_prime_post_caches( $chunk, false, false );
			}
			foreach ( $ranked as $i => $hit ) {
				$post = get_post( $hit['id'] );
				if ( $post instanceof WP_Post ) {
					/**
					 * Filters a search result's score before sorting and paging.
					 * An add-on can raise or lower it (for example to rank an
					 * act in force above its replaced versions). It cannot add
					 * results or bring back one the visitor may not see.
					 *
					 * @param int     $score Foundation's score; higher ranks first.
					 * @param WP_Post $post  The download.
					 * @param string  $q     The query as given.
					 */
					$ranked[ $i ]['score'] = (int) apply_filters( 'isoft_fmf_search_score', $hit['score'], $post, $q );
				}
			}
		}

		usort(
			$ranked,
			static fn( array $a, array $b ): int => array( $b['score'], $b['date'], $b['id'] ) <=> array( $a['score'], $a['date'], $a['id'] )
		);
		return $ranked;
	}

	/**
	 * @param string[] $words
	 * @return array{id: int, score: int, matched_in: string[], date: string}
	 */
	private static function score_row( object $row, array $words ): array {
		$fields  = array(
			'description' => (string) $row->description_text,
			'file_name'   => (string) $row->files_text,
			'category'    => (string) $row->categories_text,
			'tag'         => (string) $row->tags_text,
		);
		$score   = 0;
		$matched = array();
		foreach ( $words as $word ) {
			$in_title = self::hit( (string) $row->title_text, $word );
			if ( $in_title ) {
				$score           += 2 === $in_title ? 100 : 60;
				$matched['title'] = true;
			}
			$best = 0;
			foreach ( $fields as $name => $text ) {
				$found = self::hit( $text, $word );
				if ( $found ) {
					$matched[ $name ] = true;
					$best             = max( $best, $found );
				}
			}
			if ( $best ) {
				$score += 2 === $best ? 10 : 6;
			}
		}

		$order = array( 'title', 'description', 'file_name', 'category', 'tag' );
		return array(
			'id'         => (int) $row->download_id,
			'score'      => $score,
			'matched_in' => array_values( array_filter( $order, static fn( string $f ): bool => isset( $matched[ $f ] ) ) ),
			'date'       => (string) $row->post_date,
		);
	}

	/** 2: the word is whole, 1: a word starts with it, 0: neither. */
	private static function hit( string $text, string $word ): int {
		if ( str_contains( $text, ' ' . $word . ' ' ) ) {
			return 2;
		}
		return str_contains( $text, ' ' . $word ) ? 1 : 0;
	}

	/**
	 * @param array{id: int, score: int, matched_in: string[], date: string} $hit
	 * @return array<string, mixed>
	 */
	private static function item( WP_Post $post, array $hit, ISOFT_FMF_File_Manager $file_manager ): array {
		$files = array();
		foreach ( $file_manager->get_files( $post->ID ) as $file ) {
			if ( ! empty( $file->is_mirror ) ) {
				continue;
			}
			$files[] = array(
				'id'   => (int) $file->id,
				'name' => (string) ( $file->title ?: $file->file_name ?: $file->external_url ),
				'url'  => isoft_fmf_get_download_url( (int) $file->id, $post->ID ),
			);
		}

		$categories = array();
		$terms      = get_the_terms( $post, 'isoft_fmf_category' );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$link         = get_term_link( $term );
				$categories[] = array(
					'id'   => (int) $term->term_id,
					'name' => $term->name,
					'url'  => is_wp_error( $link ) ? '' : $link,
				);
			}
		}

		$date = get_post_datetime( $post );
		$item = array(
			'id'         => (int) $post->ID,
			'title'      => $post->post_title,
			'url'        => (string) get_permalink( $post ),
			'excerpt'    => self::excerpt( $post ),
			'date'       => $date ? $date->format( DATE_ATOM ) : '',
			'score'      => (int) $hit['score'],
			'matched_in' => $hit['matched_in'],
			'categories' => $categories,
			'files'      => $files,
		);

		/**
		 * Filters one search result. An add-on may add keys (under its own
		 * name); Foundation's own keys always keep Foundation's values.
		 *
		 * @param array   $item The result.
		 * @param WP_Post $post The download.
		 */
		$filtered = apply_filters( 'isoft_fmf_search_item', $item, $post );
		return is_array( $filtered ) ? $item + $filtered : $item;
	}

	/** Plain text, at most 200 characters. */
	private static function excerpt( WP_Post $post ): string {
		$text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : strip_shortcodes( $post->post_content );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( mb_strlen( $text, 'UTF-8' ) > 200 ) {
			$text = rtrim( mb_substr( $text, 0, 199, 'UTF-8' ) ) . '…';
		}
		return $text;
	}

	// -------------------------------------------------------------------------
	// Keeping the index current
	// -------------------------------------------------------------------------

	/**
	 * Called by isoft_fmf_content_changed() for every change, also while
	 * announcements are suspended.
	 */
	public static function note( string $object_type, int $object_id ): void {
		if ( 'download' === $object_type && $object_id > 0 ) {
			self::mark( array( $object_id ) );
		}
	}

	/** @param int[] $ids */
	public static function mark( array $ids ): void {
		foreach ( $ids as $id ) {
			if ( (int) $id > 0 ) {
				self::$dirty[ (int) $id ] = true;
			}
		}
		if ( self::$dirty && ! self::$flush_hooked ) {
			self::$flush_hooked = true;
			add_action( 'shutdown', array( self::class, 'flush' ) );
		}
	}

	/**
	 * Reindex what changed in this request. Past REQUEST_LIMIT the rest
	 * goes to the queue, worked off by continue_in_admin() and friends.
	 */
	public static function flush(): void {
		if ( ! self::$dirty ) {
			return;
		}
		$ids         = array_keys( self::$dirty );
		self::$dirty = array();

		$now  = array_slice( $ids, 0, self::REQUEST_LIMIT );
		$rest = array_slice( $ids, self::REQUEST_LIMIT );
		foreach ( $now as $id ) {
			self::index_download( (int) $id );
		}
		if ( $rest ) {
			self::enqueue( $rest );
		}
	}

	/** @param int[] $ids */
	private static function enqueue( array $ids ): void {
		$queue = array_map( 'intval', (array) get_option( self::QUEUE_OPTION, array() ) );
		$queue = array_values( array_unique( array_merge( $queue, array_map( 'intval', $ids ) ) ) );
		update_option( self::QUEUE_OPTION, $queue, false );
	}

	public function remember_term_name( $term_id, $taxonomy ): void {
		if ( in_array( $taxonomy, self::TAXONOMIES, true ) ) {
			$term = get_term( (int) $term_id, (string) $taxonomy );
			if ( $term instanceof WP_Term ) {
				self::$names_before[ (int) $term_id ] = $term->name;
			}
		}
	}

	/** A renamed category or tag: reindex the downloads filed under it. */
	public function term_edited( $term_id, $tt_id, $taxonomy ): void {
		if ( ! in_array( $taxonomy, self::TAXONOMIES, true ) ) {
			return;
		}
		$term   = get_term( (int) $term_id, (string) $taxonomy );
		$before = self::$names_before[ (int) $term_id ] ?? null;
		unset( self::$names_before[ (int) $term_id ] );
		if ( ! $term instanceof WP_Term || $before === $term->name ) {
			return;
		}
		self::mark( self::objects_in_term( (int) $term_id, (string) $taxonomy ) );
	}

	/** A deleted category or tag: its downloads lose the name. */
	public function term_deleting( $term_id, $taxonomy ): void {
		if ( in_array( $taxonomy, self::TAXONOMIES, true ) ) {
			self::mark( self::objects_in_term( (int) $term_id, (string) $taxonomy ) );
		}
	}

	/** @return int[] */
	private static function objects_in_term( int $term_id, string $taxonomy ): array {
		$ids = get_objects_in_term( $term_id, $taxonomy );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Write (or remove) one download's row.
	 */
	public static function index_download( int $download_id ): void {
		global $wpdb;

		$post = get_post( $download_id );
		if ( ! $post instanceof WP_Post || 'isoft_fmf_file' !== $post->post_type || in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own index table.
			$wpdb->delete( self::table(), array( 'download_id' => $download_id ), array( '%d' ) );
			return;
		}

		$files = '';
		foreach ( ( new ISOFT_FMF_File_Manager() )->get_files( $download_id ) as $file ) {
			$files .= ' ' . $file->title . ' ' . $file->file_name;
		}

		// Straight from the tables: term filters (pending categories) must not
		// change what is indexed, and the index has to be the same whoever saves.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads names of the download's own terms; written once per change.
		$terms      = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.name, tt.taxonomy FROM %i AS tr INNER JOIN %i AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id INNER JOIN %i AS t ON t.term_id = tt.term_id WHERE tr.object_id = %d AND tt.taxonomy IN (%s, %s)',
				$wpdb->term_relationships,
				$wpdb->term_taxonomy,
				$wpdb->terms,
				$download_id,
				'isoft_fmf_category',
				'isoft_fmf_tag'
			)
		);
		$categories = '';
		$tags       = '';
		foreach ( (array) $terms as $term ) {
			if ( 'isoft_fmf_category' === $term->taxonomy ) {
				$categories .= ' ' . $term->name;
			} else {
				$tags .= ' ' . $term->name;
			}
		}

		/**
		 * Extra text an add-on wants this download to be found by, such as
		 * an official number. It is normalised and matched like the
		 * description (reported as `description` in `matched_in`). Call
		 * isoft_fmf_content_changed( 'download', $id ) when it changes.
		 *
		 * @since 1.0.0
		 *
		 * @param string  $text Extra text; '' by default.
		 * @param WP_Post $post The download.
		 */
		$extra = apply_filters( 'isoft_fmf_search_index_text', '', $post );
		$extra = is_string( $extra ) ? wp_strip_all_tags( $extra ) : '';

		$row                = array(
			'title_text'       => self::padded( $post->post_title ),
			'description_text' => self::padded( $post->post_excerpt . ' ' . wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) . ' ' . $extra ),
			'files_text'       => self::padded( $files ),
			'categories_text'  => self::padded( $categories ),
			'tags_text'        => self::padded( $tags ),
		);
		$row['all_text']    = ' ' . trim( implode( ' ', array_map( 'trim', $row ) ) ) . ' ';
		$row['download_id'] = $download_id;
		$row['indexed_at']  = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own index table.
		$wpdb->replace( self::table(), $row, array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ) );
	}

	/** Normalised, with a space on each side so word starts are ' word'. */
	private static function padded( string $text ): string {
		$normal = self::normalize( $text );
		return '' === $normal ? ' ' : ' ' . $normal . ' ';
	}

	// -------------------------------------------------------------------------
	// Rebuilding
	// -------------------------------------------------------------------------

	/** A new index, or one written in an older format, is rebuilt. */
	public static function maybe_start_rebuild(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) === self::INDEX_VERSION ) {
			return;
		}
		self::start_rebuild();
		update_option( self::VERSION_OPTION, self::INDEX_VERSION, true );
	}

	public static function start_rebuild(): void {
		update_option( self::CURSOR_OPTION, 0, false );
	}

	public static function rebuilding(): bool {
		return false !== get_option( self::CURSOR_OPTION, false );
	}

	public static function continue_in_admin(): void {
		if ( wp_doing_ajax() || ( ! self::rebuilding() && ! get_option( self::QUEUE_OPTION ) ) ) {
			return;
		}
		add_action(
			'shutdown',
			static function (): void {
				self::work( new ISOFT_FMF_Task_Budget( 'search_index', self::ADMIN_SECONDS ) );
			},
			20
		);
	}

	public static function continue_after_cron(): void {
		if ( self::rebuilding() || get_option( self::QUEUE_OPTION ) ) {
			self::work( new ISOFT_FMF_Task_Budget( 'search_index' ) );
		}
	}

	/**
	 * Work off the queue, then the rebuild, until the budget runs out.
	 *
	 * @return bool True when nothing is left to do.
	 */
	public static function work( ISOFT_FMF_Task_Budget $budget ): bool {
		global $wpdb;

		$queue = array_map( 'intval', (array) get_option( self::QUEUE_OPTION, array() ) );
		while ( $queue && ! $budget->exhausted() ) {
			self::index_download( (int) array_shift( $queue ) );
		}
		if ( $queue ) {
			update_option( self::QUEUE_OPTION, $queue, false );
			return false;
		}
		delete_option( self::QUEUE_OPTION );

		while ( self::rebuilding() && ! $budget->exhausted() ) {
			$after = (int) get_option( self::CURSOR_OPTION, 0 );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Walks download IDs in order; a cursor, not cacheable.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM %i WHERE post_type = %s AND post_status NOT IN ('auto-draft', 'trash', 'inherit') AND ID > %d ORDER BY ID ASC LIMIT %d",
					$wpdb->posts,
					'isoft_fmf_file',
					$after,
					self::CHUNK
				)
			);
			if ( ! $ids ) {
				delete_option( self::CURSOR_OPTION );
				// Rows of downloads that no longer exist.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own index table cleanup.
				$wpdb->query( $wpdb->prepare( 'DELETE s FROM %i AS s LEFT JOIN %i AS p ON p.ID = s.download_id WHERE p.ID IS NULL', self::table(), $wpdb->posts ) );
				return true;
			}
			foreach ( $ids as $id ) {
				self::index_download( (int) $id );
				update_option( self::CURSOR_OPTION, (int) $id, false );
				if ( $budget->exhausted() ) {
					break;
				}
			}
		}

		return ! self::rebuilding();
	}

	/**
	 * @return array{indexed: int, downloads: int, rebuilding: bool, queued: int}
	 */
	public static function status(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin status line.
		$indexed = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin status line.
		$downloads = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status NOT IN ('auto-draft', 'trash', 'inherit')", $wpdb->posts, 'isoft_fmf_file' ) );
		return array(
			'indexed'    => $indexed,
			'downloads'  => $downloads,
			'rebuilding' => self::rebuilding(),
			'queued'     => count( (array) get_option( self::QUEUE_OPTION, array() ) ),
		);
	}

	/** Settings > Maintenance: "Rebuild the search index". */
	public static function handle_rebuild_now(): void {
		if ( ! current_user_can( 'isoft_fmf_manage_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to rebuild the search index.', 'isoft-fm-foundation' ) );
		}
		check_admin_referer( 'isoft_fmf_search_rebuild' );

		// Only "Start" resets the cursor; "Continue" picks up where it stopped.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked above.
		if ( empty( $_GET['continue'] ) ) {
			self::start_rebuild();
		}
		$done = self::work( new ISOFT_FMF_Task_Budget( 'search_index' ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'post_type'                => 'isoft_fmf_file',
					'page'                     => 'isoft-fmf-settings',
					'tab'                      => 'maintenance',
					'isoft_fmf_search_rebuilt' => $done ? 1 : 0,
				),
				admin_url( 'edit.php' )
			)
		);
		exit;
	}

	/**
	 * Rebuilds or shows the download search index.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : status or rebuild
	 * ---
	 * options:
	 *   - status
	 *   - rebuild
	 * ---
	 *
	 * @param string[] $args       Positional arguments.
	 * @param array    $assoc_args Unused.
	 */
	public static function cli( array $args, array $assoc_args = array() ): void {
		unset( $assoc_args );
		$action = $args[0] ?? 'status';
		if ( 'rebuild' === $action ) {
			self::start_rebuild();
			while ( ! self::work( new ISOFT_FMF_Task_Budget( 'search_index', 60.0 ) ) ) {
				$status = self::status();
				WP_CLI::log( sprintf( 'Indexed %d of %d downloads...', $status['indexed'], $status['downloads'] ) );
			}
		}
		$status = self::status();
		WP_CLI::success( sprintf( 'Search index: %d of %d downloads%s.', $status['indexed'], $status['downloads'], $status['rebuilding'] ? ', rebuilding' : '' ) );
	}
}
