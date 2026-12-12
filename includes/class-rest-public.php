<?php
defined( 'ABSPATH' ) || exit;

/**
 * Public, read-only REST API for headless frontends, static site builds and
 * apps. Everything is filtered for the *requesting* user by the same rules
 * as the frontend (ISOFT_FMF_Access_Control): anonymous requests see public
 * downloads only.
 *
 *   GET /isoft-fm-foundation/v1/public/downloads
 *   GET /isoft-fm-foundation/v1/public/downloads/{id}
 *   GET /isoft-fm-foundation/v1/public/categories
 *
 * Server paths (file_path) are never exposed. Local files carry a
 * download_url pointing at the regular download handler; external links
 * carry their URL.
 */
class ISOFT_FMF_Rest_Public {

	private const NS = 'isoft-fm-foundation/v1';

	private const MAX_PER_PAGE = 100;

	/** Seconds anonymous responses may be cached by browsers, CDNs and page caches. */
	private const CACHE_TTL = 300;

	private ?ISOFT_FMF_License_Resolver $resolver     = null;
	private ?ISOFT_FMF_Access_Control $access_control = null;
	private ?ISOFT_FMF_File_Manager $file_manager     = null;

	/** @var array<int, WP_Term>|null */
	private ?array $categories = null;

	/**
	 * Whether the public API is switched on (Settings -> Advanced). Off by
	 * default so installs that update to this version gain no new surface.
	 */
	public static function is_enabled(): bool {
		/**
		 * Filters whether the public read-only REST API is available.
		 *
		 * @param bool $enabled Value of the "Enable the public read-only REST API" setting.
		 */
		return (bool) apply_filters( 'isoft_fmf_public_api_enabled', (bool) get_option( 'isoft_fmf_public_api_enabled', 0 ) );
	}

	private function access(): ISOFT_FMF_Access_Control {
		return $this->access_control ??= new ISOFT_FMF_Access_Control();
	}

	private function files(): ISOFT_FMF_File_Manager {
		return $this->file_manager ??= new ISOFT_FMF_File_Manager();
	}

	private function resolver(): ISOFT_FMF_License_Resolver {
		return $this->resolver ??= new ISOFT_FMF_License_Resolver();
	}

	private const ORDERBY = array( 'date', 'modified', 'title', 'menu_order', 'downloads' );

	public function register_routes(): void {
		if ( ! self::is_enabled() ) {
			return;
		}

		/**
		 * Filters the largest page size the public downloads endpoint accepts.
		 *
		 * @param int $max Default 100.
		 */
		$max_per_page = max( 1, (int) apply_filters( 'isoft_fmf_public_api_max_per_page', self::MAX_PER_PAGE ) );

		/*
		 * 'schema' is a route-level option: it sits next to the endpoint
		 * array, not inside it, or WordPress never sees it (same shape as
		 * the core controllers).
		 */
		register_rest_route(
			self::NS,
			'/public/downloads',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_downloads' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'category'              => array(
							'type'    => 'integer',
							'default' => 0,
							'minimum' => 0,
						),
						'include_subcategories' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'tag'                   => array(
							'type'    => 'integer',
							'default' => 0,
							'minimum' => 0,
						),
						'search'                => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'page'                  => array(
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						),
						'per_page'              => array(
							'type'    => 'integer',
							'default' => min( 20, $max_per_page ),
							'minimum' => 1,
							'maximum' => $max_per_page,
						),
						'orderby'               => array(
							'type'    => 'string',
							'default' => 'date',
							'enum'    => self::ORDERBY,
						),
						'order'                 => array(
							'type'    => 'string',
							'default' => 'desc',
							'enum'    => array( 'asc', 'desc' ),
						),
					),
				),
				'schema' => array( $this, 'download_collection_schema' ),
			)
		);

		register_rest_route(
			self::NS,
			'/public/downloads/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_download' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					),
				),
				'schema' => array( $this, 'download_schema' ),
			)
		);

		register_rest_route(
			self::NS,
			'/public/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'q'                     => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'category'              => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'include_subcategories' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'page'                  => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
					'per_page'              => array(
						'type'    => 'integer',
						'default' => 10,
						'minimum' => 1,
						'maximum' => ISOFT_FMF_Search::MAX_PER_PAGE,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/public/info',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'info' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/public/categories',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_categories' ),
					'permission_callback' => '__return_true',
				),
				'schema' => array( $this, 'category_collection_schema' ),
			)
		);
	}

	/**
	 * GET /public/search: isoft_fmf_search() over HTTP. The body is the
	 * items; X-WP-Total and X-WP-TotalPages carry the paging.
	 */
	public function search( WP_REST_Request $request ): WP_REST_Response {
		$per_page = (int) $request['per_page'];
		$result   = isoft_fmf_search(
			(string) $request['q'],
			array(
				'per_page'              => $per_page,
				'page'                  => (int) $request['page'],
				'category'              => (int) $request['category'],
				'include_subcategories' => (bool) $request['include_subcategories'],
			)
		);

		$response = new WP_REST_Response( $result['items'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) (int) ceil( $result['total'] / max( 1, $per_page ) ) );
		return $this->with_cache_headers( $response, $request );
	}

	public function list_downloads( WP_REST_Request $request ): WP_REST_Response {
		$args = array(
			'post_type'           => 'isoft_fmf_file',
			'post_status'         => 'publish',
			'has_password'        => false,
			'posts_per_page'      => (int) $request['per_page'],
			'paged'               => (int) $request['page'],
			'order'               => strtoupper( (string) $request['order'] ),
			'ignore_sticky_posts' => true,
		);

		$orderby = (string) $request['orderby'];
		if ( 'downloads' === $orderby ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by the denormalised download-count meta; same query the listing shortcode runs.
			$args['meta_key'] = '_isoft_fmf_download_count';
			$args['orderby']  = 'meta_value_num';
		} else {
			$args['orderby'] = $orderby;
		}

		$tax_query = array();

		// Downloads filed under a pending category stay out until it is approved.
		if ( ISOFT_FMF_Category_Pending::enforcing() && ISOFT_FMF_Category_Pending::hidden_ids() ) {
			$tax_query[] = array(
				'taxonomy'         => 'isoft_fmf_category',
				'field'            => 'term_id',
				'terms'            => ISOFT_FMF_Category_Pending::hidden_ids(),
				'operator'         => 'NOT IN',
				'include_children' => false,
			);
		}
		if ( (int) $request['category'] > 0 ) {
			$tax_query[] = array(
				'taxonomy'         => 'isoft_fmf_category',
				'field'            => 'term_id',
				'terms'            => (int) $request['category'],
				'include_children' => (bool) $request['include_subcategories'],
			);
		}
		if ( (int) $request['tag'] > 0 ) {
			$tax_query[] = array(
				'taxonomy' => 'isoft_fmf_tag',
				'field'    => 'term_id',
				'terms'    => (int) $request['tag'],
			);
		}
		if ( $tax_query ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Category / tag filter is the point of the endpoint; paginated.
			$args['tax_query'] = $tax_query;
		}
		if ( '' !== (string) $request['search'] ) {
			// The same matching as isoft_fmf_search(): both scripts, word starts.
			$words = ISOFT_FMF_Search::words( (string) $request['search'] );
			if ( $words ) {
				ISOFT_FMF_Search::flush();
				$args[ ISOFT_FMF_Search::QUERY_VAR ] = $words;
				// Reads the search index too, which WordPress's query cache does not track.
				$args['cache_results'] = false;
			} else {
				$args['post__in'] = array( 0 );
			}
		}

		/*
		 * Access filtering happens in SQL via ISOFT_FMF_Access_Control's
		 * pre_get_posts hook (REST is a frontend context), so totals and
		 * pagination are right. The per-item check below is defence in depth.
		 */
		/**
		 * Filters the WP_Query arguments of the public downloads listing, before the query runs.
		 * Access filtering is applied separately and cannot be bypassed from here.
		 *
		 * @param array           $args    WP_Query arguments.
		 * @param WP_REST_Request $request The request.
		 */
		$args = (array) apply_filters( 'isoft_fmf_public_api_query_args', $args, $request );

		$query = new WP_Query( $args );

		// One query for every file row on the page instead of one per download.
		$this->files()->prime_files( wp_list_pluck( $query->posts, 'ID' ) );

		$items = array();
		foreach ( $query->posts as $post ) {
			if ( $this->access()->can_access_download( (int) $post->ID ) ) {
				$items[] = $this->item( $post, $request );
			}
		}

		$response = new WP_REST_Response( $items );
		$response->header( 'X-WP-Total', (string) (int) $query->found_posts );
		$response->header( 'X-WP-TotalPages', (string) (int) $query->max_num_pages );
		return $this->with_cache_headers( $response, $request );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_download( WP_REST_Request $request ) {
		$post = get_post( (int) $request['id'] );

		if ( ! $post instanceof WP_Post
			|| 'isoft_fmf_file' !== $post->post_type
			|| 'publish' !== $post->post_status
			|| post_password_required( $post )
			|| ! $this->access()->can_access_download( (int) $post->ID )
			|| $this->in_hidden_category( (int) $post->ID )
		) {
			// Same answer for "missing" and "not allowed": nothing to probe.
			return new WP_Error( 'isoft_fmf_not_found', __( 'Download not found.', 'isoft-fm-foundation' ), array( 'status' => 404 ) );
		}

		return $this->with_cache_headers( new WP_REST_Response( $this->item( $post, $request ) ), $request, get_post_modified_time( 'U', true, $post ) );
	}

	/**
	 * Whether the download is filed under a category the requester may not see
	 * because it (or an ancestor) is pending.
	 */
	private function in_hidden_category( int $download_id ): bool {
		return ISOFT_FMF_Category_Pending::hides_download( $download_id );
	}

	/**
	 * Every generated size of an image, in the shape of WordPress' own REST
	 * media_details.sizes (keyed by size name, plus 'full'), so front ends can
	 * build srcset without a second request.
	 *
	 * @return array<string, array{width:int, height:int, mime_type:string, source_url:string}>
	 */
	private function image_sizes( int $attachment_id ): array {
		$meta  = wp_get_attachment_metadata( $attachment_id );
		$names = array_keys( is_array( $meta ) && ! empty( $meta['sizes'] ) ? (array) $meta['sizes'] : array() );
		$mime  = (string) get_post_mime_type( $attachment_id );
		$sizes = array();
		foreach ( array_merge( $names, array( 'full' ) ) as $name ) {
			$src = wp_get_attachment_image_src( $attachment_id, $name );
			if ( ! $src ) {
				continue;
			}
			$sizes[ $name ] = array(
				'width'      => (int) $src[1],
				'height'     => (int) $src[2],
				'mime_type'  => (string) ( $meta['sizes'][ $name ]['mime-type'] ?? $mime ),
				'source_url' => (string) $src[0],
			);
		}
		return $sizes;
	}

	/**
	 * What this Foundation can do, for clients that adapt to the installed
	 * version (SDKs, gateways, build tools). Exists only while the public API
	 * is on, like every other public route.
	 */
	public function info(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'name'     => 'isoft-fm-foundation',
				'version'  => ISOFT_FMF_VERSION,
				'api'      => 1,
				'features' => isoft_fmf_features(),
				'settings' => array(
					'cache_friendly_links' => (bool) get_option( 'isoft_fmf_cache_friendly_links', 0 ),
					'zip_bundles'          => (bool) get_option( 'isoft_fmf_enable_zip_bundle', 0 ),
				),
			)
		);
	}

	/**
	 * Cache policy. What a visitor may see depends on who they are, so only
	 * anonymous responses are shareable; anything tied to a login — or sent
	 * with credentials, even ones WordPress itself doesn't recognise — is
	 * private.
	 *
	 * @param WP_REST_Response $response      Response to annotate.
	 * @param WP_REST_Request  $request       The request being answered.
	 * @param int|false        $last_modified Unix time of the newest content in the response, if known.
	 */
	private function with_cache_headers( WP_REST_Response $response, WP_REST_Request $request, $last_modified = false ): WP_REST_Response {
		/**
		 * Filters how long (seconds) anonymous public-API responses may be cached. 0 disables caching.
		 *
		 * @param int $ttl Default: the "Public API cache lifetime" setting (300).
		 */
		$ttl = max( 0, (int) apply_filters( 'isoft_fmf_public_api_cache_ttl', (int) get_option( 'isoft_fmf_public_api_cache_ttl', self::CACHE_TTL ) ) );

		if ( is_user_logged_in() || self::has_credentials( $request ) || 0 === $ttl ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		} else {
			$response->header( 'Cache-Control', 'public, max-age=' . $ttl );
			if ( $last_modified ) {
				$response->header( 'Last-Modified', gmdate( 'D, d M Y H:i:s', (int) $last_modified ) . ' GMT' );
			}
		}
		$response->header( 'Vary', 'Cookie, Authorization' );
		return $response;
	}

	/**
	 * Whether the request carries credentials of any kind. A request can be
	 * anonymous to WordPress yet authenticated in front of it — HTTP basic
	 * auth on a hidden backend, a Cloudflare Access token. Shared caches may
	 * store a response to such a request when it says "public", and serve it
	 * to the next caller, so those responses must stay private.
	 */
	private static function has_credentials( WP_REST_Request $request ): bool {
		foreach ( array( 'authorization', 'cf_access_jwt_assertion', 'cf_access_client_id' ) as $header ) {
			if ( '' !== (string) $request->get_header( $header ) ) {
				return true;
			}
		}
		foreach ( array( 'PHP_AUTH_USER', 'REMOTE_USER', 'REDIRECT_REMOTE_USER', 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Every category keyed by ID, loaded once per request.
	 *
	 * @return array<int, WP_Term>
	 */
	private function all_categories(): array {
		if ( null === $this->categories ) {
			$terms            = get_terms(
				array(
					'taxonomy'   => 'isoft_fmf_category',
					'hide_empty' => false,
				)
			);
			$this->categories = array();
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$this->categories[ (int) $term->term_id ] = $term;
			}
		}
		return $this->categories;
	}

	public function list_categories( WP_REST_Request $request ): WP_REST_Response {
		$by_id = $this->all_categories();
		$terms = array_values( $by_id );

		/**
		 * Filters whether the public API lists a folder path (slug chain) per category.
		 * Off by default: it describes how the site organises its files.
		 *
		 * @param bool $include Default false.
		 */
		$include_folder = (bool) apply_filters( 'isoft_fmf_public_api_include_folder', false );

		$items = array();
		foreach ( $terms as $term ) {
			if ( ! $this->category_visible( $term, $by_id ) ) {
				continue;
			}
			$item = array(
				'id'          => (int) $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'parent'      => (int) $term->parent,
				'description' => $term->description,
				'icon'        => (string) get_term_meta( $term->term_id, '_isoft_fmf_cat_icon', true ),
				'sort_order'  => (int) get_term_meta( $term->term_id, '_isoft_fmf_cat_sort_order', true ),
				'path'        => rawurldecode( isoft_fmf_category_folder_path( (int) $term->term_id ) ),
			);
			if ( $include_folder ) {
				$item['folder'] = isoft_fmf_category_folder_path( (int) $term->term_id );
			}
			$items[] = $item;
		}

		/*
		 * Post counts are left out on purpose: WordPress counts include
		 * restricted downloads, which would leak their existence.
		 */
		return $this->with_cache_headers( new WP_REST_Response( $items ), $request );
	}

	/**
	 * A category is listed when the requesting user meets its access role and
	 * so does every ancestor; a child of a hidden parent would otherwise
	 * point at a category the client cannot see.
	 *
	 * @param WP_Term             $term  Category.
	 * @param array<int, WP_Term> $by_id All categories keyed by ID.
	 */
	private function category_visible( WP_Term $term, array $by_id ): bool {
		$visible = true;
		$node    = $term;
		$guard   = 0;
		while ( $node && $guard++ < 50 ) {
			$role = (string) get_term_meta( $node->term_id, '_isoft_fmf_cat_access_role', true );
			if ( '' !== $role && ! $this->access()->user_meets_role( $role ) ) {
				$visible = false;
				break;
			}
			$node = $node->parent ? ( $by_id[ (int) $node->parent ] ?? null ) : null;
		}

		/**
		 * Filters whether a category is listed by the public API.
		 *
		 * @param bool    $visible Result of the built-in access-role check.
		 * @param WP_Term $term    Category.
		 */
		return (bool) apply_filters( 'isoft_fmf_public_category_visible', $visible, $term );
	}

	/**
	 * A download as returned by the API, after integrations had their say.
	 *
	 * @param WP_Post         $post    Download.
	 * @param WP_REST_Request $request The request.
	 * @return array<string, mixed>
	 */
	private function item( WP_Post $post, WP_REST_Request $request ): array {
		/**
		 * Filters one download in a public API response, e.g. to add fields.
		 * Runs after the visibility checks; never add server paths or restricted data.
		 *
		 * @param array<string, mixed> $item    The download as shaped by the API.
		 * @param WP_Post              $post    The download post.
		 * @param WP_REST_Request      $request The request.
		 */
		return (array) apply_filters( 'isoft_fmf_public_api_download', $this->shape_download( $post ), $post, $request );
	}

	/**
	 * Public shape of a download. Never includes server paths.
	 *
	 * @return array<string, mixed>
	 */
	private function shape_download( WP_Post $post ): array {
		$id            = (int) $post->ID;
		$license       = $this->resolver()->effective_license_row_for( $id );
		$agreement     = isoft_fmf_agreement_for( $id );
		$external_only = (bool) get_post_meta( $id, '_isoft_fmf_external_only', true );

		$rows = $this->files()->get_files( $id );
		if ( $external_only ) {
			// Same rule as the download card: local copies stay in storage but are never offered.
			$rows = array_filter( $rows, static fn( object $f ): bool => 'external' === $f->file_type );
		}

		$files = array();
		foreach ( $rows as $file ) {
			$external = 'external' === $file->file_type;
			// A remote file is described like a local one and only ever offered
			// through download_url: its real location never leaves the server.
			$files[] = array(
				'id'           => (int) $file->id,
				'title'        => (string) $file->title,
				'description'  => wp_kses_post( (string) $file->description ),
				'type'         => in_array( $file->file_type, array( 'external', 'remote' ), true ) ? $file->file_type : 'local',
				'name'         => $external ? null : (string) $file->file_name,
				'size'         => $external ? null : (int) $file->file_size,
				'mime'         => $external ? null : (string) $file->file_mime,
				'sha256'       => $external || '' === (string) $file->file_hash ? null : (string) $file->file_hash,
				'url'          => $external && empty( $file->is_unavailable ) ? esc_url_raw( (string) $file->external_url ) : null,
				'download_url' => empty( $file->is_unavailable ) ? isoft_fmf_get_download_url( (int) $file->id, $id ) : null,
				'mirror'       => (bool) $file->is_mirror,
				'missing'      => (bool) $file->is_missing,
				'unavailable'  => ! empty( $file->is_unavailable ),
				'count'        => (int) $file->download_count,
				'order'        => (int) $file->sort_order,
			);
		}

		$thumbnail = null;
		$thumb_id  = (int) get_post_thumbnail_id( $post );
		$src       = $thumb_id ? wp_get_attachment_image_src( $thumb_id, 'full' ) : false;
		if ( $src ) {
			$thumbnail = array(
				'id'     => $thumb_id,
				'url'    => $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'alt'    => (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ),
				'sizes'  => $this->image_sizes( $thumb_id ),
			);
		}

		$categories = $this->all_categories();
		$terms      = function ( string $taxonomy ) use ( $post, $categories ): array {
			$found = get_the_terms( $post, $taxonomy );
			if ( ! is_array( $found ) ) {
				return array();
			}
			if ( 'isoft_fmf_category' === $taxonomy ) {
				/*
				 * A download can be visible while its category is not (its own
				 * access role overrides the category's); don't name the hidden
				 * category.
				 */
				$found = array_filter( $found, fn( WP_Term $term ): bool => $this->category_visible( $term, $categories ) );
			}
			return array_map(
				static fn( WP_Term $term ): array => array(
					'id'   => (int) $term->term_id,
					'name' => $term->name,
					'slug' => $term->slug,
				),
				array_values( $found )
			);
		};

		/*
		 * Clients must show the agreement and get consent before linking to
		 * any file, exactly like the download card's modal; without it a
		 * headless site would silently bypass the gate. A list, so several
		 * gates (e.g. an agreement and a contact form) can combine; clients
		 * must clear them in order.
		 */
		$gates = array();
		if ( $agreement ) {
			$gates[] = array(
				'type'       => 'agreement',
				'title'      => html_entity_decode( $agreement['title'], ENT_QUOTES, 'UTF-8' ),
				'text'       => $agreement['text'],
				'license_id' => $agreement['license_id'],
			);
		}

		// Render with the download as the global post, as a theme would: blocks
		// and shortcodes in the content that read get_the_ID() then see it.
		$previous        = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored right below.
		setup_postdata( $post );
		$content         = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter, same as the core REST posts controller.
		$excerpt         = html_entity_decode( wp_strip_all_tags( get_the_excerpt( $post ) ), ENT_QUOTES, 'UTF-8' );
		$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the original.
		if ( $previous instanceof WP_Post ) {
			setup_postdata( $previous );
		} else {
			wp_reset_postdata();
		}

		return array(
			'id'             => $id,
			'title'          => html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ),
			'slug'           => $post->post_name,
			'excerpt'        => $excerpt,
			'content'        => $content,
			'date'           => get_post_time( 'c', true, $post ),
			'modified'       => get_post_modified_time( 'c', true, $post ),
			'link'           => get_permalink( $post ),
			'categories'     => $terms( 'isoft_fmf_category' ),
			'tags'           => $terms( 'isoft_fmf_tag' ),
			'featured'       => (bool) get_post_meta( $id, '_isoft_fmf_featured', true ),
			'hot'            => (bool) get_post_meta( $id, '_isoft_fmf_is_hot', true ),
			'updated'        => isoft_fmf_download_is_updated( $id ),
			'updated_at'     => isoft_fmf_download_updated_at( $id ) ? gmdate( 'c', isoft_fmf_download_updated_at( $id ) ) : null,
			'version'        => (string) get_post_meta( $id, '_isoft_fmf_version', true ),
			'changelog'      => wp_kses_post( (string) get_post_meta( $id, '_isoft_fmf_changelog', true ) ),
			'external_only'  => $external_only,
			'gates'          => $gates,
			'author_name'    => (string) get_post_meta( $id, '_isoft_fmf_author_name', true ),
			'author_url'     => esc_url_raw( (string) get_post_meta( $id, '_isoft_fmf_author_url', true ) ),
			'date_published' => (string) get_post_meta( $id, '_isoft_fmf_date_published', true ),
			'download_count' => (int) get_post_meta( $id, '_isoft_fmf_download_count', true ),
			'access'         => $this->access()->effective_role_for( $id ),
			'license'        => $license ? array(
				'id'          => (int) $license->id,
				'title'       => (string) $license->title,
				'slug'        => (string) $license->slug,
				'description' => (string) $license->description,
				'url'         => (string) $license->url,
			) : null,
			'thumbnail'      => $thumbnail,
			'files'          => $files,
			'bundle_url'     => $this->bundle_url( $id, $files ),
		);
	}

	/**
	 * The ZIP bundle URL when bundles are on and the files qualify: two or
	 * more local, available files within the bundle size limits.
	 *
	 * @param array<int, array<string, mixed>> $files Files as returned by this API.
	 */
	private function bundle_url( int $id, array $files ): ?string {
		if ( ! get_option( 'isoft_fmf_enable_zip_bundle', 0 ) ) {
			return null;
		}
		$local = array_filter( $files, static fn( array $f ): bool => 'local' === $f['type'] && ! $f['unavailable'] );
		if ( count( $local ) < 2 ) {
			return null;
		}
		$bytes = (int) array_sum( array_column( $local, 'size' ) );
		return isoft_fmf_bundle_fits( count( $local ), $bytes ) ? isoft_fmf_get_bundle_url( $id ) : null;
	}

	/**
	 * JSON Schema of one download as returned by this API.
	 *
	 * @return array<string, mixed>
	 */
	public function download_schema(): array {
		$terms = array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => array(
					'id'   => array( 'type' => 'integer' ),
					'name' => array( 'type' => 'string' ),
					'slug' => array( 'type' => 'string' ),
				),
			),
		);
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'isoft-fmf-download',
			'type'       => 'object',
			'properties' => array(
				'id'             => array( 'type' => 'integer' ),
				'title'          => array( 'type' => 'string' ),
				'slug'           => array( 'type' => 'string' ),
				'excerpt'        => array( 'type' => 'string' ),
				'content'        => array(
					'type'        => 'string',
					'description' => 'Rendered HTML.',
				),
				'date'           => array(
					'type'   => 'string',
					'format' => 'date-time',
				),
				'modified'       => array(
					'type'   => 'string',
					'format' => 'date-time',
				),
				'link'           => array(
					'type'   => 'string',
					'format' => 'uri',
				),
				'categories'     => $terms,
				'tags'           => $terms,
				'featured'       => array( 'type' => 'boolean' ),
				'hot'            => array( 'type' => 'boolean' ),
				'version'        => array( 'type' => 'string' ),
				'changelog'      => array(
					'type'        => 'string',
					'description' => 'HTML.',
				),
				'external_only'  => array(
					'type'        => 'boolean',
					'description' => 'Only external links are offered; local copies are kept but never listed.',
				),
				'gates'          => array(
					'type'        => 'array',
					'description' => 'What a visitor must do, in order, before any file link is shown. Empty when nothing is required. Clients must honour it.',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'type'       => array(
								'type' => 'string',
								'enum' => array( 'agreement' ),
							),
							'title'      => array( 'type' => 'string' ),
							'text'       => array(
								'type'        => 'string',
								'description' => 'HTML the visitor must accept.',
							),
							'license_id' => array( 'type' => array( 'integer', 'null' ) ),
						),
					),
				),
				'author_name'    => array( 'type' => 'string' ),
				'author_url'     => array( 'type' => 'string' ),
				'date_published' => array( 'type' => 'string' ),
				'download_count' => array( 'type' => 'integer' ),
				'access'         => array(
					'type'        => 'string',
					'description' => 'Role required to download.',
				),
				'license'        => array( 'type' => array( 'object', 'null' ) ),
				'thumbnail'      => array(
					'type'        => array( 'object', 'null' ),
					'description' => 'Featured image: id, url, width, height, alt, and sizes (keyed by size name plus full: width, height, mime_type, source_url, as WordPress media_details.sizes).',
				),
				'files'          => array(
					'type'  => 'array',
					'items' => array( 'type' => 'object' ),
				),
				'bundle_url'     => array( 'type' => array( 'string', 'null' ) ),
			),
		);
	}

	/**
	 * JSON Schema of the downloads collection.
	 *
	 * @return array<string, mixed>
	 */
	public function download_collection_schema(): array {
		return array(
			'$schema' => 'http://json-schema.org/draft-04/schema#',
			'title'   => 'isoft-fmf-downloads',
			'type'    => 'array',
			'items'   => $this->download_schema(),
		);
	}

	/**
	 * JSON Schema of the categories collection.
	 *
	 * @return array<string, mixed>
	 */
	public function category_collection_schema(): array {
		return array(
			'$schema' => 'http://json-schema.org/draft-04/schema#',
			'title'   => 'isoft-fmf-categories',
			'type'    => 'array',
			'items'   => array(
				'type'       => 'object',
				'properties' => array(
					'id'          => array( 'type' => 'integer' ),
					'name'        => array( 'type' => 'string' ),
					'slug'        => array( 'type' => 'string' ),
					'parent'      => array( 'type' => 'integer' ),
					'description' => array( 'type' => 'string' ),
					'icon'        => array( 'type' => 'string' ),
					'sort_order'  => array( 'type' => 'integer' ),
					'path'        => array(
						'type'        => 'string',
						'description' => 'Slug chain from the top category, e.g. "reports/2026". Same as the storage folder and the archive URL.',
					),
				),
			),
		);
	}
}
