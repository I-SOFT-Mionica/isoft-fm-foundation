<?php
defined( 'ABSPATH' ) || exit;

class ISOFT_FMF_Taxonomy {

	/** The most characters WordPress can store in a term name (`wp_terms.name`). */
	public const NAME_MAX = 200;

	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'pre_insert_term', array( $this, 'refuse_long_name' ), 10, 2 );
		add_action( 'isoft_fmf_category_add_form_fields', array( $this, 'add_term_fields' ) );
		add_action( 'isoft_fmf_category_edit_form_fields', array( $this, 'edit_term_fields' ) );
		add_action( 'created_isoft_fmf_category', array( $this, 'save_term_fields' ) );
		add_action( 'edited_isoft_fmf_category', array( $this, 'save_term_fields' ) );
	}

	/**
	 * Refuse a category name the database cannot hold, with a message that
	 * says so, instead of WordPress's "Could not insert term into the
	 * database." Measured after WordPress's own name sanitizing, as stored.
	 *
	 * @param string|WP_Error $term     The name, slashed.
	 * @param string          $taxonomy Taxonomy.
	 * @return string|WP_Error
	 */
	public function refuse_long_name( $term, $taxonomy ) {
		if ( 'isoft_fmf_category' !== $taxonomy || ! is_string( $term ) ) {
			return $term;
		}
		$stored = wp_unslash( (string) sanitize_term_field( 'name', $term, 0, $taxonomy, 'db' ) );
		if ( mb_strlen( $stored ) > self::NAME_MAX ) {
			return new WP_Error(
				'isoft_fmf_invalid_category',
				/* translators: %d: the most characters a category name can have. */
				sprintf( __( 'A category name can have at most %d characters.', 'isoft-fm-foundation' ), self::NAME_MAX )
			);
		}
		return $term;
	}

	public function register(): void {
		register_taxonomy(
			'isoft_fmf_category',
			'isoft_fmf_file',
			array(
				'labels'            => array(
					'name'              => _x( 'Download Categories', 'taxonomy general name', 'isoft-fm-foundation' ),
					'singular_name'     => _x( 'Download Category', 'taxonomy singular name', 'isoft-fm-foundation' ),
					'search_items'      => __( 'Search Categories', 'isoft-fm-foundation' ),
					'all_items'         => __( 'All Categories', 'isoft-fm-foundation' ),
					'parent_item'       => __( 'Parent Category', 'isoft-fm-foundation' ),
					'parent_item_colon' => __( 'Parent Category:', 'isoft-fm-foundation' ),
					'edit_item'         => __( 'Edit Category', 'isoft-fm-foundation' ),
					'update_item'       => __( 'Update Category', 'isoft-fm-foundation' ),
					'add_new_item'      => __( 'Add New Category', 'isoft-fm-foundation' ),
					'new_item_name'     => __( 'New Category Name', 'isoft-fm-foundation' ),
					'menu_name'         => __( 'Categories', 'isoft-fm-foundation' ),
				),
				'hierarchical'        => true,
				'public'              => true,
				'show_ui'             => true,
				// Foundation adds its own Category column (ISOFT_FMF_Admin_Columns);
				// the taxonomy's column would show the same terms twice.
				'show_admin_column'   => false,
				'show_in_rest'        => true,
				// Suppress the classic-editor multi-checkbox meta box AND
				// the Quick Edit checkbox panel. The block editor reads
				// taxonomy registration separately and still shows its own
				// panel, which our editor-sidebar JS hides via
				// removeEditorPanel(). meta_box_cb=false closes the
				// classic-editor path; show_in_quick_edit=false closes the
				// list-table Quick Edit path (WP_Posts_List_Table renders
				// hierarchical checkboxes outside of editor JS, so the
				// sidebar plugin can't touch it). Both default-true paths
				// were leaking the multi-select UI even after the block-
				// editor flip — single-category invariant now holds on
				// every UI surface.
				'meta_box_cb'         => false,
				'show_in_quick_edit'  => false,
				'rewrite'             => array( 'slug' => get_option( 'isoft_fmf_category_slug', 'download-category' ) ),
				'capabilities'      => array(
					'manage_terms' => 'isoft_fmf_manage_categories',
					'edit_terms'   => 'isoft_fmf_manage_categories',
					'delete_terms' => 'isoft_fmf_manage_categories',
					'assign_terms' => 'isoft_fmf_create_downloads',
				),
			)
		);

		// Tags — non-hierarchical, multiple per download
		register_taxonomy(
			'isoft_fmf_tag',
			'isoft_fmf_file',
			array(
				'labels'            => array(
					'name'                       => _x( 'Download Tags', 'taxonomy general name', 'isoft-fm-foundation' ),
					'singular_name'              => _x( 'Download Tag', 'taxonomy singular name', 'isoft-fm-foundation' ),
					'search_items'               => __( 'Search Tags', 'isoft-fm-foundation' ),
					'all_items'                  => __( 'All Tags', 'isoft-fm-foundation' ),
					'edit_item'                  => __( 'Edit Tag', 'isoft-fm-foundation' ),
					'update_item'                => __( 'Update Tag', 'isoft-fm-foundation' ),
					'add_new_item'               => __( 'Add New Tag', 'isoft-fm-foundation' ),
					'new_item_name'              => __( 'New Tag Name', 'isoft-fm-foundation' ),
					'popular_items'              => __( 'Popular Tags', 'isoft-fm-foundation' ),
					'separate_items_with_commas' => __( 'Separate tags with commas', 'isoft-fm-foundation' ),
					'add_or_remove_items'        => __( 'Add or remove tags', 'isoft-fm-foundation' ),
					'choose_from_most_used'      => __( 'Choose from the most used tags', 'isoft-fm-foundation' ),
					'not_found'                  => __( 'No tags found.', 'isoft-fm-foundation' ),
					'menu_name'                  => __( 'Tags', 'isoft-fm-foundation' ),
				),
				'hierarchical'      => false,
				'public'            => true,
				'show_ui'           => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'rewrite'           => array( 'slug' => get_option( 'isoft_fmf_tag_slug', 'download-tag' ) ),
				'capabilities'      => array(
					'manage_terms' => 'isoft_fmf_manage_categories',
					'edit_terms'   => 'isoft_fmf_manage_categories',
					'delete_terms' => 'isoft_fmf_manage_categories',
					'assign_terms' => 'isoft_fmf_create_downloads',
				),
			)
		);

		register_term_meta(
			'isoft_fmf_category',
			'_isoft_fmf_cat_icon',
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => true,
				// Read-only over REST. Core already refuses writes to `_` keys
				// without a callback; this says so. The category form saves them.
				'auth_callback'     => '__return_false',
			)
		);
		register_term_meta(
			'isoft_fmf_category',
			'_isoft_fmf_cat_access_role',
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => array( self::class, 'sanitize_cat_access_role' ),
				'show_in_rest'      => true,
				// Read-only over REST. Core already refuses writes to `_` keys
				// without a callback; this says so. The category form saves them.
				'auth_callback'     => '__return_false',
			)
		);
		register_term_meta(
			'isoft_fmf_category',
			'_isoft_fmf_cat_sort_order',
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				// Read-only over REST. Core already refuses writes to `_` keys
				// without a callback; this says so. The category form saves them.
				'auth_callback'     => '__return_false',
			)
		);
		register_term_meta(
			'isoft_fmf_category',
			'_isoft_fmf_cat_license_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => true,
				// Read-only over REST. Core already refuses writes to `_` keys
				// without a callback; this says so. The category form saves them.
				'auth_callback'     => '__return_false',
			)
		);
	}

	/** True for an icon value that is rendered with do_shortcode(). */
	public static function is_shortcode_icon( string $icon ): bool {
		return str_starts_with( $icon, '[' ) && str_ends_with( $icon, ']' );
	}

	public function add_term_fields(): void {
		?>
		<div class="form-field">
			<label for="isoft-fmf-cat-icon"><?php esc_html_e( 'Icon', 'isoft-fm-foundation' ); ?></label>
			<input type="text" name="isoft_fmf_cat_icon" id="isoft-fmf-cat-icon" value="" />
			<p class="description"><?php esc_html_e( 'Dashicon name (e.g. dashicons-folder) or image URL.', 'isoft-fm-foundation' ); ?></p>
		</div>
		<div class="form-field">
			<label for="isoft-fmf-cat-access-role"><?php esc_html_e( 'Access Role', 'isoft-fm-foundation' ); ?></label>
			<?php $this->render_access_role_select( '', 'isoft_fmf_cat_access_role', 'isoft-fmf-cat-access-role' ); ?>
			<p class="description"><?php esc_html_e( 'Default access role for downloads in this category. A download keeps the category role only when its own role is set to "Inherit from category".', 'isoft-fm-foundation' ); ?></p>
		</div>
		<div class="form-field">
			<label for="isoft-fmf-cat-license"><?php esc_html_e( 'Default License', 'isoft-fm-foundation' ); ?></label>
			<?php $this->render_license_select( 0, 'isoft_fmf_cat_license_id', 'isoft-fmf-cat-license' ); ?>
			<p class="description"><?php esc_html_e( 'Default license for downloads in this category. A download takes this license only when its own license is set to "Inherit from category".', 'isoft-fm-foundation' ); ?></p>
		</div>
		<div class="form-field">
			<label for="isoft-fmf-cat-sort-order"><?php esc_html_e( 'Sort Order', 'isoft-fm-foundation' ); ?></label>
			<input type="number" name="isoft_fmf_cat_sort_order" id="isoft-fmf-cat-sort-order" value="0" min="0" />
		</div>
		<?php
	}

	public function edit_term_fields( WP_Term $term ): void {
		$icon       = get_term_meta( $term->term_id, '_isoft_fmf_cat_icon', true );
		$role       = (string) get_term_meta( $term->term_id, '_isoft_fmf_cat_access_role', true );
		$license_id = (int) get_term_meta( $term->term_id, '_isoft_fmf_cat_license_id', true );
		$sort_order = (int) get_term_meta( $term->term_id, '_isoft_fmf_cat_sort_order', true );
		?>
		<tr class="form-field">
			<th><label for="isoft-fmf-cat-icon"><?php esc_html_e( 'Icon', 'isoft-fm-foundation' ); ?></label></th>
			<td>
				<input type="text" name="isoft_fmf_cat_icon" id="isoft-fmf-cat-icon" value="<?php echo esc_attr( $icon ); ?>" />
				<p class="description"><?php esc_html_e( 'Dashicon name or image URL.', 'isoft-fm-foundation' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th><label for="isoft-fmf-cat-access-role"><?php esc_html_e( 'Access Role', 'isoft-fm-foundation' ); ?></label></th>
			<td>
				<?php $this->render_access_role_select( $role, 'isoft_fmf_cat_access_role', 'isoft-fmf-cat-access-role' ); ?>
				<p class="description"><?php esc_html_e( 'Default access role for downloads in this category. A download keeps the category role only when its own role is set to "Inherit from category".', 'isoft-fm-foundation' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th><label for="isoft-fmf-cat-license"><?php esc_html_e( 'Default License', 'isoft-fm-foundation' ); ?></label></th>
			<td>
				<?php $this->render_license_select( $license_id, 'isoft_fmf_cat_license_id', 'isoft-fmf-cat-license' ); ?>
				<p class="description"><?php esc_html_e( 'Default license for downloads in this category. A download takes this license only when its own license is set to "Inherit from category".', 'isoft-fm-foundation' ); ?></p>
			</td>
		</tr>
		<tr class="form-field">
			<th><label for="isoft-fmf-cat-sort-order"><?php esc_html_e( 'Sort Order', 'isoft-fm-foundation' ); ?></label></th>
			<td><input type="number" name="isoft_fmf_cat_sort_order" id="isoft-fmf-cat-sort-order" value="<?php echo esc_attr( $sort_order ); ?>" min="0" /></td>
		</tr>
		<?php
	}

	public function save_term_fields( int $term_id ): void {
		// WP core verifies the matching nonce before firing edited_/created_
		// <taxonomy>: the Edit form sends 'update-tag_<id>' as _wpnonce, the
		// Add form 'add-tag' as _wpnonce_add-tag. Re-verifying here keeps the
		// auditor and Plugin Check happy.
		$nonce     = isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		$add_nonce = isset( $_POST['_wpnonce_add-tag'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce_add-tag'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'update-tag_' . $term_id ) && ! wp_verify_nonce( $add_nonce, 'add-tag' ) && ! wp_verify_nonce( $nonce, 'add-tag' ) ) {
			return;
		}
		if ( ! current_user_can( 'isoft_fmf_manage_categories' ) ) {
			return;
		}

		if ( isset( $_POST['isoft_fmf_cat_icon'] ) ) {
			$icon = sanitize_text_field( wp_unslash( $_POST['isoft_fmf_cat_icon'] ) );
			// A shortcode icon runs on every page that shows the category, so it
			// takes the same trust as raw HTML (a role given category rights
			// may not be allowed to write posts). Others keep the current icon.
			if ( ! self::is_shortcode_icon( $icon ) || current_user_can( 'unfiltered_html' ) ) {
				update_term_meta( $term_id, '_isoft_fmf_cat_icon', $icon );
			}
		}
		if ( isset( $_POST['isoft_fmf_cat_access_role'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- self::sanitize_cat_access_role() rejects any value not in the role allow-list before it reaches term meta.
			$cat_role = wp_unslash( $_POST['isoft_fmf_cat_access_role'] );
			update_term_meta( $term_id, '_isoft_fmf_cat_access_role', self::sanitize_cat_access_role( $cat_role ) );
		}
		if ( isset( $_POST['isoft_fmf_cat_sort_order'] ) ) {
			update_term_meta( $term_id, '_isoft_fmf_cat_sort_order', absint( wp_unslash( $_POST['isoft_fmf_cat_sort_order'] ) ) );
		}
		if ( isset( $_POST['isoft_fmf_cat_license_id'] ) ) {
			$license_id = absint( wp_unslash( $_POST['isoft_fmf_cat_license_id'] ) );
			update_term_meta( $term_id, '_isoft_fmf_cat_license_id', $license_id );
			// Resolver cache lives on the download posts, not the term — bust
			// any download in this category since its effective license may
			// have just changed.
			ISOFT_FMF_License_Resolver::on_category_edited( $term_id );
		}
	}

	/**
	 * Accepts only the known role keys plus the empty string (= "no
	 * category role; fall through to download role or global default").
	 * Anything else is normalised to empty so a malformed POST can't
	 * lock a category to an unrecognised value.
	 */
	public static function sanitize_cat_access_role( $value ): string {
		$value = is_string( $value ) ? sanitize_text_field( $value ) : '';
		$valid = array( '', 'public', 'subscriber', 'contributor', 'author', 'editor', 'administrator' );
		return in_array( $value, $valid, true ) ? $value : '';
	}

	private function render_access_role_select( string $selected, string $name, string $id ): void {
		$roles = array(
			''              => __( '— No category default —', 'isoft-fm-foundation' ),
			'public'        => __( 'Public (everyone)', 'isoft-fm-foundation' ),
			'subscriber'    => __( 'Subscriber+', 'isoft-fm-foundation' ),
			'contributor'   => __( 'Contributor+', 'isoft-fm-foundation' ),
			'author'        => __( 'Author+', 'isoft-fm-foundation' ),
			'editor'        => __( 'Editor+', 'isoft-fm-foundation' ),
			'administrator' => __( 'Administrator only', 'isoft-fm-foundation' ),
		);
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
		foreach ( $roles as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $value ),
				selected( $selected, $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';
	}

	/**
	 * Render a license dropdown for the category Edit screen. Value `0`
	 * means "no category default" — files inheriting from this category
	 * fall through to no license (or to a future site-wide default if
	 * one is added later).
	 */
	private function render_license_select( int $selected, string $name, string $id ): void {
		$licenses = ( new ISOFT_FMF_License_Service() )->list();
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
		printf(
			'<option value="0"%s>%s</option>',
			selected( $selected, 0, false ),
			esc_html__( '— No category default —', 'isoft-fm-foundation' )
		);
		foreach ( $licenses as $license ) {
			printf(
				'<option value="%d"%s>%s</option>',
				(int) $license->id,
				selected( $selected, (int) $license->id, false ),
				esc_html( $license->title )
			);
		}
		echo '</select>';
	}
}
