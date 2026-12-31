<?php
/**
 * Plugin Name: I-Soft File Manager: Foundation
 * Plugin URI:  https://github.com/I-SOFT-Mionica/isoft-fm-foundation
 * Description: Hierarchical file download manager — categories, multi-file entries, secure download handler, audit logging, and role-based access control.
 * Version:     1.0.2-dev
 * Author:      I-SOFT Mionica
 * Author URI:  https://github.com/I-SOFT-Mionica
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: isoft-fm-foundation
 * Domain Path: /languages
 * Requires at least: 6.7
 * Requires PHP:      8.2
 */

defined( 'ABSPATH' ) || exit;

// The rest of the plugin needs PHP 8.2 and older PHP cannot even read it.
// WordPress checks "Requires PHP" only when the plugin is activated from
// the Plugins screen: a copy put in place by FTP, or a host moving the site
// to an older PHP, would stop every page. Say so, and load nothing else.
// This file itself must stay readable by old PHP down to this point.
if ( version_compare( PHP_VERSION, '8.2', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: the server's PHP version. */
					__( 'I-Soft File Manager: Foundation needs PHP %1$s or newer. This server runs PHP %2$s, so the plugin is not loaded. Ask your host to update PHP.', 'isoft-fm-foundation' ),
					'8.2',
					PHP_VERSION
				)
			) . '</p></div>';
		}
	);
	return;
}

const ISOFT_FMF_VERSION = '1.0.2-dev';
define( 'ISOFT_FMF_PLUGIN_FILE', __FILE__ );
define( 'ISOFT_FMF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ISOFT_FMF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ISOFT_FMF_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Global helper functions (always available, no autoload magic needed)
require_once ISOFT_FMF_PLUGIN_DIR . 'includes/functions.php';

// Class autoloader: ISOFT_FMF_Post_Type → includes/class-post-type.php
spl_autoload_register(
	function ( string $class ): void {
		if ( ! str_starts_with( $class, 'ISOFT_FMF_' ) ) {
				return;
		}
		$name = strtolower( str_replace( array( 'ISOFT_FMF_', '_' ), array( '', '-' ), $class ) );
		$path = ISOFT_FMF_PLUGIN_DIR . 'includes/class-' . $name . '.php';
		if ( file_exists( $path ) ) {
			require_once $path;
		}
	}
);

// Activation / deactivation
register_activation_hook( __FILE__, array( 'ISOFT_FMF_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ISOFT_FMF_Deactivator', 'deactivate' ) );

// Ensure custom capabilities are always registered (guards against activation timing issues).
add_action( 'init', array( 'ISOFT_FMF_Activator', 'maybe_register_capabilities' ) );

// Surface install failures (typically the DB user lacks CREATE) — without this
// the AJAX endpoints would fail with vague "Could not save file record"
// messages forever and the admin would have no clue why.
add_action( 'admin_notices', array( 'ISOFT_FMF_Activator', 'render_install_error_notice' ) );

// If the stored version differs from the current version, queue a rewrite flush and
// run dbDelta so new table columns appear without manual deactivate/reactivate.
add_action(
	'plugins_loaded',
	function (): void {
		if ( get_option( 'isoft_fmf_db_version' ) !== ISOFT_FMF_VERSION ) {
			ISOFT_FMF_Activator::activate();
		}
	},
	1
);

/**
 * Bootstrap after all plugins are loaded so extensions can hook in.
 */
add_action(
	'plugins_loaded',
	function (): void {
		// Translations for wp.org-hosted plugins are auto-loaded by WordPress since 4.6.

		// Core registrations
		( new ISOFT_FMF_Post_Type() )->register_hooks();
		( new ISOFT_FMF_Taxonomy() )->register_hooks();
		( new ISOFT_FMF_Meta_Fields() )->register_hooks();

		// Extension API — fires isoft_fmf_extensions_init so Sentinel/Orbit can register
		( new ISOFT_FMF_Extension_Api() )->register_hooks();

		// Download routing (frontend)
		( new ISOFT_FMF_Download_Handler() )->register_hooks();
		( new ISOFT_FMF_Bundle_Handler() )->register_hooks();

		// Access control — query-level RBAC filtering on frontend.
		( new ISOFT_FMF_Access_Control() )->register_hooks();
		( new ISOFT_FMF_License_Resolver() )->register_hooks();
		( new ISOFT_FMF_Featured() )->register_hooks();

		// File integrity — serve-time detection + daily cron.
		( new ISOFT_FMF_File_Integrity() )->register_hooks();

		// Template hierarchy — load plugin templates for CPT/taxonomies (classic themes only).
		// Single downloads are handled via the_content filter in ISOFT_FMF_Post_Type for all themes.
		// Archive/taxonomy pages still need PHP templates for classic themes.
		add_filter(
			'template_include',
			function ( string $template ): string {
				// FSE block themes handle everything via block templates + the_content filter.
				if ( wp_is_block_theme() ) {
					return $template;
				}

				// A theme's own isoft-fm-foundation/single-isoft_fmf_file.php wins for
				// single downloads; otherwise the theme's single template is used and
				// the download content comes from the_content filter.
				if ( is_singular( 'isoft_fmf_file' ) ) {
					return locate_template( 'isoft-fm-foundation/single-isoft_fmf_file.php' ) ?: $template;
				}

				// Classic theme fallbacks for archives and taxonomies.
				$candidates = array();
				if ( is_post_type_archive( 'isoft_fmf_file' ) ) {
					$candidates[] = 'archive-isoft_fmf_file.php';
				}
				if ( is_tax( 'isoft_fmf_category' ) ) {
					$candidates[] = 'taxonomy-isoft_fmf_category.php';
				}
				if ( is_tax( 'isoft_fmf_tag' ) ) {
					$candidates[] = 'taxonomy-isoft_fmf_tag.php';
				}

				foreach ( $candidates as $file ) {
					$theme_override = locate_template( "isoft-fm-foundation/{$file}" );
					if ( $theme_override ) {
						return $theme_override;
					}
					$plugin_template = ISOFT_FMF_PLUGIN_DIR . 'templates/' . $file;
					if ( file_exists( $plugin_template ) ) {
						return $plugin_template;
					}
				}

				return $template;
			}
		);

		// Category folder lifecycle (create / rename / warn on delete)
		( new ISOFT_FMF_Category_Folders() )->register_hooks();

		// Per-user write-side category ACL.
		( new ISOFT_FMF_Category_ACL() )->register_hooks();

		// Pending (not yet approved) categories, hidden from the public.
		( new ISOFT_FMF_Category_Pending() )->register_hooks();

		// One change hook (isoft_fmf_content_changed) for builds and caches.
		( new ISOFT_FMF_Change_Announcer() )->register_hooks();

		// Download search in both scripts, and its index.
		( new ISOFT_FMF_Search() )->register_hooks();

		// The download log in WordPress's personal data export and erasure.
		( new ISOFT_FMF_Privacy() )->register_hooks();

		// Site Health check that the storage folder is not web-reachable.
		( new ISOFT_FMF_Storage_Guard() )->register_hooks();

		// Site Health check that scheduled tasks (of any plugin) are running.
		( new ISOFT_FMF_Cron_Health() )->register_hooks();

		// Time and memory budget for heavy tasks; stops listed in Site Health.
		ISOFT_FMF_Task_Budget::register_hooks();
		ISOFT_FMF_Attention::register_hooks();

		// PDF thumbnails: uploads come through admin AJAX and REST alike, and
		// the render runs in a cron job, so the hooks are needed everywhere.
		( new ISOFT_FMF_Pdf_Thumbnail() )->register_hooks();

		// Shortcodes (registered on all requests for REST/preview compatibility)
		( new ISOFT_FMF_Shortcodes() )->register_hooks();

		// Gutenberg block registration — the register_block_type call
		// needs to fire on both admin and frontend so block content
		// renders. Sidebar plugin registration is admin-only (below).
		( new ISOFT_FMF_Blocks() )->register_hooks();

		// Scheduled tasks (HOT recalculation, log purge) — the cron
		// scheduler needs to run so wp_next_scheduled checks succeed
		// on any request, not only admin.
		( new ISOFT_FMF_Cron() )->register_hooks();

		if ( is_admin() ) {
			( new ISOFT_FMF_Client_Ip_Notice() )->register_hooks();
			( new ISOFT_FMF_Admin_Meta_Boxes() )->register_hooks();
			( new ISOFT_FMF_Admin_Columns() )->register_hooks();
			// License_Manager registers its admin submenu on
			// admin_menu at priority 10. It's instantiated BEFORE
			// Settings (which also hooks admin_menu at 10) so its
			// add_submenu_page fires first and Licenses lands
			// adjacent to the taxonomy submenus, ahead of Tools /
			// Settings. Reordering these two lines is load-bearing
			// for the WP admin sidebar order.
			( new ISOFT_FMF_License_Manager() )->register_hooks();
			( new ISOFT_FMF_Settings() )->register_hooks();
			// One admin-shell class replaces the five per-page enqueue
			// classes (Licenses_Page, Stats_Page, Log_Page,
			// Broken_Links_Page, Settings_Page) retired in 0.12.6.
			( new ISOFT_FMF_Admin_Shell() )->register_hooks();
			// Editor sidebar — only mounted inside the block editor;
			// admin-only load. Was pre-0.12.7 loaded on every request.
			( new ISOFT_FMF_Editor_Sidebar() )->register_hooks();
			// Export handlers (admin-post.php actions) — admin-only
			// entry surface. Was pre-0.12.7 loaded on every request.
			( new ISOFT_FMF_Export() )->register_hooks();
			( new ISOFT_FMF_Profile_ACL_Page() )->register_hooks();
			( new ISOFT_FMF_Taxonomy_Form_Page() )->register_hooks();
			( new ISOFT_FMF_Demo_Content() )->register_hooks();
		}
	}
);

/**
 * REST controllers — instantiated only on REST requests, not on every
 * page load. The pre-0.12.7 bootstrap wired them via
 * add_action('plugins_loaded', ...) which paid the ~7 file autoloads +
 * constructor cost on every admin and frontend request. Since each
 * controller's register_hooks() body just adds a listener on
 * rest_api_init, hooking directly on rest_api_init and calling
 * register_routes() skips the indirection and the file loads.
 *
 * Tests exercise the REST endpoints via WP_REST_Server (not via
 * register_hooks / register_routes directly), so this hook path is
 * the only production entry.
 */
add_action(
	'rest_api_init',
	function (): void {
		( new ISOFT_FMF_Rest_Api() )->register_routes();
		( new ISOFT_FMF_Rest_Licenses() )->register_routes();
		( new ISOFT_FMF_Rest_Settings() )->register_routes();
		( new ISOFT_FMF_Rest_Files() )->register_routes();
		( new ISOFT_FMF_Rest_Broken_Links() )->register_routes();
		( new ISOFT_FMF_Rest_Maintenance() )->register_routes();
		( new ISOFT_FMF_Rest_Users() )->register_routes();
		( new ISOFT_FMF_Rest_Public() )->register_routes();
		( new ISOFT_FMF_Rest_Record() )->register_routes();
	}
);
