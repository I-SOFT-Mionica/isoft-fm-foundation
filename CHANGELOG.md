# Changelog

All notable changes to **I-Soft File Manager: Foundation** (formerly i-Downloads). Format loosely based on [Keep a Changelog](https://keepachangelog.com/). Versions follow [Semantic Versioning](https://semver.org/) once we hit 1.0.0; pre-1.0 bumps are incremental and freely breaking.

## [Unreleased] (1.0.2)

### Added

- Site Health test `isoft_fmf_scheduled_tasks` (`ISOFT_FMF_Cron_Health`): "Scheduled tasks are overdue" when due WP-Cron events of any plugin are more than 30 minutes late (`recommended`), critical after a day. Lists the five hooks with the most late events, and the likely cause and fixes in plain words, depending on whether `DISABLE_WP_CRON` is set (a hosts entry so the server reaches its own name, a server cron, or an outside request to `wp-cron.php`). Read-only via `wp_get_ready_cron_jobs()`; it never runs anyone's events. Agreed with the extensions on 2026-12-10 for after 1.0.0.

### Fixed

- A limited editor could open a download outside their categories in the block editor; only the save was refused (`rest_cannot_edit`), with no reason given (FD-11). `ISOFT_FMF_Category_ACL::guard_edit_screen()` on `load-post.php` now stops the edit screen first with a 403 "Not your category" page that says why. Downloads without a category still open, as before, so a new draft can get one.

## [1.0.1] — 2026-12-23

### Added

- `isoft_fmf_set_file_created_at( $file_id, $created_at )`, feature `file_created_at`: an importer can correct the date a file was added (the date its download card shows) on files already attached. The date is checked as `isoft_fmf_attach_file()` checks it; one `isoft_fmf_content_changed` per changed file. Requested by an importer whose earlier runs dated every file the day of the import.

### Fixed

- "Update User" on a user profile emptied that user's allowed categories (`_isoft_fmf_allowed_categories`). Since 0.12.4 the profile picker saves over REST and sends no form field, but `ISOFT_FMF_Category_ACL::save_profile_field()` still ran on every profile save and stored `[]` when the field was absent. Any profile edit (e-mail, password, name) silently locked a limited editor out of all their categories (FD-10). The save now runs only when the form carries the marker `isoft_fmf_allowed_categories_sent`. The picker adds the marker and the selection as hidden fields only while it has unsaved changes, so "Update User" also saves ticks not yet saved with "Save Category Access". The no-JavaScript tree always sends the marker.
- Block editor: the Files box unlocked uploads and "From Folder" only after a manual reload, because the editor saves in the background and never redraws classic meta boxes. The box now renders both states and, after each completed save (post and meta boxes, not autosaves), asks the new AJAX action `isoft_fmf_files_target` (nonce `isoft_fmf_admin`, `edit_post`) for the category name, folder and whether uploads are open, and switches itself. A category changed and saved is picked up the same way. Server-side checks are unchanged: uploads still need a saved download with a category.
- A new file's `created_at` was stamped by the column default, i.e. the database server's clock, while dates are shown and checked in site time. On a server whose MySQL time zone differs from the site's, new files showed a shifted date and `isoft_fmf_set_file_created_at()` refused a file's own date as "in the future" (FD-9). Every insert in `ISOFT_FMF_File_Manager` now writes `current_time( 'mysql' )` when no date is given. Rows already stored are unchanged.
- `isoft_fmf_card_meta_extras` now also fires on the list card of a download with no files, after "No files available.", so add-on lines show there too.
- Downloads > Categories tells an editor limited to some categories which ones they may edit and add subcategories to, or that none are assigned (`isoft_fmf_category_pre_add_form`, `ISOFT_FMF_Category_Acl::render_category_scope_notice()`). Before, the screen refused edits and top-level adds without saying why.

## [1.0.0] — 2026-12-18

0.20.3 plus the download log entry numbers (owner, 2026-12-07) and the work first built for 1.1 on branch `dev/1.1` (owner, 2026-12-13: 1.0.0 carries it).

### Added

- **Search in both scripts** (feature `search`):
  - `isoft_fmf_search( $q, $args )` returns ranked, access-filtered results for the current visitor. Cyrillic, Latin and Latin without diacritics match alike, at the start of a word, AND across words.
  - It searches the title, the description, attached file names, and the names of the categories and tags a download is filed under directly.
  - New class `ISOFT_FMF_Search` and table `{prefix}isoft_fmf_search`, one normalised row per download, joined into `WP_Query` through the query var `isoft_fmf_match`.
  - The index follows `isoft_fmf_content_changed()` (even while suspended) and term renames and deletions. It is rebuilt in budgeted chunks on admin requests, after the daily cron, from Settings > Maintenance ("Search Index") and with `wp isoft-fmf search-index rebuild|status`.
  - Filters `isoft_fmf_search_item` and `isoft_fmf_search_score` for add-ons.
  - REST `GET /public/search` while the public API is on.
  - See docs/PUBLIC-API.md.
- **Hooks for add-ons on Foundation's pages:**
  - action `isoft_fmf_single_download_extras( $post )` at the end of the single download page's details;
  - filter `isoft_fmf_list_block_atts( $atts, $attributes, $block )`, so an attribute an add-on registered on the list block reaches `isoft_fmf_listing_query_args`.
- **`isoft_fmf_visible_downloads( array $ids )`** (feature `visible_downloads`): the given download IDs the current visitor would see in the listings (published, not in a pending category, effective access role met; administrators skip the role check), in the given order. The same answer on front-end, admin and REST requests.
- **Download log entry numbers:** the log screen shows each entry's permanent number (`id`, never changed or reused, also after retention purges) in a new "#" column, so an entry can be quoted. Searching `#<number>` finds that entry (`ISOFT_FMF_Log_Access::page()`). The Date column sorts both ways: `GET /logs` takes `order` (`desc` default, `asc`), ties broken by `id`.
- **Filter `isoft_fmf_search_index_text( $text, $post )`** (feature `search_index_text`): extra text a download is found by, such as an official number, matched like the description.

### Changed

- `[isoft_fmf_search]` (and the list's `show_search`) and the `search` parameter of `GET /public/downloads` use the new matching instead of WordPress's `s`. The search form now pages its results (`isoft_fmf_sp`). An unknown category in the form finds nothing instead of everything.

### Fixed

- The search box of `[isoft_fmf_list show_search="1"]` and of the Download List block filters that list (its layout, order and pages, with a result count) instead of printing a separate block of results above an unfiltered list. The form markup is shared with `[isoft_fmf_search]` (`ISOFT_FMF_Shortcodes::search_form()`, private).
- **Single downloads lost a classic theme's header and footer** when the theme declares `block-templates` support (Hello Elementor does; TP-1, present in every earlier version with the block template): WordPress rendered single downloads through Foundation's block template, which has no `get_header()` / `get_footer()`. `ISOFT_FMF_Blocks::register_block_template()` now registers it only when `wp_is_block_theme()`; classic themes use their own single template with the card from `the_content`. On classic themes `{theme}/isoft-fm-foundation/single-isoft_fmf_file.php` is honoured when present. Tests: `tests/SingleTemplateTest.php`.
- A download card with no files shows the download's title, linked to its page, above "No files available." in listings and search results; before, such a card had no title. The single download page is unchanged.

## [0.20.3] — 2026-12-10

Reported by a site on 0.20.2 (2026-12-10), corroborated by the tester.

### Fixed

- **Outside links were not counted** in `[isoft_fmf_button]`, `[isoft_fmf_download style="button-only|compact"]` and `[isoft_fmf_list layout="table"]`: `ISOFT_FMF_Shortcodes::render_download_button()` replaced the counted address (`isoft_fmf_get_download_url()`) with the file's `external_url`, so the click never reached the download handler. It now keeps the counted address; the handler checks access, records the download and redirects, as the full card and the default list always did. The outside link's target (`isoft_fmf_external_link_target`) is unchanged. Present since the first version. Tests: `tests/OutsideLinkCountedTest.php`.
- **The agreement dialog ignored the new-tab setting** for outside links (found by the tester on dev 1350, also in 0.20.2): the agreement link carried no `target`, and the dialog's script navigated with `window.location`. The agreement links in `render_download_button()` and `public/views/download-card.php` now carry `target="_blank"` when `isoft_fmf_external_link_target` says so, and `public/js/public-script.js` opens such a link with `window.open( href, '_blank', 'noopener' )` inside the click.

## [0.20.2] — 2026-12-10

Lowers the minimum PHP version (owner, 2026-12-10); ships as a 0.20.x so a full stability week runs on PHP 8.2 before 1.0.0.

### Changed

- **Minimum PHP lowered from 8.4 to 8.2** (plugin header, readme, the early version guard in the main file). Nothing in the plugin needed 8.4: the 8.4 `new X()->method()` syntax it was raised for was rewritten for the WordPress.org review long ago. The only newer construct left, a typed class constant in `ISOFT_FMF_Category_Acl` (8.3), is now untyped. `composer.json` requires `>=8.2` and pins the platform to 8.2 so the dev lock installs on both (doctrine/instantiator 2.0.0).

### Tests and CI

- PHPUnit runs on PHP 8.2 and 8.4 and lints every file on both; the 8.4 leg keeps the check name `test` that `main` requires.
- Three kses assertions no longer depend on WordPress 7.1's output: 7.2 writes attributes in a different order and drops the text inside a `<script>` tag. Foundation's output is unaffected.

## [0.20.1] — 2026-12-08

Fixes from an external review of 0.20.0 (five of its seven points confirmed; `window.isoftFmfAdminUrl` is already set before the admin shell renders, and core's `a` allowlist already has `download`), plus one found while checking them.

### Fixed

- **Access:** `ISOFT_FMF_Access_Control::recompute_effective_role()` read only the download's own category, so a download in a subcategory of a restricted category resolved to the site default, while `isoft_fmf_category_is_public()` and the public API treated the subcategory as restricted. It now takes the most restrictive role across each category and its parents (`chain_roles()`); a `public` subcategory does not open a restricted parent. `on_category_edited()` already reached subcategories (`include_children`). Existing data: the 0.20.1 migration sets `isoft_fmf_recompute_subcategory_roles`, and `maybe_recompute_subcategories()` recomputes, once on `init`, every download below a category with a role.
- **"External links only"** (`_isoft_fmf_external_only`) was applied by the card, the public API and `isoft_fmf_public_file()` but not by `[isoft_fmf_download style="button-only|compact"]`, the table layout of `[isoft_fmf_list]` or `[isoft_fmf_button]`, and direct `?isoft_fmf_download=<local id>` / ZIP requests served the backup copies. Shortcodes now use `ISOFT_FMF_Shortcodes::offered_files()`; the download and bundle handlers answer 404 for them unless the user can edit the download. `[isoft_fmf_button]` renders nothing for an unpublished download.
- **Broken Links recovery** (`find_by_inode_anywhere()` / `find_by_hash_anywhere()`, used by probe, move back, reassign and split) could pick an identical file owned by another record (move back would then move it away from that record); candidates owned by another record are now skipped there too, as in the scheduled relink. Hidden entries (`.bundle-cache`, replace temporaries, `.htaccess`) are skipped (`storage_files()`).
- **Log export** (the log screen's Export, `ISOFT_FMF_Export::fetch_rows()`, and `GET /maintenance/export`, `ISOFT_FMF_Maintenance_Service::fetch_log_rows()`) read the whole log with every column, while the log screen limits a category-restricted user to their categories and hides IP address, browser and referer unless detailed logging is on or the user has `isoft_fmf_manage_settings`. Only administrators have `isoft_fmf_export_logs` by default, so this mattered only on sites that grant it further. Both exports now use the same rules: new `ISOFT_FMF_Log_Access::shows_details()` and `scope_condition()`, also used by `page()`. (Found by a second pass of the same review.)
- **Statistics:** the Tools screen's first paint got `isoft_fmf_get_stats_overview()` raw, so the 30-day chart was empty and "logging is disabled" showed until Refresh. Both now use `ISOFT_FMF_Rest_Api::stats_payload()`.
- **Clean links:** a file name built from a non-Latin title, or a percent-encoded download slug, was encoded twice (`%25d0...`). Decoded once before `rawurlencode()`.

## [0.20.0] — 2026-12-07

Release candidate for 1.0.0.

### Added

- **Replace a stored file** (Sentinel's same-name review): `isoft_fmf_replace_file( $file_id, $source_abs, $args )`. Veto first (`isoft_fmf_pre_attach_file`, origin `replace`, with `file_id`), then the content is written to a hidden temporary file in the same folder and renamed over the old one (`ISOFT_FMF_File_Api::write_over()`), so a refusal or failure leaves file and row unchanged. Keeps name and path; updates hash, size, type, inode; clears a missing state; `mode` `copy` or `move`. Refuses remote and external files, symlinks, non-regular sources and sources inside storage (`isoft_fmf_source_in_storage`). Feature `replace_file`.
- **File details:** `isoft_fmf_get_file()` (any file, any status or access, one documented shape via `ISOFT_FMF_File_Api::shape()`), `isoft_fmf_get_download_files()`, `isoft_fmf_file_for_name( $name, $category_id )` (the collision rule). Features `file_info`, `library_read`.
- **"Updated" mark** (jDownloads had it): `isoft_fmf_mark_download_updated()` moves `post_modified` to now without save hooks and stores `_isoft_fmf_updated_at`; `isoft_fmf_download_is_updated()` is true within the new `isoft_fmf_updated_badge_days` setting (Display, default 0 = off). Shown as a badge on the download card (`.isoft-fmf-badge--updated`, `--isoft-fmf-badge-updated-bg` / `-color`), and as `updated` / `updated_at` in the public REST item. Feature `updated_mark`.
- **Library moves between Foundation sites** (Nomad): `created_at` on `isoft_fmf_attach_file()`, `isoft_fmf_attach_remote_file()`, `isoft_fmf_add_external_link()` (`isoft_fmf_bad_date` for malformed or future dates); `icon` and `sort_order` on `isoft_fmf_create_category()`; `isoft_fmf_get_licenses()`; `isoft_fmf_get_download_meta()` / `isoft_fmf_set_download_meta()` by plain names (`ISOFT_FMF_Library_Transfer`). Features `library_read`, `library_write`, `download_meta`.
- **Log transfer:** `isoft_fmf_export_log()`, `isoft_fmf_export_daily()`, `isoft_fmf_import_log_rows()` (no hooks or counters, idempotent through the existing `idempotency_key` column, personal fields only with detailed logging on, refused when logging is off), `isoft_fmf_import_daily_rows()`, `isoft_fmf_rebuild_daily()`. Feature `log_transfer`.
- **Privacy tools:** `ISOFT_FMF_Privacy` registers a personal data exporter and eraser for the download log (rows by user ID; erasure keeps the row and nulls user, login, IP, user agent, referer) and suggested privacy policy text. Feature `privacy_tools`.
- **Download links without a query string** (opt-in, Settings > Advanced: `isoft_fmf_clean_links`, `isoft_fmf_clean_links_base`, default `file`): `/<base>/<file id>/<name>` and `/<base>/zip/<download id>/<slug>.zip` rewrite to the existing query vars, so every gate runs unchanged; a nonce stays as `?nonce=`. Needs pretty permalinks. `redirect_canonical` is skipped for download and ZIP requests. Changing the base keeps the last five earlier bases answering (`isoft_fmf_clean_links_old_bases`, kept by `ISOFT_FMF_Download_Handler::remember_old_base()`), so links already shared do not break. Feature `clean_links`.
- **Access and license readers** (Nomad): `isoft_fmf_get_download_access()` (own `access_role` / `license_id` plus the effective ones) and `isoft_fmf_get_category_access()`, so extensions stop reading `_isoft_fmf_*` meta. Feature `access_info`.

### Fixed

- The ZIP cache compared only file IDs and the newest mtime, so a renamed file kept its old name in a cached ZIP and a replacement that kept an older mtime was served stale. The sidecar now carries a digest of each file's hash and name; sidecars from before rebuild once.
- Renaming or moving a category moved its files without telling anyone: each download whose files moved now has its cached ZIP dropped and `isoft_fmf_content_changed( 'download', $id )` announced.
- Broken Links "reupload" deleted the old file before moving the new one in; it now uses the same write-then-rename as `isoft_fmf_replace_file()`.
- The Add New Category form saved none of Foundation's fields (icon, order, access role, license): it sends its nonce as `_wpnonce_add-tag`, and `ISOFT_FMF_Taxonomy::save_term_fields()` read only `_wpnonce`, so a category created as members-only came out with no role and its downloads fell back to the site default. Both nonces are now accepted. Present since the fields were added to the Add form.
- A download opened new in the block editor started its License control on None (0) while Access started on Inherit, so a category's license reached no new download unless the author changed it. New auto-drafts now get `_isoft_fmf_license_id` -1 (`ISOFT_FMF_License_Resolver::new_download_inherits()`, `save_post_isoft_fmf_file` priority 5). Existing downloads and downloads created by functions, imports or WP-CLI keep their value (none unless set).
- File integrity relink (by inode or by hash) could attach a missing record to a file that belongs to another record with the same content, leaving two records on one file. Candidates owned by another record are now skipped (`ISOFT_FMF_File_Integrity::owned_by_another()`).
- One category save from the edit screen announced `isoft_fmf_content_changed( 'category', $id )` five times (the term edit, then once per Foundation term meta row). `ISOFT_FMF_Change_Announcer` now announces a category or tag save once on `saved_term`, after its meta is written; meta written outside a save still announces on its own.

## [0.19.5] — 2026-12-04

### Added

- `isoft_fmf_resolve_remote_file` may answer `status => 416` (with `Content-Range: bytes */<size>`, no stream needed): sent with `Content-Length: 0` and no body, not counted. Also passed through `isoft_fmf_resolve_public_remote_file()`. Feature `remote_416`. Before, any status other than 206 became 200.

### Fixed

- The Parent dropdown on the `isoft_fmf_category` screens listed every category for users limited by `ISOFT_FMF_Category_Acl` (saving an outside parent was already refused in 0.19.4). New `filter_parent_dropdown()` on `taxonomy_parent_dropdown_args`: `include` = the user's effective categories; on Add, no "None" (top level is not theirs); on Edit, the current parent stays in the list and "None" stays when it is the current parent, so saving other fields never moves the category. On Edit, the category itself and its subcategories are left out (`get_terms()` ignores `exclude_tree` once `include` is set). An empty list includes `0` (nothing) rather than every term.
- Remote files (`file_type` `remote`) were counted by the request's Range header alone, while the provider's answer decided what was sent: a provider answering an unsatisfiable range with the whole file (200) gave it away uncounted. Proxied answers now count by what is sent (`ISOFT_FMF_Download_Handler::response_counts()`): 200 counts, 206 counts when its `Content-Range` starts at byte 0, 416 never. Redirects keep the Range header rule. New public `isoft_fmf_remote_response_counts( $resolution, $range )` for gateways.

## [0.19.4] — 2026-12-02

Fixes from a re-inspection of 0.19.3.

### Changed

- `ISOFT_FMF_Category_Acl` now limits the categories themselves, not only downloads, for users without `manage_options`: `edit_term` / `delete_term` on `isoft_fmf_category` require `can_write_category()` (`map_term_meta_cap()`); `pre_insert_term` rejects a new category outside the user's tree, including the top level (`isoft_fmf_category_forbidden`); `wp_update_term_parent` keeps the old parent when the new one is outside. Requests without a user (cron, WP-CLI) are not affected.
- Saving a shortcode category icon (`[...]`, rendered with `do_shortcode()`) needs `unfiltered_html`; without it the current icon is kept. `isoft_fmf_manage_categories` can be granted to roles that cannot write posts, and multisite editors lack `unfiltered_html`. New `ISOFT_FMF_Taxonomy::is_shortcode_icon()`.
- The four `isoft_fmf_category` term meta keys declare `auth_callback => __return_false` (read-only over REST). No behaviour change: core already treats protected keys without a callback that way; the category form saves them.

### Fixed

- `ISOFT_FMF_Shortcodes::allowed_html()` (private, narrow) stripped agreement formatting in the table layout and `[isoft_fmf_download style="compact"]`. Removed; those paths use `isoft_fmf_allowed_html()` like the card.
- `[isoft_fmf_download]`, `[isoft_fmf_button]` and the Download Button block did not check `ISOFT_FMF_Category_Pending::hides_download()`.
- `ISOFT_FMF_Category_Folders::move_download_files()` and the Broken Links reassign moved files one by one, so a name clash on a later file left earlier ones moved. Both check every file first; a failed move puts back the files already moved.
- Category rename path rewrite: `SUBSTRING()` counts characters, so the offset uses `mb_strlen()`.
- `blocks/taxonomy-form/index.js` logged debug lines to the browser console on the category screens. The `console.error` lines for a failed mount stay.
- `admin/views/log-viewer.php` checked `isoft_fmf_view_logs` instead of `ISOFT_FMF_Log_Access::can_view()` (not reachable: `render_log()` checked first).

### Improved

- `ISOFT_FMF_Log_Access::page()`: justified `phpcs:ignore` for `PluginCheck.Security.DirectDB.UnescapedDBParameter` on the two log queries, so Plugin Check with experimental checks reports nothing (the two warnings were already in 0.19.3).
- `ISOFT_FMF_Log_Access::page()`: with detailed logging off, users without `isoft_fmf_manage_settings` get `NULL` IP address and user agent, and the search does not match IP addresses.

## [0.19.3] — 2026-11-30

Fixes from a pre-1.0 code review.

### Changed

- The download log (Tools > Download Log, `GET /logs`, the screen's inlined first page, the editor sidebar's log link) is for users with `isoft_fmf_manage_settings` unless the new option `isoft_fmf_editors_view_logs` (Settings > General, off by default) is on. Editors then see only entries of downloads in their assigned categories (`ISOFT_FMF_Category_Acl`). `isoft_fmf_view_logs` still opens Tools and Statistics. New class `ISOFT_FMF_Log_Access` (`can_view()`, `scope()`, `page()`) holds the check and the single log query; `GET /logs` uses the new `log_read_permission()`.

### Fixed

- Category dropdowns in the block editor (download sidebar, Download List, Download Button, Category Grid) sorted terms by their own name with a dash prefix, so subcategories were listed away from their parents. New `blocks/shared/category-picker.js`: tree order, full-path labels, `ComboboxControl` search (case- and accent-insensitive). The Download Button block loaded only the first 100 categories (`per_page: 100`); it now loads all. The Category Grid block accepts any category with subcategories as the parent, not only top-level ones.
- Block-editor (REST) saves did not check the category against the user's assigned categories (`enforce_category_on_save()` reads only the classic form). `rest_pre_insert_isoft_fmf_file` now rejects a category the user cannot write with `isoft_fmf_category_forbidden` (403), before anything is saved. The editor sidebar offers only the user's categories (`window.isoftFmfAllowedCategories`).
- Downloads in a pending category were hidden from the public REST API but not from the site: front-end queries (`pre_get_posts`), the download's own page (404), and the download and bundle handlers (404) now leave them out for users who cannot manage categories. New `ISOFT_FMF_Category_Pending::hides_download()`.
- `ajax_save_order()` checked `edit_posts`; it now reorders only files of downloads the user can edit.
- X-Accel-Redirect sent only the file's basename, so files in category folders failed. `ISOFT_FMF_Download_Handler::internal_path()` keeps the folders and URL-encodes each segment.
- Rate limit: each download restarted the hour, and HEAD requests counted. `ISOFT_FMF_Download_Handler::rate_limited()` anchors the hour at the first counted request and only checks HEAD requests. Counts stored by older versions carry over.
- CSV exports: cells starting with `=`, `+`, `-`, `@`, tab or carriage return get a leading apostrophe (`isoft_fmf_csv_cell()`).
- `ISOFT_FMF_Shortcodes::allowed_html()` lacked `id` and `hidden` on `div`, so download lists showed the agreement text inline and the modal stayed empty.
- Changing `isoft_fmf_archive_slug`, `isoft_fmf_category_slug` or `isoft_fmf_tag_slug` did not queue a rewrite flush (`ISOFT_FMF_Post_Type::queue_rewrite_flush()`).
- Admin links in Tools and the editor sidebar were built from `window.location.origin + '/wp-admin/'`, wrong when WordPress is in a subfolder; they use `admin_url()`.
- The category form and its fields checked `manage_categories` instead of `isoft_fmf_manage_categories`.
- On PHP older than 8.4 (a copy put in place by FTP, or a host moving the site to older PHP) the plugin was a fatal error on every page. The main file now shows an admin notice and loads nothing else.

## [0.19.2] — 2026-11-30

### Fixed

- Downloads list (`edit.php?post_type=isoft_fmf_file`): there were no filter dropdowns, a staple of the download managers Foundation replaces. Added: dropdowns for category (subcategories included; a restricted user sees only their categories), file format (the extensions present in the files table) and file kind (uploaded, external link, remote). A download matches when one of its files has that format and kind. URL parameters `isoft_fmf_category` (slug), `isoft_fmf_format`, `isoft_fmf_kind`; `ISOFT_FMF_Admin_Columns::render_filters()`, `filter_by_files()`.
- The Downloads column was never sortable: the sortable-columns filter was registered as `manage_edit-isoft_fmf_sortable_columns` instead of `manage_edit-isoft_fmf_file_sortable_columns`. It now sorts by `_isoft_fmf_download_count` (downloads without the meta sort as 0), without pinning featured downloads on top.
- The Downloads list showed the category twice: Foundation's Category column and the taxonomy's own "Download Categories" column. `isoft_fmf_category` is registered with `show_admin_column` false.
- Add Link in the Files box said only "Error" when the save failed. It now says whether the site could not be reached (offline) or answered with an error (new strings `linkOffline`, `linkFailed` in `ISOFT_FMF.i18n`).

### Changed

- Tested up to WordPress 7.2.

## [0.19.1] — 2026-11-24

### Fixed

- The block editor's Files panel "Manage files" button did nothing when the meta box pane below the editor was collapsed (WordPress 6.7+ hides it until opened and remembers that per user), when the Files box was folded shut, or when it was switched off under Preferences > Panels. The button now switches the box on, opens the pane (`core/edit-post` preference `metaBoxesMainIsOpen`) and the box, then scrolls to it. If the box is not on the screen at all, it says so in a snackbar.
- The Files box's Add Link button is disabled while the link is being saved, so a second click can no longer add the same link twice, and it never reloads the editor (0.18.0 and earlier reloaded, which prompted about unsaved changes; staying on the page hid the new row, inviting another click).

## [0.19.0] — 2026-11-23

### Removed

Code left from the admin screens that 0.12 replaced, and upgrade steps no wordpress.org install can need (the first release there was 0.10.17). No change to what sites see or store.

- `admin/css/tinymce-modal.css` (nothing loaded it) and the `admin-style.css` rules for the old recover dialog, theming help, log filters, inline external-link form and file action row.
- The `admin_post_isoft_fmf_export_csv` / `_export_json` handlers (`ISOFT_FMF_Export::export_csv()` / `export_json()`). The log screen exports through the `isoft_fmf_action=export_csv|export_json` links, which stay.
- The `admin_post_isoft_fmf_clear_bundle_cache` handler (`ISOFT_FMF_Bundle_Handler::handle_manual_clear()`). Settings uses `DELETE /maintenance/bundle-cache`.
- `ISOFT_FMF_Settings::sanitize_time()`, `::sanitize_link_target()` (use `ISOFT_FMF_Settings_Service`) and `::handle_flush_rewrite()` (use `POST /settings/flush-rewrite`).
- The pre-0.12.0 delegators on `ISOFT_FMF_License_Manager` (`get()`, `get_all()`, `install_missing_seeds()`, `seed_defaults()`, `bust_cache()`, `CACHE_GROUP`). Use `ISOFT_FMF_License_Service` (`get()`, `list()`, ...) or the public `isoft_fmf_*_license()` functions. The class now only adds the Licenses menu.
- Activation no longer checks for the media-library-era `attachment_id` column and options on every version update, and no longer has the pre-0.10.0 access-role backfill.

### Fixed

- Uninstall now also deletes `isoft_fmf_external_link_target`, `isoft_fmf_hot_window` and `isoft_fmf_install_errors`.
- Adding or editing a license with an empty slug was a fatal error: REST calls a `sanitize_callback` with `( $value, $request, $param )`, and `sanitize_title()` returned the request object as its fallback. The slug and URL arguments of `/licenses` and the URL of `/downloads/{id}/files/external` now take the value only. An empty slug is made from the title again.
- Visiting Tools or Broken Links logged `strip_tags(): Passing null` from `admin-header.php`: the hidden Tools sub-pages (`isoft-fmf-stats`, `-log`, `-broken-links`) had no page title. `ISOFT_FMF_Settings::consolidate_tools_menu()` sets it on their `load-` hooks.
- The Files box's Add Link reloaded the whole editor. `wp_ajax_isoft_fmf_add_external` now also returns the new `file`, and the row is added in place.
- Uninstall left the categories and tags (and their term meta) when the plugin was inactive, because the taxonomies were not registered; `uninstall.php` registers them first.
- An uninstall with the plugin still loaded (`wp plugin uninstall --deactivate`) stopped at the category-delete guard after the tables were gone. `ISOFT_FMF_Category_Folders::on_pre_delete()` stands down while WordPress uninstalls Foundation.
- A download's own page (`/downloads/<slug>/`, classic themes) showed only a license set on the download itself, not one inherited from its category. `public/views/download-single.php` now uses `ISOFT_FMF_License_Resolver::effective_license_row_for()`, like the download card.
- The Licenses screen showed every license as the default, and saving an edit made that license the default: its first list came from raw rows, where `is_default` is the string `"0"`. It now has the REST shape (`ISOFT_FMF_Rest_Licenses::prepare_item()`, now public static).
- An uninstall with the plugin loaded logged a database error per download: the tables were dropped before the downloads were deleted. They are dropped after.

## [0.18.0] — 2026-11-21

### Added

- `isoft_fmf_set_download_license( $download_id, $license_id )`: set a download's license (an ID, `ISOFT_FMF_License_Resolver::INHERIT` to follow the category, or 0), validated, with the effective license recomputed and returned. Feature `download_license`.
- `isoft_fmf_resolve_public_remote_file( $file_id, $range, $head )` and `isoft_fmf_range_counts( $range )`, for a headless gateway that serves remote files: the anonymous-visitor rule plus `isoft_fmf_resolve_remote_file` as user 0, with the answer cleaned the same way as in the download handler (`ISOFT_FMF_Download_Handler::resolve_remote()`, now shared). Does not count. Feature `public_remote_file`.

### Fixed

- **The editor's download fields were never shown or saved (since 0.12.0).** The block editor's sidebar (Version & License, Access, Featured, external links only, author, licence agreement) reads and writes post meta over REST, but `isoft_fmf_file` did not support `custom-fields`, so WordPress left `meta` out of the REST response and ignored it on save: editors saw defaults, and their choices were dropped with a 200. The post type now supports `custom-fields`. After a REST save (`rest_after_insert_isoft_fmf_file`) the effective access role and license are worked out again and `isoft_fmf_content_changed` fires, since meta is written after `save_post`. The fields now have sanitizers (text, `wp_kses_post`, `esc_url_raw`; the access role must be one of `ISOFT_FMF_Meta_Fields::ACCESS_ROLES`, else it is stored as `administrator` (an unknown role already let no visitor in); the license must be an ID, -1 or 0), and writing one needs `edit_post` on that download. `_isoft_fmf_download_count` and `_isoft_fmf_is_hot` can be written over REST only with `isoft_fmf_manage_settings`. The block editor sends every field on each save, and WordPress checks the capability for a field with no stored row, so a non-administrator's save of a never-downloaded download would fail and skip the after-save step: `ISOFT_FMF_Meta_Fields::guard_rest_meta()` (`rest_request_before_callbacks`) drops an unchanged `_isoft_fmf_download_count` / `_isoft_fmf_is_hot` from such a request (absent counts as 0 / false), while a changed one is still refused. A REST save that changes `_isoft_fmf_license_id` to a license that does not exist gets `400 rest_invalid_param`.
- `isoft_fmf_create_draft_download()` turned `license_id` -1 (inherit) into license 1, and left the cached effective license stale when `license_id` was given.

## [0.17.1] — 2026-11-20

### Fixed

- **Tools > Statistics showed old numbers.** The overview is cached for 5 minutes (`isoft_fmf_stats_overview`), and only a logged download or a permanent delete cleared it, so adding, removing or publishing files left it stale and Refresh read the same cache. It is now cleared on `isoft_fmf_content_changed`, `save_post_isoft_fmf_file` and `deleted_post` (`ISOFT_FMF_Post_Type::forget_stats()`).
- Total files and total size count only rows whose download still exists.
- **A held file gave a bare 403.** A file marked unavailable (`isoft_fmf_set_file_unavailable()`, by an administrator or an extension) now gets the same "temporarily unavailable" page as a missing file, with 503 and `Retry-After: 3600`, instead of `wp_die()` with the label and 403. The overridable method `remote_unavailable()` is now `show_unavailable()`.
- **HEAD requests counted as downloads.** Link checkers and link previews raised the counter. A HEAD request is never counted (local, remote or external). PHP serving sends the headers without the body; for a remote proxy the `stream` callable is not called, and `isoft_fmf_resolve_remote_file` gets `$context['head']`.

## [0.17.0] — 2026-11-19

### New

- **Licenses and external links for importers.** `isoft_fmf_find_license()` and `isoft_fmf_create_license()` (feature `license_api`): find by slug, title or address, create without ever becoming the default, and a taken slug returns the existing ID. `isoft_fmf_add_external_link()` (feature `external_link`) adds a link row to a download; only http and https addresses with a host.
- **Resumable downloads.** With the PHP serve method, a single `Range` request gets `206 Partial Content` (feature `range_requests`). Whole downloads send `Accept-Ranges: bytes` and `Last-Modified`; `If-Range` with any other date gets the whole file, so a changed file is never spliced. Several ranges or a malformed header get the whole file; a range past the end gets 416. X-Sendfile and X-Accel-Redirect leave ranges to the web server, as before.

### Changed

- A local download is counted only when it starts at the first byte, as remote files already were. A resumed or segmented request (`Range` past byte 0) was counted as a new download every time.
- Category names longer than 200 characters as stored are refused with `isoft_fmf_invalid_category` and a message giving the limit, on every path (`pre_insert_term`), instead of WordPress's "Could not insert term into the database."
- `docs/PUBLIC-API.md`: a Needs attention source's `count` must be the total its `items` can return.

## [0.16.0] — 2026-11-11

### New

- **Public API for importers.** `isoft_fmf_create_category()` (feature `create_category`) creates a category and its folder with its access role, license and pending state, and refuses an unknown role instead of leaving the category open. `isoft_fmf_create_draft_download()` takes an optional `slug` (feature `draft_slug`), made unique at creation because WordPress does not do that for drafts. `isoft_fmf_set_download_count()` (feature `set_download_count`) sets a file's counter absolutely and refreshes the download's total without writing log rows. All three do nothing until called.
- **Needs attention screen.** New `ISOFT_FMF_Attention` and submenu under Downloads: missing files, categories waiting for approval, tasks that stopped early and files marked unavailable, in one place. Other plugins add lists with `isoft_fmf_register_attention_source()` (feature `attention_screen`), with paging, counts and actions. Item text is escaped as plain text, and a callback that throws cannot break the screen. The menu number shows open items and disappears at zero, and replaces the Tools number for people who can open the screen. Unavailable files are listed but not counted.
- **Remote files.** New `file_type` `remote` (schema change to the `isoft_fmf_files` ENUM): the row holds no path or URL. `isoft_fmf_attach_remote_file()`, `isoft_fmf_update_remote_file()`, and the filter `isoft_fmf_resolve_remote_file`, which runs after every access check and answers with a redirect or a proxied stream (feature `remote_files`). No answer means the unavailable page. A range request past byte 0 is not counted. Remote files stay out of ZIP bundles, and blocked file types are refused by name. Does nothing until a plugin creates such a file.
- **`isoft_fmf_user_can_write_category()`** is public.
- **Stopped tasks can be dismissed** on that screen. Site Health keeps the full history (`ISOFT_FMF_Task_Budget::open_stops()`, `dismiss_stop()`).

### Changed

- Tools > Statistics total size counts local files only.
- The missing-file count (Needs attention, Tools, Broken Links) drops as soon as a missing file is removed in the Files box or resolved in Broken Links. `isoft_fmf_missing_count` was only cleared by the integrity check, so the number could stay for up to 5 minutes.
- `isoft_fmf_create_draft_download()` recomputes the effective role after writing `access_role`. It was computed before the role was saved.
- `tests/PublicApiContractTest.php` now exists, as `docs/PUBLIC-API.md` always said it did: every `isoft_fmf_` name in that document must exist in the code.

## [0.15.1] — 2026-11-09

### Fixed

- **The proxy notice ends once a Client IP source is chosen in Settings.** The notice hides when `isoft_fmf_client_ip_mode` exists, but on a site that had not chosen yet the Settings form showed the unset option as "Trust every header" (its default) and saves only changed fields. Leaving or picking that entry, or filling in Trusted proxies alone, never wrote the option, so the notice stayed until dismissed. The form now shows "Not chosen yet (trusts every header)" for an unset source, so every real choice is saved, and filling in Trusted proxies while nothing is chosen selects "Other reverse proxy".

## [0.15.0] — 2026-11-07

### New

- **Heavy work stays within limits.** New `ISOFT_FMF_Task_Budget`: a time budget (default 20 s, never past 60% of `max_execution_time` from the request start) and a memory ceiling (80% of `memory_limit`), filterable per task with `isoft_fmf_task_budget`. `guard()` contains any `Throwable`; `report()` records a stop. Stops fire `isoft_fmf_task_stopped( $task, $reason, $detail )`, are kept (latest 20, option `isoft_fmf_task_stops`) and listed under Tools > Site Health > Info, and queue one admin notice per task and reason. Feature `task_budget`, so extensions can use it.
- **ZIP bundle caps.** `isoft_fmf_bundle_limits` (default 100 files, 512 MB; 0 = no limit) and `isoft_fmf_bundle_fits()`. Over the limit the Download all button and the public API's `bundle_url` are not offered, the download's edit screen tells the editor so in the Files box (`isoft_fmf_bundle_limit_note()`), and a direct request is refused (422). Building also stops (503, reported) when the temp folder lacks room. Already-compressed formats (PDF, images, Office, archives, media) are stored, not deflated, which saves most of the CPU a bundle costs.

### Changed

- **PDF thumbnails render in the background, under resource limits.** The upload schedules a one-off `isoft_fmf_pdf_thumbnail` cron event instead of rendering in the upload request. The render sets Imagick limits for memory, map, disk, time, width and height (`isoft_fmf_pdf_thumbnail_limits`; restored afterwards, so other image work is unaffected) and skips PDFs over 200 MB. A failed or refused render is reported; the upload is never affected. `isoft_fmf_pdf_thumbnail_async` (false) renders inline for sites without WP-Cron. The thumbnail hooks are now registered on every request, so uploads through the REST API get thumbnails too (before, only admin-AJAX uploads did).
- **The integrity check runs in slices.** It no longer removes PHP's time limit (`set_time_limit( 0 )`). It checks files in id order within the task budget, saves its position (`isoft_fmf_integrity_progress`) and continues in a cron run 30 s later (`isoft_fmf_integrity_continue`) until done; the summary notice and `isoft_fmf_integrity_check_complete` fire once at the end. "Run integrity check now" says when the check continues in the background. `ISOFT_FMF_File_Integrity::progress()` reports a scan in progress.
- **The Broken Links search for a missing file is bounded.** `find_by_inode_anywhere()` and `find_by_hash_anywhere()` walk the whole storage tree; they now stop at the budget (shared by both passes in `find_anywhere()`), report it, and return null, instead of holding the dialog until PHP times out.

### Fixed

- **Lists, buttons and the agreement dialog are styled and work wherever they are shown.** The public CSS and JS loaded only when the shortcode or block was in the current post's content, or on Foundation's own pages. Content placed through a page builder's saved templates, global widgets, theme builder parts (header, footer, single, archive), loop items or popups, or on a page whose builder data was written without the editor, rendered unstyled, and a download that needs licence agreement had no working dialog. Now every Foundation shortcode and the download-button block enqueue the assets when they render (`ISOFT_FMF_Shortcodes::enqueue_public_assets()`, idempotent; WordPress prints late styles in the footer), and Elementor's editor preview loads them too (`elementor/preview/enqueue_styles`). The head check stays, so pages that visibly hold Foundation content are styled from the first paint. New filter `isoft_fmf_needs_assets( $needs )` forces head loading. Pages with no Foundation content still load nothing.
- **Task stop notices fold like the integrity summary.** A repeat of the same task and reason, unseen, updates the queued notice with the latest detail and "(3 times since your last visit.)" instead of being dropped, using the keyed notices from 0.14.3 (`isoft_fmf_notify_admin( ..., $key, $data )`, `isoft_fmf_queued_notice()`).
- **The "missing from disk" notice shows its link as a link.** Queued admin notices were printed with `esc_html()`, so the integrity check's "Review on Broken Links screen" appeared as raw `<a href=...>` text (since 0.4.6). Notices now pass through `wp_kses()` allowing only `a[href]`.
- **PDF thumbnails of pages without a painted background are white, not black.** `render()` converted to JPEG without flattening the alpha channel, so a transparent page (most office and browser exports) came out black with its text invisible (since 0.4.6, on any host with Imagick). The page is now flattened onto white (`ALPHACHANNEL_REMOVE`, falling back to `LAYERMETHOD_FLATTEN`).
- **A thumbnail render the server kills is reported.** A render ended by PHP's time or memory limit, or a killed worker, left no trace, because a fatal error cannot be caught. Each render now records a mark in `isoft_fmf_pdf_thumbnail_running`; a shutdown handler reports a fatal error as a `pdf_thumbnail` stop with reason `time` or `memory`, and a mark left for 10 minutes (`STALE_AFTER`) is reported on the next admin page or render with the new reason `killed`. Imagick's own time limit is also capped to the task budget's remaining time, so ImageMagick gives up first where it can.
- **A thumbnail render no longer leaves Imagick with zero limits.** `render()` restored the previous resource limits with `(int)`, but `Imagick::getResourceLimit()` returns "unlimited" as a float above `PHP_INT_MAX`, which casts to 0. Every later Imagick call in the same process (WordPress's own image sizes included) then failed with "time limit exceeded". Unlimited is now restored as `PHP_INT_MAX`, and as one year for time, because ImageMagick treats a time limit near `PHP_INT_MAX` as already exceeded. Found by CI before release; the limits are new in 0.15.0. CI now lets ImageMagick read PDFs, so a real render (a page without a painted background comes out white) is tested.
- **No scheduled event outlives the plugin.** Deactivation did not unschedule the nightly integrity check (`isoft_fmf_integrity_check`), and uninstall cleared no events, so it stayed in cron forever. Deactivation now unschedules it, and uninstall clears every Foundation event whatever the delete-data setting.
- **Deleting a download deletes its files (DL-1).** `before_delete_post` only cleared stats and log rows, so a permanently deleted download left its stored files on disk and its rows in `isoft_fmf_files` (counted in Statistics, still in the category folder). Each file now goes through `ISOFT_FMF_Files_Service::delete()`, the same path as Remove: the row, and the stored file unless another row uses it or `isoft_fmf_delete_file_from_disk` returns false. Moving to the Trash keeps everything. Affected every earlier release.
- **A file left behind by an earlier delete can be linked again (DL-2).** From Folder offered it, but linking answered "This file is already registered." and nothing in the admin could remove it. `import_from_disk()` now drops a row whose download no longer exists and registers the file, which can then be removed like any other.
- **The category list's quick Delete says why it was refused (DL-3).** The AJAX guard answered `0` and queued the reason for the next page, so the row just stayed. It now answers with a JSON error, and a small script on the category list shows the reason above the table, the same message as the edit screen's Delete.
- **Uninstall with "delete data" removes `isoft_fmf_category_children`** (WordPress's hierarchy cache for the category taxonomy), which was left behind.

## [0.14.3] — 2026-11-07

Hotfix on top of 0.14.1. 0.14.1 was not published on wordpress.org, so this is the release after 0.14.0 and carries 0.14.1's changes. 0.14.2 was a test build only and is not released; its page builder work ships in 0.15.0.

### Fixed

- **The nightly integrity check no longer posts a notice when it found nothing.** Every run with files to check queued "File integrity check: 0 healed, 0 relinked, 0 still missing.", so a site nobody logged in to for weeks greeted the next admin with a wall of identical notices. The summary is now queued only when something was healed, relinked or is missing; the last run is still shown on the Maintenance tab, and "Run now" keeps its own message. A summary nobody has seen yet absorbs the next run instead of queuing another: healed and relinked add up, "still missing" is the latest count, and the notice says how many runs it covers ("File integrity check, 5 runs since your last visit: ..."). A file that stays missing therefore gives one notice, not one per night. `isoft_fmf_notify_admin()` gains optional `$key` (one queued notice per key) and `$data` arguments, new `isoft_fmf_queued_notice( $key )` returns the unseen one, and the queue keeps the latest 20 notices.
- **Agreeing to a licence now starts the download.** Since 0.10.18 the dialog's Download link did nothing: the capture-phase click guard that keeps theme ajax-navigation away from download links (`public-script.js`) also caught the dialog's own link, which carries `.isoft-fmf-download-btn` for styling, and stopped its click before the link's handler ran, so the browser only followed `href="#"`. The guard now skips links inside `#isoft-fmf-agree-overlay`. With the click let through, the link's handler turned out to read the address only after `closeModal()` had cleared it, so it navigated to `''` and reloaded the page; it now reads the address first. Covered by a jsdom test (`npm run test:js`, run in CI) that checks the address the dialog navigates to.
- **The agreement dialog opens above page builder popups.** It shared `z-index: 9999` with Elementor popups, which are added later in the page, so a download clicked inside a popup opened its dialog behind it. The overlay now moves to the end of `<body>` when it opens and uses `z-index: 100000`. Outside the popup, every click in the dialog counted as an outside click for Elementor Pro's popup (its listener runs on `window` in the capture phase), so ticking the box, Cancel or Escape closed the popup underneath. When the dialog opens from an Elementor Pro popup, it now adds `#isoft-fmf-agree-overlay` to that popup's `hide.ignore` selector, as Elementor Pro does for its own date picker, and Escape inside the dialog no longer reaches `window`. Without Elementor Pro this does nothing.

## [0.14.1] — 2026-11-02

### Changed

- **Deleting a file removes it from storage too.** Until now Delete removed only the file's entry, and the file itself stayed in the download folder with no way to remove it from the admin. Now the stored file goes with it, unless another entry still uses the same file. Sites whose storage is a mirror owned by another system can keep the old behaviour with the filter `isoft_fmf_delete_file_from_disk`. New action `isoft_fmf_file_removed_from_disk( $rel_path, $file_id, $download_id )`. Broken Links "Detach" still removes only the entry.
- **A category can be deleted only when nothing is left in it, and then its folder goes too.** Deleting is refused while the category has downloads, subcategories, or anything in its folder: files that arrived by sync or upload outside WordPress, files of downloads in the Trash, unfinished transfers. The message names what is left. Otherwise the folder is removed with the category (system files such as `Thumbs.db`, `.DS_Store` and `desktop.ini` do not count; filter `isoft_fmf_category_folder_clutter`). If the folder cannot be removed at that moment, the category stays as well. Before, the category was deleted and a non-empty folder was left behind with a warning, and deleting a parent category left its subcategories' folders inside a folder that no longer matched the tree.

### Fixed

- The public REST API no longer returns the address of an external link that is marked unavailable, matching the download card.

## [0.14.0] — 2026-10-22

### Security

- **File edits, deletions and reordering are limited to the download being edited.** The file routes checked permission on the download in the request but did not confirm the file belonged to it, so a user allowed to edit one download could change files of another, including in categories their category restrictions exclude. A file of another download now answers like a missing one. Reported privately by the headless partner project.
- **Import from disk only registers untracked files from the download's own category folder.** It accepted any path inside storage, which let a user restricted to one category register files from another category's folder (or cached ZIP bundles) under their own download. Files already registered to a download are refused too.
- **Script and server-configuration file types are refused on every upload, import and attach, whatever the allowed-extensions setting says** (`php` and its variants, `phtml`, `phar`, `shtml`, `cgi`, `pl`, `py`, `asp`, `aspx`, `jsp`, `.htaccess`, `.htpasswd`, `.ini`). Before, an empty allowed-extensions list switched the extension check off.
- **Download storage is guarded on every web server.** Besides the `.htaccess` (Apache, LiteSpeed), activation now writes a `web.config` (IIS) and an `index.php`. Servers that read neither (nginx, Caddy, FrankenPHP) need one configuration rule: a new **Site Health** test requests a probe file from storage by URL and reports critical, with the rule for nginx and Caddy, when the folder is directly reachable. Documented in the readme.

Public API for extensions. Everything is a new function or a hook with no default callback, so an existing site behaves exactly as before. The full list, with the compatibility promise, is in `docs/PUBLIC-API.md`.

### New

- **`isoft_fmf_attach_file( $download_id, $source_abs, $args )`** puts a file that already exists on the server into the download's category folder and registers it. Modes `copy`, `move` (source removed only after the row is saved) and `in_place` (file already sits directly in the category folder; renamed to its sanitized name on disk if needed). A name clash returns `isoft_fmf_filename_collision`; symlinks and non-regular files are refused. PHP only, not reachable over REST.
- **`isoft_fmf_pre_attach_file` filter** lets an extension refuse a file before it is stored, on every way of adding or replacing content: the upload form, `isoft_fmf_attach_file()`, import from disk and the Broken Links reupload. On the upload form it runs on the PHP temp file, before the file is copied into the public uploads directory. A refusal without a status becomes HTTP 422. No callback, no change.
- **`isoft_fmf_file_replaced( $file_id, $download_id )`** action after a stored file's content is replaced on purpose (Broken Links reupload).
- **`isoft_fmf_file_exists_by_hash( $sha256 )`** returns the ID of a stored file with that SHA-256, or 0.
- **`isoft_fmf_get_local_files( $after_id, $limit )`** pages local file rows in ID order (id, download id, absolute path, hash, size, missing flag) for extensions that sweep storage.
- **`isoft_fmf_category_for_folder()`** and **`isoft_fmf_file_for_path()`** look up the category that owns a storage folder and the file registered at a path. A new index on `file_path` keeps the second one fast; it is added on update.
- **Pending categories.** `isoft_fmf_set_category_pending()` / `isoft_fmf_category_is_pending()`. A pending category and everything beneath it is hidden from visitors in category lists, shortcodes, blocks, the public REST API, a download's category list, the category archive (404) and sitemaps. Category managers, cron and WP-CLI still see it. The category list in the admin gets a Status column and an Approve action. Approving does not publish downloads. Existing categories are unaffected. New `isoft_fmf_category_pending_changed` action; `isoft_fmf_content_changed` now also fires with type `category`.
- **`isoft_fmf_create_draft_download()`** accepts an optional `post_date` (`Y-m-d H:i:s`, site time).
- **`isoft_fmf_admin_parent_slug()`** returns the Downloads menu slug for extensions that add submenus.
- **`isoft_fmf_accept_file_content( $file_id )`** accepts a stored file's current content as its new baseline (re-hash, save hash and size) after an approved replacement on disk, so integrity checks stop flagging it. Runs the veto first; fires `isoft_fmf_file_replaced` only when the content changed. Until now there was no way to do this, so a legitimate out-of-band replacement stayed a mismatch forever.
- **`isoft_fmf_relink_file( $file_id, $new_rel_path )`** points a file row at where its file was moved inside storage. It reuses the Broken Links reassign recovery (now shared with it): a move within the category folder updates the row, a move into another category's folder moves the download and its other files there.
- **Unavailable files.** `isoft_fmf_set_file_unavailable()` / `isoft_fmf_file_is_unavailable()` hold a file back without deleting it: it stays listed with a passive label instead of a button, the download handler refuses it, ZIP bundles skip it, and the public API reports `unavailable` with no download link. New setting **Settings > Display > Text for files that cannot be downloaded right now** (default "Temporarily unavailable"), also used for files missing from disk. New `isoft_fmf_file_availability_changed` action. A new `is_unavailable` column is added on update.

- **One rule for "public".** `isoft_fmf_download_is_public()`, `isoft_fmf_category_is_public()` and `isoft_fmf_public_file()` answer whether an anonymous visitor may see a download or category, or download a file (and where it lives), with the whole rule: status, password, access role, pending categories, unavailable and missing files, "external links only". Headless front ends and extensions call these instead of re-implementing the rule.
- **Feature detection.** `isoft_fmf_features()` / `isoft_fmf_has_feature()` in PHP, and `GET /public/info` (version, API level, the same feature list) for clients outside WordPress; the endpoint exists only while the public API is on. Filter `isoft_fmf_features`.
- **Thumbnail sizes in the public API.** `thumbnail.sizes` lists every generated size plus `full` (width, height, mime type, URL), shaped like WordPress' `media_details.sizes`, so front ends can build `srcset`.
- **Public API**: categories carry `path` (slug chain, same as folder and archive URL); downloads under a pending category are left out (lists keep correct totals, singles answer 404); download content is rendered with the download as the global post, so blocks and shortcodes inside it see the right post.

### Changed

- **`isoft_fmf_content_changed` is now the one change hook.** It also fires when a download is saved, trashed or deleted, when categories or tags are created, edited or deleted (including Foundation's term meta such as icon, order and access role), and when terms are assigned. Static builds and caches no longer need to listen to WordPress's post and term hooks as well. Type `tag` is new.
- The Broken Links screen's category-for-folder lookup walks the slug chain instead of loading every category.

### Security (continued)

- Path checks on stored files (download handler, ZIP bundles, import from disk) now compare on a directory boundary. Before, a sibling folder such as `isoft-fmf-files-backup` passed the check for `isoft-fmf-files`.
- The upload form's file size is now measured from the stored file instead of taken from the browser.

### Documentation

- `docs/PUBLIC-API.md`: the public API, including that a drive mounted at the storage root or at a category folder is supported while a symlink leading out of storage is not. A test fails if the document names something the code no longer has.

## [0.13.0] — 2026-10-17

Headless readiness. Foundation can now sit behind a headless or statically generated frontend, a CDN, or a full-page cache without losing working download links, download counts, or the license audit trail. Everything is opt-in or additive; an existing site behaves exactly as before after updating.

### Security

- **Visitor IP addresses can no longer be faked.** `isoft_fmf_client_ip()` used to believe `CF-Connecting-IP`, `X-Forwarded-For` and `X-Real-IP` from anyone, so the per-IP download limit could be dodged, or another visitor's allowance used up, by sending a made-up header. A forwarding header is now believed only when the connection itself comes from a proxy the site trusts. New setting **Client IP source** (Settings > Security): *Direct connection*, *Cloudflare* (`CF-Connecting-IP`, only when the connection comes from a Cloudflare address), *Other reverse proxy* (`X-Forwarded-For` read right to left past the **Trusted proxies** you list), or *Trust every header* (the old behaviour). New installs start on Cloudflare when the activating request demonstrably came through it, otherwise on Direct. Existing sites keep the old behaviour until the owner chooses; an admin notice on the dashboard, Plugins and Downloads screens explains why and offers a one-click switch to the mode this request suggests.
- The Cloudflare address list ships with the plugin and the plugin never fetches it from anywhere. Ranges Cloudflare adds later can be supplied with the `isoft_fmf_cloudflare_ranges` filter until the next plugin update.
- IPv6 visitors are rate-limited per /64 (the block one visitor controls), so rotating through addresses does not dodge the limit. IPv4 is unchanged.
- The download log and the rate limiter now share one resolver (`ISOFT_FMF_Client_Ip`); the new `isoft_fmf_client_ip` filter lets hosts with another proxy setup adjust the result.

### New

- **Cache-friendly download links (opt-in).** Setting `isoft_fmf_cache_friendly_links` (Settings > Security, default off). When on, public, published, non-password downloads and bundles are linked without a nonce, so cached pages, CDNs and static exports keep working links; restricted, password-protected, unpublished and unknown downloads always keep it. While on and no hourly limit is configured, `isoft_fmf_effective_rate_limit()` applies a default limit per IP per hour: setting `isoft_fmf_cache_friendly_rate_limit` (Settings > Security, default 120, `0` disables), then filter `isoft_fmf_cache_friendly_default_rate_limit`. The `isoft_fmf_download_requires_nonce` filter has the last word either way. `isoft_fmf_get_download_url()` takes an optional `$download_id` to skip a lookup.
- **Public read-only REST API (opt-in).** Setting `isoft_fmf_public_api_enabled` (Settings > Advanced, default off; filter `isoft_fmf_public_api_enabled`). When off the routes do not exist. `GET /isoft-fm-foundation/v1/public/downloads` (filters: `category` with `include_subcategories`, `tag`, `search`, `page`, `per_page` up to 100 via `isoft_fmf_public_api_max_per_page`, `orderby` date / modified / title / menu_order / downloads, `order`), `GET /public/downloads/{id}`, `GET /public/categories`. Filtered for the requesting user by the same access rules as the frontend (SQL-level, so totals and pagination are right, plus a per-item check). Restricted downloads return the same 404 as missing ones; server paths are never exposed; category post counts are omitted; children of a hidden category are hidden (`isoft_fmf_public_category_visible`); category `folder` paths are off unless `isoft_fmf_public_api_include_folder`. Anonymous responses send `Cache-Control: public, max-age=<ttl>` — setting `isoft_fmf_public_api_cache_ttl` (Settings > Advanced, default 300, `0` = never cache), then filter `isoft_fmf_public_api_cache_ttl`. Responses to logged-in users, and to requests that carry credentials WordPress itself doesn't see (HTTP basic auth in front of a hidden backend, Cloudflare Access), send `private, no-store`, so a shared cache never stores them. File rows for a page of results load in one query. Each download carries `gate` (the agreement a visitor must accept before any file link — `{ type: 'agreement', title, text, license_id }` or `null`; clients must honour it), `changelog` and `external_only` (local copies are then not listed, same as the download card). A download whose own role makes it visible while its category is hidden does not name that category. Each route publishes a JSON schema (`OPTIONS`). Downloads carry `gates`, an ordered list a client must clear before showing file links (currently an optional agreement; empty when nothing is required). Integrations can use the `isoft_fmf_public_api_query_args` and `isoft_fmf_public_api_download` filters instead of wrapping the API. `ISOFT_FMF_Rest_Public`.
- **`isoft_fmf_record_download( $file_id, $context )`** records a download served elsewhere: log row, the daily bucket for the download's own date, and counters. Context keys: `time` (validated, never in the future), `user_id`, `ip`, `user_agent`, `referer`, `source` (`[a-z0-9_-]`, 32), `license_id` (the license that governed the download at the time) and `idempotency_key` (a repeat for the same file and key writes and counts nothing and returns the first row id; the key lives on the log row, so this holds only while logging is on and until the retention purge removes the row, and reporters should retry well inside that period). Passing a key, even as `null`, overrides the current request, so an importer never stamps its own IP or user on a visitor's download. The built-in handler, including external links (previously logged but not counted), goes through the same function. `isoft_fmf_log_entry_data` and `isoft_fmf_download_logged` receive the context as an extra argument.
- **`POST /isoft-fm-foundation/v1/files/{id}/record`** exposes the same call over REST for edge servers and static hosts. Requires the new `isoft_fmf_record_downloads` capability (administrators have it; give a reporter account only this one so its credential cannot change settings). Returns 201 with the log id, or 200 with `duplicate: true` for a repeated `idempotency_key`. `ISOFT_FMF_Rest_Record`.
- **`isoft_fmf_content_changed` action** (`'download' | 'license'`, ID) from every write path WordPress's post / term hooks don't cover: files added, edited, reordered or removed; broken-link repairs and integrity-scan status changes; licenses created, updated or deleted. Download counters deliberately don't fire it. Wrap bulk work in `isoft_fmf_suspend_content_changed()` / `isoft_fmf_resume_content_changed()` to get a single `( 'bulk', 0 )` event instead of one per change.
- **`isoft_fmf_content_disposition()`** builds RFC 6266 `Content-Disposition` values (ASCII fallback via Cyrillic transliteration plus `filename*=UTF-8''...`; control characters and quotes cannot reach the header). The download handler uses it.
- **`isoft_fmf_get_settings( $refresh )`** can re-read the options within a request.
- **`isoft_fmf_agreement_for( $download_id )`** — the agreement a visitor must accept (title, HTML text, license id) or `null`. The download card, the download button shortcode and the public API all use it, so the three can no longer disagree.

### Database

- `isoft_fmf_download_log.idempotency_key VARCHAR(64) NULL` plus a unique key on (`file_id`, `idempotency_key`). Added by `dbDelta` on update; NULLs never collide, so existing rows are unaffected.

### Fixed

- The list / grid shortcode wrapper `.isoft-fmf-list-wrap` no longer inherits the category card icon styles (flex layout, 64x64 size, centred margin) from a mis-grouped CSS selector (#58).
- CSV exports pass the `$escape` argument to `fputcsv()` explicitly (PHP 8.4 deprecation); output is unchanged.

### Changed

- Tested up to 7.1.

## [0.12.0] — 2026-07-17

The React admin rewrite. Every I-Soft File Manager: Foundation admin screen (Statistics, Download Log, Broken Links, Settings, Licenses) is now a Gutenberg-native React app running on a shared REST API. The result: instant navigation between the Downloads pages after first load, a redesigned Downloads sidebar (Licenses, Tools, Settings), a rebuilt Broken Links recovery flow, and a lot less code churning in the background on every request.

If you're coming from 0.11.0, nothing in your data changes. Existing downloads, categories, files, licenses, logs, and per-user category permissions are preserved. The upgrade runs a one-shot database migration to reduce every multi-category download to its oldest assignment (the filesystem-as-source-of-truth architecture only ever honoured the first category); the migration logs its result count and is idempotent.

### New

- **Reorganised Downloads menu.** Sidebar collapses to: All Downloads, Add New, Categories, Tags, Licenses, **Tools**, Settings. Statistics, Download Log, and Broken Links move under a single **Tools** page as horizontal tabs. Old direct URLs (, , ) still resolve so bookmarks and inbound links keep working.
- **Editor sidebar for downloads.** The download post-edit screen now runs on the block editor. Version, license, changelog, author, agreement gate, and access role live in a right-hand sidebar. The classic multi-category checkbox picker is replaced by a single-select dropdown (matches the one-folder-per-download filesystem model).
- **DataViews-powered Download Log and Broken Links.** Server-side pagination, per-download filter, live search, sortable columns, and 300 ms debounced typing so the table stays responsive under load.
- **Broken Links recovery modal.** Per-row Recover action opens a modal with the same seven paths that existed before (relink, move back, reassign, split, reupload, detach) but on a clearer flow that shows where the file was found vs. where it was expected, and closes immediately on success.
- **Statistics dashboard rewrite.** Same KPI cards, 30-day bar chart, and Top-N tables, now with a Refresh button and a five-minute cached backend.
- **Schema-driven Settings.** Six sub-tabs (General, Display, Security, Advanced, Maintenance, Extensions) on a horizontal tab strip. Per-tab Save Changes button, dirty-diff guard, and only-changed-fields writes.
- **Category icons.** Category admin gets a small icon picker (dashicon name, image URL, or  shortcode) and the front-end category grid renders whichever is set, falling back to a bundled default SVG.
- **Public REST API.** Every admin surface reads and writes through . Extensions and integrations can now consume or replace the entire admin without touching WordPress hooks.
- **Batched log-retention purge.** Cleanup runs in 5,000-row batches so a large delete no longer locks the log table on busy sites.

### Faster

- **Single admin bundle.** All React admin surfaces load from one JavaScript file instead of five per-page bundles.  is bundled once, not twice.
- **Zero-fetch first paint.** Every page load ships its initial data inline (log rows, license table, current setting values, stats overview) — no extra REST round-trip before the screen renders.
- **Lazy per-section hydration.** Only the section you land on computes its data server-side; sibling sections load on first visit.
- **Lighter frontend.** REST controllers, admin classes, and legacy handlers only load when they're actually needed. Frontend requests no longer pay for the admin layer.
- **Object-cache-aware access control.** The per-user category permission set is cached under  group; with Redis / Memcached / APCu it survives across requests.

### Changed

- **Licenses admin.** The Licenses submenu sits under Tags (was appended at the bottom of the Downloads menu). Category, Tags, and Licenses now read as a visual group.
- **Files metabox stays.** The file management UI on the download edit screen is unchanged in this release — the jQuery-based uploader with drag-reorder and inline edit continues to work exactly as before.
- **Category assignment is single-select.** The 0.11.0 known issue where the checkbox UI let admins pick multiple categories but the filesystem only honoured the first is resolved. Existing multi-category downloads are migrated to their oldest assignment on upgrade.
- **PDF thumbnails now default off.** Turn on per-install after confirming Imagick is available on your host.
- **Broken Links integrity panel** stays as a PHP fragment above the React table (server-side lock state and admin-post trigger; not a REST/list surface).

### Removed

- All 14 legacy admin AJAX handlers, the classic-editor TinyMCE shortcode inserter, two  subclasses, and the pre-React PHP fallback forms. Everything now flows through REST.
- The classic-editor meta boxes for Version & License and Statistics on the download edit screen — the editor sidebar owns those.

### Upgrade notes

- **Backup before upgrading.** This is a large rework of the admin layer. Existing data and settings are preserved, but a rollback to 0.11.0 is a full downgrade — please install on a staging site first if you can.
- **Database migration runs on activation.** Multi-category downloads collapse to the oldest assignment. The migration is idempotent and logged to a transient visible on the Maintenance tab.
- **New minimum: WordPress 6.7 and PHP 8.4.** Unchanged from 0.11.0.

## [0.11.0] — 2026-06-21

### Added

- **Category-level default license with file inheritance.** Categories now carry a `_isoft_fmf_cat_license_id` term meta (registered in `ISOFT_FMF_Taxonomy::register`); a new "Default License" dropdown on the category Add/Edit screens picks from the same `wp_isoft_fmf_licenses` table the per-download dropdown uses. The per-download license picker on the Version & License meta box gains an "— Inherit from category —" option (sentinel value `-1`, validated against `ISOFT_FMF_License_Resolver::INHERIT` in the admin save handler — `absint()` would silently coerce -1 to 0 and lose the inherit signal). When inherit is selected the resolver walks the download's assigned categories in assignment order and uses the first non-zero category license. First-found (not most-restrictive) because licenses aren't a gradient — CC BY isn't "more restrictive" than CC0.
- **`ISOFT_FMF_License_Resolver`** — new class mirroring `ISOFT_FMF_Access_Control`'s shape. Caches the resolved license id in `_isoft_fmf_effective_license_id` post meta; busted on `save_post_isoft_fmf_file`, `set_object_terms`, and category-edit (via static `on_category_edited()` called from `class-taxonomy.php`'s save handler). Backfills on-demand for pre-0.11.0 data via `effective_license_for()`. `effective_license_row_for()` returns the hydrated license row for render paths that need title/URL.
- **Two new seeded licenses.** Public Domain — Serbian Law (Art. 6 ЗАСП) with bilingual Serbian + English text covering municipal acts that are PD by operation of law (not by author release like CC0). Creative Commons BY-SA 4.0 with the standard summary + URL. Both ride alongside the existing Public Domain (CC0-style), All Rights Reserved, CC BY 4.0, and Official Use Only — six total seeded.
- **"Restore seeded licenses" admin button** on Downloads → Licenses. Add-only by slug — never overwrites existing rows. Doubles as the delivery channel for future plugin releases that ship new seeded entries. Refuses to overwrite existing slugs because that would retroactively change the license a previous download was served under, which is exactly the legal-trail-corruption scenario the next item exists to prevent.
- **`license_id_at_download` column** on `wp_isoft_fmf_download_log`. The logger resolves the effective license at the moment of serving and persists it on the log row. Future license changes don't strip the legal trail. dbDelta ALTERs the existing table to add the column on next activation; `idx_license_at_download` index added for the lookup. Load-bearing for the receipted-download work coming in the Notary addon (see [[notary-addon]]).
- **License chip on download cards.** When a download has an effective license (own or inherited), a new chip appears in the meta row showing the license title. When the license has a URL, the title becomes a clickable `rel="noopener nofollow license"` link to the source. When no URL is set the title renders as plain text. Rendered via `isoft_fmf_render_card_lock_and_license()` so the lock and license chips share their wrapping logic.
- **Min-access role label next to the lock chip.** The bare dashicon now sits next to "Subscriber+" / "Editor+" / etc., resolved via `isoft_fmf_access_role_label()` helper that mirrors the labels in `ISOFT_FMF_Taxonomy::render_access_role_select()`. Visitors who see the lock now know which role they'd need without hovering.
- **License-change warning** on the Version & License meta box. When a download has prior log entries (`_isoft_fmf_download_count > 0`), changing the License dropdown surfaces a red inline warning. Inline JS toggles visibility against `data-original-license-id` so the warning only appears when the value actually changes.
- **"Currently resolves to X" hint** under the License dropdown when a download is set to "Inherit from category" or "None". Renders the resolved license title so admins can sanity-check inheritance without clicking through to a category edit.
- **`do_action( 'isoft_fmf_download_logged', $log_id, $download_id, $file_id, $user_id, $license_id_at_download )`** — new hook fired from `ISOFT_FMF_Download_Logger::log()` after a successful insert. Notary will consume this to write its receipt rows; Foundation core does nothing with it.
- **`do_action( 'isoft_fmf_card_meta_extras', $post )`** — new hook fired from `public/views/download-card.php` after the lock + license chips on both render paths. Notary will use it to inject a "Include receipt" checkbox without touching the card template.

### Changed

- **Seeded license install moved to `ISOFT_FMF_License_Manager::install_missing_seeds()`** — single source of truth. The activator now delegates to this helper instead of carrying its own inline list. Slug-based dedup means re-activation is safe.

### Known issues

- **Multi-category-per-download UI bug.** WordPress's default category metabox accepts multiple selections per download, but Foundation enforces a single category at the filesystem layer (see `class-category-folders.php:392` — only `$tt_ids[0]` drives file placement). If an admin checks two categories, only the first is honored for file routing and license-inheritance resolution; the second becomes a dead `wp_term_relationships` row that inflates list filters and can mislead the resolver walk-up. Surfaced during PR #35 review of the license-inheritance code. Mitigation in 0.11.1: replace the post-edit metabox with a `wp_dropdown_categories()`-driven single-select via `meta_box_cb` (~30 lines PHP, sidebar placement in classic editor) plus a ~15-line `wp.data` JS for the Gutenberg sidebar Categories panel that enforces single-select by trimming the latest selection to one (radio-like behavior in the native panel), plus a `save_post_isoft_fmf_file` backstop that catches the REST-API-direct case. Also a one-shot migration that detects any existing multi-assignments on this install, keeps the primary (matching the filesystem-layer behavior), and detaches the others. Issue and mitigation discussed in the PR #35 conversation thread.

## [0.10.21] — 2026-06-20

### Fixed

- **Lock icon on download cards no longer lies about the resolved access state.** `public/views/download-card.php` was reading the literal `_isoft_fmf_access_role` postmeta (which can be `'inherit'` / `''`) and rendering the dashicons-lock chip whenever the value was not the literal string `'public'`. A download set to "Inherit from category" whose categories had no `_isoft_fmf_cat_access_role` set (the "— No category default —" option) cascaded all the way to the site-wide `isoft_fmf_default_access_role` (which is `'public'` out of the box) — meaning the file was actually publicly downloadable but the card showed a lock implying authentication was required. Fix: read the resolved role from `ISOFT_FMF_Access_Control::effective_role_for( $download_id )` (the cached `_isoft_fmf_effective_access_role` postmeta the access-control class already maintains via `on_download_saved` / `on_terms_set` / `on_category_edited` hooks, with on-demand backfill for pre-0.10.0 data). The lock check at lines 166 and 275 now operates on the cascade-resolved value and disappears on Public-resolved files. The minimum-access label next to the lock (the user's second proposal from the same screenshot) is deferred to the E branch since it belongs with the broader category-default-license / acceptance-UX rework already queued there.

## [0.10.20] — 2026-06-20

### Added

- **HOT recalculation now falls back through 7d → 30d → all-time windows** so new and low-traffic installs still surface meaningful top downloads instead of a permanently empty HOT badge / Top Downloads panel. `ISOFT_FMF_Cron::recalculate_hot()` tries the 7-day window first (recency wins on busy sites), widens to 30 days if that returns nothing, and last-resort falls back to per-file aggregate counts (`{$wpdb->prefix}isoft_fmf_files.download_count` summed per `download_id`, with the same `LIMIT 10` cap). Window used is recorded in a new `isoft_fmf_hot_window` option so the dashboard can label honestly.
- **`ISOFT_FMF_Cron::top_downloads_in_last_days()` / `top_downloads_alltime()`** — private helpers extracted from the old monolithic `recalculate_hot()` body. Same SQL pattern as before for the windowed query, plus the new alltime variant that joins the aggregate counter table.
- **`top_30d_window` field** on the `isoft_fmf_get_stats_overview()` return shape. Indicates whether the `top_30d` list reflects actual 30-day data (`'30d'`) or fell back to all-time when 30-day was empty (`'alltime'`). The stats dashboard view uses this to swap the panel heading from "Top Downloads (Last 30 Days)" to "Top Downloads (All-Time)" with a description note explaining the fallback, instead of pretending to be 30-day data while silently showing none.

### Changed

- **Daily aggregate retention bumped 8 days → 32 days** in `ISOFT_FMF_Cron::purge_daily_old()`. Previous retention was set to support the 7-day HOT window; the dashboard's "Top Downloads (Last 30 Days)" panel and the 30-day chart were silently capped at 8 days of data because their SQL window outran the table's available history. The 32-day retention covers the actual 30-day reads plus a 2-day buffer for missed-cron / HOT fallback scenarios.

## [0.10.19] — 2026-06-20

### Added

- **`ISOFT_FMF_Activator::missing_tables()`** — public static helper that returns the list of plugin tables not present in the current database. Used by the activator to verify dbDelta actually created the tables before stamping `isoft_fmf_db_version`.
- **`ISOFT_FMF_Activator::render_install_error_notice()`** — admin notice rendered on every admin page while the install is half-finished (tables missing). Lists the missing tables, surfaces `$wpdb->last_error` from the last attempt, and prints a ready-to-paste `GRANT CREATE, ALTER, INDEX, REFERENCES, DROP ON \`{DB_NAME-escaped}\`.* TO '{DB_USER}'@'localhost';` parameterised for the current install. Hooked from the plugin bootstrap.
- **`ISOFT_FMF_Admin_Meta_Boxes::db_error_suffix()` / `upload_error_message()`** — private helpers that append the most recent `$wpdb->last_error` to AJAX "Could not save" / "Could not delete" messages and map `UPLOAD_ERR_*` codes to specific human-readable explanations (file too large vs. PHP no_tmp_dir vs. extension blocked, etc.). Applied to every relevant `wp_send_json_error()` call: `ajax_delete_file`, `ajax_add_external`, `ajax_update_file_meta`, `ajax_upload_file`, `ajax_import_file`.

### Fixed

- **Half-finished installs are no longer silent.** `ISOFT_FMF_Activator::activate()` used to call `dbDelta()` and immediately stamp `isoft_fmf_db_version = ISOFT_FMF_VERSION` regardless of whether the CREATE TABLE statements succeeded. On hosts where the WP DB user lacks `CREATE` privilege (very common on cPanel-style shared hosts with `SELECT, INSERT, UPDATE, DELETE, EXECUTE` grants only) dbDelta emitted a MySQL error but returned normally; the option still updated; the `plugins_loaded` recovery check then thought the install was current and never retried. Every AJAX write subsequently failed on `Table 'wp_isoft_fmf_files' doesn't exist`. The activator now: (1) runs dbDelta as before, (2) calls `missing_tables()` to verify, (3) on failure persists the missing-tables list + `$wpdb->last_error` to `isoft_fmf_install_errors` and returns WITHOUT stamping the version (so `plugins_loaded` retries on the next admin request once the grant is fixed), (4) on success clears any stale error state and continues with the rest of `activate()`. `db_version` is now stamped from `activate()` itself, not inside `create_tables()`.
- **AJAX failure messages no longer hide the root cause.** Every "Could not save file record" / "Could not add link" / "Could not delete file" message now appends `(MYSQL_ERROR_TEXT)` when `$wpdb->last_error` is non-empty. Admin-only context, no info-leak concern. The upload-file endpoint maps `$_FILES['file']['error']` through `UPLOAD_ERR_*` constants instead of folding every failure into "No file uploaded or upload error" — admins now see "File is larger than the server allows (php.ini upload_max_filesize). Ask your host to raise it." or "PHP extension blocked the upload (often a security plugin or mod_security rule)." etc. The "Failed to save uploaded file" filesystem-move error now hints at the storage-dir permission check.

## [0.10.18] — 2026-06-19

### Added

- **"External Link Target" setting** (Settings → Display) lets admins choose whether external-URL download buttons open in a new tab (`_blank`, default) or the same window (`_self`). Applies wherever an external-link download button is rendered — `public/views/download-card.php` and `ISOFT_FMF_Shortcodes::render_download_button()`. Local-file downloads are unaffected. New-tab mode also adds `rel="noopener nofollow"` for the standard same-origin / SEO hygiene. Stored as `isoft_fmf_external_link_target`, sanitised via a small whitelist (`_self` | `_blank`) on `ISOFT_FMF_Settings::sanitize_link_target()`.

### Fixed

- **Auto-mode serve method no longer guesses from `SERVER_SOFTWARE` and silently breaks downloads on hosts where `mod_xsendfile` isn't loaded or the `/isoft-fmf-internal/` nginx alias isn't configured.** Surfaced on a production install where every download silently failed — `ISOFT_FMF_Download_Handler::serve_local_file()` was sending `X-Accel-Redirect` headers that nginx had nothing to do with. New private `resolve_serve_method()` collapses auto-mode to PHP streaming until a real capability probe ships (planned for 0.10.19+, design in `project_serve_method_probe` memory). The explicit `xsendfile` and `xaccel` options remain available for admins who know their host supports them.
- **PHP-streaming downloads no longer hang on hosts with output gzip, nested output buffers, or aggressive FastCGI/nginx upstream buffering.** `php_stream()` now:
  - Drains every level of output buffering in a `while ( ob_get_level() )` loop instead of the old single `if`. A leftover buffer holds the entire response in PHP memory until script exit, which on slow connections looks like a stuck download.
  - Disables PHP-level `zlib.output_compression`. If on, the wire byte count doesn't match the `Content-Length` we promised, and the browser hangs waiting for the missing tail.
  - Sets `Content-Encoding: identity` on the response so server-level gzip (Apache `mod_deflate`, nginx `gzip on`) doesn't recompress the body and skew `Content-Length`.
  - Streams the file in 8 KB chunks with explicit `flush()` after each chunk, instead of one big `readfile()` call. Forces bytes to hit the FastCGI / upstream buffer immediately rather than being held until the PHP script exits.
  - Retains `readfile()` as a last-resort fallback if `fopen()` returns false.
  - Loop guards: `false === $chunk` (read error) and `'' === $chunk` (EOF before feof flips) both break out so a bad handle can't spin until `max_execution_time` fatals.
- **Publishing a Cyrillic-titled download no longer gets stuck on the locale-specific auto-draft slug.** WordPress creates auto-drafts with `post_name = sanitize_title( __( 'Auto Draft' ) )` — under sr-RS Latin that's `automatski-nacrt`, under en_US it's `auto-draft`, etc. The original `latinize_slug()` filter preferred the existing non-empty `post_name` over the `post_title`, and the auto-draft default contains no Cyrillic for the existing detection branch to trigger. Result: every Cyrillic-titled download published from a fresh auto-draft kept the placeholder slug forever. Fix: `ISOFT_FMF_Post_Type::latinize_slug()` now also fires when the post is transitioning out of `'auto-draft'` status (detected via `get_post_field( 'post_status', $postarr['ID'] )`) and the title has Cyrillic. User-customised slugs (post already in draft/publish with a manually edited permalink) are still preserved. Locale-independent — works for any auto-draft default string because it keys on status transition, not slug content.
- **Download links no longer silently fail on themes that use AJAX navigation** (djax, pjax, swup, hotwire-turbo, instantclick, etc.). Those libraries intercept every `<a>` click and XHR-fetch the target expecting HTML; when the response is a binary file (PDF, ZIP), jQuery's HTML parser explodes on the file header (`%PDF-1.7…`) and the browser's native download handler never runs. Surfaced on a production install running a theme that bundles djax (visible in the browser console as `jquery.min.js:Sizzle Syntax error, unrecognized expression: %PDF-1.71 0 obj<<...`). Two defenses:
  - Direct download / bundle `<a>` tags now ship with the HTML5 `download` attribute and `rel="nofollow"`, which most interceptors respect as "don't intercept this — it's a file." Added in `public/views/download-card.php` (3 sites) and `includes/class-shortcodes.php::render_download_button()`. External links are exempt (browsers ignore `download` cross-origin).
  - `public/js/public-script.js` adds a capture-phase click handler on `.isoft-fmf-download-btn` that calls `stopImmediatePropagation()`. Capture phase runs before the theme's bubble-phase handler, so the interceptor never sees the click. Skips `.isoft-fmf-requires-agree` buttons — those have their own modal flow.

## [0.10.17] — 2026-06-19

### Changed
- **Bundle cache TTL switched from build-time to idle-time, with a 3× paranoia ceiling.** Before: `time() - generated_at > duration_seconds` → rebuild. A bundle hit every day still got rebuilt every N days. After: two TTL layers, both checked on each request:
  - **Idle TTL** (`time() - last_served_at > duration_seconds`) — popular bundles stay cached as long as they're being used. Idle bundles still expire on the original schedule.
  - **Hard ceiling** (`time() - generated_at > duration_seconds * 3`) — defense-in-depth. Even bundles being served constantly get a forced rebuild after 3× the user-configured duration, in case the content-signature check has a false-positive bug that would otherwise let bad data persist forever.
  Content-signature invalidation (`file_ids` + `max_mtime`) is unchanged and still runs on every hit independent of either timer — file added/removed/replaced is caught immediately as before.

### Added
- **`last_served_at` field on the cache sidecar JSON.** Initialised to `generated_at` at write time so a never-served cache isn't considered idle the moment it's written. Updated to `time()` via `file_put_contents(..., LOCK_EX)` on every successful serve. Write failure is non-fatal — falls back to the old build-only behaviour rather than erroring on the hit path.

### Why
- User: "are we counting cache since creation or last download?" — answer was build-time, but for actively-used bundles that's wasteful (rebuild cost on a bundle being downloaded daily). User then flagged the concern: "need to be careful for this in case bundle contents change". Addressed by keeping the signature check on every hit (catches real content changes regardless of either timer) and adding a hard ceiling on top of the idle TTL (catches the paranoia case where the signature check is wrong).
- The 0.10.16 sweep was already using `2× duration` — bumped to `3× duration` to match the new request-path ceiling so the sweep and the request path always agree on what counts as expired.

## [0.10.16] — 2026-06-18

### Added
- **Proactive bundle-cache cleanup.** Previously the 0.10.7 cache only checked TTL lazily on request — bundles that were never re-requested (or whose download was deleted) accumulated on disk forever. New `ISOFT_FMF_Bundle_Handler::sweep_cache()` walks `.bundle-cache/`, reads each `.json` sidecar, and deletes any pair that is:
  - past `2 × isoft_fmf_zip_cache_days` (grace beyond the configured TTL since a request inside that window would have rebuilt in-place anyway),
  - orphaned (the `download_id` in the filename no longer maps to an `isoft_fmf_file` post), or
  - incomplete (a stray `.zip` without `.json` or vice versa).
  Fires `isoft_fmf_bundle_cache_deleted` action per pair so extensions / Sentinel can log or react.
- **Three triggers for the sweep.**
  - Primary: `add_action( 'isoft_fmf_integrity_check_complete', [ ..., 'sweep_cache' ] )` — runs the cleanup right after the daily file-integrity scan, per user request "match it so it runs after the missing files cron is done."
  - Fallback: own `isoft_fmf_bundle_cache_sweep` daily cron at site-midnight so the cleanup still runs when integrity is disabled (registered/unregistered alongside other cron jobs via `isoft_fmf_deactivate`).
  - Immediate: `before_delete_post` for `isoft_fmf_file` deletes the cache pair the moment the admin permanently deletes a download. Trashed downloads keep their cache so an untrash can serve from it.
- **Manual "Clear bundle cache now" button** in Settings → Display under the cache duration field. Goes through `admin-post.php?action=isoft_fmf_clear_bundle_cache` (nonce-protected, capability-gated to `isoft_fmf_manage_settings`). Nukes the whole `.bundle-cache/` directory regardless of age or orphan status; useful when admins disable the cache toggle and want to recover disk space without waiting for the sweep.

### Why
- User question: "How do we know we should delete a cached zip file? I know you mark the time in json, but what checks the time?" — accurate observation that the lazy check on the request path leaves cache files orphaned in two real scenarios: (a) bundles that are never requested again, (b) downloads that get deleted. This closes both gaps without changing the hit-path TTL behavior.

## [0.10.15] — 2026-06-18

### Added
- **Content-hash recovery for missing files** that works on every filesystem, not just POSIX. `ISOFT_FMF_File_Integrity::try_relink_by_hash()` scans the file's expected category folder, pre-filters by `file_size` so only candidates of matching size get hashed, then SHA-256-verifies — same recycling guard as the inode path. The automatic integrity check (`check_one()`) calls it after `try_relink_by_inode()` fails, so the rename-in-place case (e.g. `procurement-plan-2026.docx` → `procurement-plan-2026-1.docx`) heals without admin intervention on every OS. Auto-relink stays scoped to the download's own category folder so it never silently changes a download's category assignment.
- **`find_by_hash_anywhere()`** — the cross-category sibling of `find_by_inode_anywhere()`. Walks the entire downloads tree with size pre-filter + SHA-256 match. Returns the absolute path of the (renamed and/or moved) file, or null.
- **`find_anywhere()`** — unified wrapper that tries inode first (free when it works), falls through to hash. The Broken Links recovery dialog uses this so cross-category moves are detected on Windows hosting too, where the previous inode-only path always returned null.

### Changed
- **`ISOFT_FMF_Broken_Links_Ajax`** — all four `find_by_inode_anywhere()` call sites (recover_status, move_back, reassign, split) switched to `find_anywhere()`. The recovery dialog's "found in different category folder — pick how to resolve" branch now fires on Windows too, instead of always showing "File not found anywhere under the downloads folder. Use Reupload or Detach."
- **`find_by_inode_anywhere()` kept** as a public static for back-compat; new code should call `find_anywhere()`.

### Why
- Real-world bug surfaced on user's Local install (Windows + NTFS): manually moved one file across category folders and renamed another in place, neither was auto-recovered. Both should be no-touch cases. Inode-based recovery never works on Windows (the Maintenance tab even warns admins to turn the inode toggle off there), leaving an unrecoverable hole. Content hash is the universal answer.

## [0.10.14] — 2026-06-18

### Added
- **"Run integrity check now" panel on the Broken Links screen** (`admin/views/broken-links-page.php`) — same admin-post action the Maintenance tab already used, just surfaced where users actually look at broken files. New `&return=broken-links` query parameter on the action URL controls where `handle_run_now()` redirects back to after the scan; default stays `maintenance` for back-compat with existing links.
- **`ISOFT_FMF_File_Integrity::server_limits()`** — reads `max_execution_time`, `memory_limit`, and whether `set_time_limit` is on the host's `disable_functions` list. Both Broken Links and Maintenance views show this so admins know up-front what the host allows the scan to consume. Memory limit uses WP's `wp_convert_hr_to_bytes()` to parse the `64M`/`256M`/`-1` syntax correctly.
- **Concurrency lock with PHP-derived TTL.** `lock_state()` exposes `{status: 'active'|'stale', started_at, age_seconds, ttl_seconds}` so the UI can show "Running — started Ns ago" or "Previous run crashed Ns ago, click to recover". TTL is derived from the running PHP's `max_execution_time` plus a 30-second buffer, clamped to `[600, 1800]` seconds — never longer than 30 min before treating a crashed run as recoverable.

### Changed
- **`run_scheduled_check()` now acquires a lock** via `add_option()` (the atomic acquire — fails when the option already exists). Two callers racing to start a scan can't both win. Body wrapped in try/finally so the lock is released even on `return`, exception, or shutdown after a fatal — PHP's finally semantics cover all three. On a hard OOM the lock survives, but `lock_state()`'s staleness check auto-recovers it on the next run.
- **`run_scheduled_check()` calls `set_time_limit(0)`** when the host permits it (`set_time_limit` not in `disable_functions`). On hosts that allow this — most managed-WP setups do — the scan can run as long as it needs. On shared hosts that block it, the lock's PHP-derived TTL kicks in for recovery.
- **`handle_run_now()` accepts `&return=` query** (broken-links | maintenance) so the Broken Links button comes back to its own page and the Maintenance button comes back to its own. Both surfaces also detect an already-running scan and redirect with `?isoft_fmf_running=1` instead of trying to run anyway.

## [0.10.13] — 2026-06-18

### Changed
- **Stats dashboard 30-day queries now read from `isoft_fmf_download_daily`** instead of `isoft_fmf_download_log`. The daily aggregate is the table the logger writes to in parallel with the per-event log specifically for time-bucketed reads (the HOT cron uses it for the same reason — comment at `class-download-logger.php:62`). Two upsides: (1) the dashboard picks up demo-seeded activity rather than only counting real click events, fixing the "0.10.12 demo regen still shows empty chart" symptom; (2) it scans a much smaller table — one row per download per day vs N rows per download per day. The per-click log table remains the source for the Log viewer (audit trail).
- **Demo daily-activity seed now models a real document lifecycle** instead of a smooth linear ramp. `seed_download_stats()` builds per-day weights via: (a) a release spike at the entry's post date (or off the left edge for entries posted >30 days ago, since we only chart the last 30); (b) exponential decay afterward with a 5-day half-life; (c) a decay floor of 0.04 so older entries still show low background activity instead of flatlining to zero; (d) weekend dampening at 30% of weekday traffic — municipal / document content gets a fraction of weekday volume on Sat/Sun in practice. Activity is also capped at each entry's `days_ago` so a download posted 7 days ago can't have recorded clicks from 30 days ago. Recent-share per entry depends on age: in-window entries get 100% of their all-time count (entire life fits), 30-60 days old gets 30% (trailing decay), 60+ days gets 15%; HOT entries get +10% so they keep winning the cron's 7-day election once the release spike falls outside the last week. Final-shape chart shows release spikes for recent posts, weekend valleys, and a low background tail — looks like an actual document download history instead of an algorithm.
- **Bar chart tooltip shows count instead of date** in `admin/views/stats-dashboard.php`. The date is already rendered as the label under each bar — duplicating it on hover was noise. Bar label now also highlights on hover (`admin/css/admin-style.css`).

### Fixed
- **Stats overview transient busts on every download.** Previously `isoft_fmf_stats_overview` was cached for 5 minutes — when a user clicked a download, the count moved in the log/daily tables but the dashboard kept serving the stale aggregate until the cache expired. Added `delete_transient( 'isoft_fmf_stats_overview' )` to `ISOFT_FMF_Download_Logger::log()` and to both demo lifecycle paths (`create_downloads()` after seeding, `remove_demo_posts()` after deletion).
- **Demo removal also clears per-event log rows.** The 0.10.12 cleanup only DELETEd from `isoft_fmf_download_daily`; per-event rows in `isoft_fmf_download_log` stayed as orphaned `download_id`s, showing up in the dashboard's "Top Downloads (Last 30 Days)" as `(deleted)` entries after repeated demo regenerate cycles. Now DELETEs from both tables for each removed demo post.
- **Maintenance tab save failed with "options page is not in the allowed options list"** — regression from the 0.10.8 per-tab settings-group split. `admin/views/maintenance-tab.php` is a separate view file (not part of `settings-page.php`'s if/elseif chain) and still called `settings_fields( 'isoft_fmf_settings' )`. That group name was removed in 0.10.8 when options were re-grouped per tab. Updated to `settings_fields( 'isoft_fmf_maintenance' )`. The four integrity-check options in this group (`isoft_fmf_integrity_check_enabled`, `isoft_fmf_integrity_check_time`, `isoft_fmf_integrity_autorelink`, `isoft_fmf_integrity_use_inode`) were always registered to `isoft_fmf_maintenance` in `ISOFT_FMF_Settings::register_settings()` — the form just wasn't asking for that group.

## [0.10.12] — 2026-06-18

### Changed
- **Demo content gains realistic stats.** Each demo download definition now carries `downloads` (all-time count), optional `hot` (boolean), and `days_ago` (post-date offset) fields in `ISOFT_FMF_Demo_Content::download_definitions()`. After creating a download's files, `seed_download_stats()` splits the total across the file rows (first file ~60%, others split the remainder via `split_count()`), writes the per-file `download_count` column on `wp_isoft_fmf_files`, syncs the `_isoft_fmf_download_count` post-meta sum, and — for HOT entries — inserts seven days of `wp_isoft_fmf_download_daily` rows summing to ~20% of all-time activity. The nightly HOT cron re-ranks from that table, so the seeded HOT badge survives the next 01:00 recalculation instead of being wiped (the cron unconditionally `DELETE`s every `_isoft_fmf_is_hot` row before re-electing winners from the daily table). Post `post_date` is back-dated by `days_ago` so the public-facing date column doesn't say "today" for every entry. Demo distribution: Budget Decision 2026 (1,247 downloads, HOT, 14d), Procurement Plan 2026 (893, HOT, 21d), Session I Minutes (412, 30d), Final Account 2025 (187, 60d), Urban Development Plan — Draft (56 split 34+22, 7d), Appointment Decision (23, 45d).
- **`remove_demo_posts()`** now also `DELETE`s the seeded daily-log rows per post so the cleanup path is symmetric with the seeding path; without this, leftover rows linger in `wp_isoft_fmf_download_daily` forever (orphaned download_ids that no longer point at posts).

## [0.10.11] — 2026-06-17

### Changed
- **Demo content is now generated in English only.** `ISOFT_FMF_Demo_Content` used to branch on the `cyrillic_titles` setting (intended for transliterating uploaded filenames at upload time) to switch the entire demo into Serbian Cyrillic — wrong coupling, and it forces a second language to live in the PHP source. Removed `use_serbian()` and the 24 `$sr ? 'Cyrillic' : 'English'` ternaries scattered through `category_tree()`, `download_definitions()`, `demo_page_content()`, and `create_demo_page()`. Source strings are now plain English. Translations will be added the standard WordPress way — `.po` / `.mo` files under `/languages/` — when translation work actually starts, not by hard-coding a second language into the generator. No `__()` wrapping yet (deferred until i18n work begins in a later version per the user's stated direction). The empirical confirmation that drove this: the user's Local DB showed all 5 top-level demo categories as Serbian Cyrillic names (`Скупштина општине`, `Општинско веће`, etc.) because the install had `cyrillic_titles=1` set at demo-generation time.

### Fixed
- **Download Category Grid block still rendered "No categories found" on a fresh page**, despite the 0.10.6 → 0.10.8 fixes nominally addressing the same symptom. Demo content uses the Download List block (list / grid layouts), not the Category Grid block — so the prior fixes were never exercised against a real Category Grid render and only passed the "no fatal" bar. Adding a Category Grid block on a new page produced an empty result set: the 0.10.8 query combined `'orderby' => 'meta_value_num'` + `'meta_key' => '_isoft_fmf_cat_sort_order'` + a `meta_query` OR clause with `EXISTS / NOT EXISTS`. `WP_Term_Query::get_terms()` internally appends the `meta_key` arg as an *additional* clause to the meta_query, then `WP_Meta_Query::get_sql()` joins it via INNER — and the OR relation set at the top level interacts unpredictably with that appended clause across WP versions. On the user's WP 7 test install the effective filter dropped every term without the sort-order meta, which is most of them. Fix: drop the meta-based SQL ordering entirely. `categories_shortcode()` now fetches terms with `orderby='name'` (no meta clauses) and re-sorts in PHP via `usort` reading `get_term_meta` per term (cache-warmed by the preceding `get_terms()`), with `strnatcasecmp` on name as the tiebreaker. Per-level result sets are small (< 20 terms in practice for 2-3k category trees) so the PHP sort cost is negligible and there are no SQL join surprises to debug.

## [0.10.10] — 2026-06-17

### Fixed
- **Single download page (post permalink) collapsed to the summary tile too**, hiding the individual files. 0.10.9 made `public/views/download-card.php` early-return a summary tile for every multi-file download — but `public/views/download-single.php` requires that same template to render the per-file list on the post page. The single-download surface inherited the collapse, so users following the title link from a category grid saw the same one-button summary they'd just clicked on, with no way to pick a specific file. As the user put it: "otherwise we could just zip everything at upload and don't bother with the functionality at all." Fix: `download-card.php` now reads an `$isoft_fmf_expand_files` flag and skips the summary-tile path when set. `download-single.php` sets it before requiring the card, so the single page renders the full per-file list (title link, per-row meta, per-row Download button) as it did pre-0.10.9. Listings (category grids, download lists, related-downloads block) don't set the flag and still get the summary tile.
- **"Download all (ZIP)" affordance preserved on the expanded single page.** With the bundle chip removed in 0.10.9 and the summary tile now suppressed for the single-page view, the bundle button would have been unreachable from the single-download page. Added a `.isoft-fmf-download-card__bundle-action` row at the top of the file list (only rendered when `$show_bundle_btn`, the same gate as before) carrying a full "Download all (size)" button right-aligned above the per-file rows. This preserves the dual mode the user wanted: per-file pick OR bundle, both available wherever the download is opened.

### Changed
- `public/views/download-card.php` — per-file row title falls back to the file's own title (`$title`) when `$is_multi` is true, restoring the pre-refactor behaviour. Single-file rows still link to the post permalink with the post title.

## [0.10.9] — 2026-06-17

### Changed
- **Multi-file download card replaced with a summary tile.** Previously, a multi-file download (e.g. "Budget Decision 2026" with 2 PDFs) rendered as an `<h3>` title + N `.isoft-fmf-file-item` rows, each with its own per-file Download button. In grid mode this produced cards that scaled linearly with file count and looked visually unlike single-file cards next to them (which use a fixed 3-band portrait layout). The 0.10.8 visual fix only addressed the bundle chip glyph, not the structural mismatch. The card now renders as a single `.isoft-fmf-file-item.isoft-fmf-file-item--summary` containing: the download title (linked to the post permalink for individual-file inspection), an aggregate `.isoft-fmf-file-item__meta` block showing file count + distinct extensions + total size + post date + total download count, and a `.isoft-fmf-file-item__action` band holding the "Download all (size)" ZIP bundle button. Since the summary tile reuses the single-file file-item structure, all existing `.isoft-fmf-grid .isoft-fmf-file-item__*` CSS applies for free — multi-file and single-file cards are now visually indistinguishable in shape. Dead code removed: the bundle "chip in the top-right corner" pattern (`.isoft-fmf-bundle-btn*` CSS + `.isoft-fmf-bundle-btn-wrap` markup) and the multi-file `:has(.isoft-fmf-download-card__title)` aspect-ratio escape hatch.
- **`public/views/download-card.php`** — the count > 1 branch now `return`s early after rendering the summary tile, so the trailing `foreach ( $files )` only runs for single-file downloads. Removed the inner `count($files) === 1` conditional on the title link (always true in the surviving foreach path now).
- **List mode** also gets the summary tile for multi-file downloads — same template, same logic. The post permalink becomes the canonical surface for inspecting individual files; cards become navigation, not consumption. Cleaner mental model and removes the "30-file download exploding a grid row" scaling problem entirely.

### Fixed
- **Frontend dashicons enqueue.** `ISOFT_FMF_Shortcodes::enqueue_assets()` now calls `wp_enqueue_style( 'dashicons' )` before enqueueing our public stylesheet (and declares dashicons as a dependency). Dashicons aren't auto-loaded on the frontend by WordPress — only when the admin bar shows, when a theme/another plugin asks for them, or via classic block themes. The card template uses `dashicons-calendar-alt`, `dashicons-media-archive`, `dashicons-download`, and `dashicons-lock`; on themes that hadn't loaded the dashicons style themselves these glyphs rendered as blank squares (visible on the 0.10.8 Local test screenshot — the bundle button was an empty rounded square).

## [0.10.8] — 2026-06-17

### Fixed
- **Fatal `TypeError: strtolower(): Argument #1 ($string) must be of type string, array given` on every page that renders the Category Grid block or `[isoft_fmf_categories]` shortcode.** The 0.10.6 fix tried to express a primary+secondary sort by passing `'orderby' => array( 'meta_value_num' => 'ASC', 'name' => 'ASC' )` to `get_terms()`. That array form is supported by `WP_Query` but not by `WP_Term_Query` — core does `strtolower($_orderby)` on the value directly (`wp-includes/class-wp-term-query.php:921`), and the array trips the fatal. Fix: drop back to a scalar `'orderby' => 'meta_value_num'` so the primary sort still runs in MySQL, and apply the secondary name tiebreaker in PHP via `usort` over the result set. Tiebreaker uses `strnatcasecmp` (matches WP's internal natural-string ordering) and `get_term_meta` (cache-warmed by the preceding `get_terms()` call, so essentially free per term). The EXISTS / NOT EXISTS `meta_query` from 0.10.6 stays, so terms without the sort-order meta still appear in the result (with `meta_value_num` cast to 0 and ordered by name).
- **Settings tabs were silently wiping each other on save.** All five savable tabs (General, Display, Security, Advanced, Maintenance) registered every option to one shared option group (`isoft_fmf_settings`) and rendered the same `settings_fields( 'isoft_fmf_settings' )` form. When you save one tab, `wp-admin/options.php` iterates every option registered to the submitted group and reads `$_POST[option]`. Checkboxes that aren't checked are absent from POST; `absint('')` returns `0`, so every checkbox on a tab other than the one being saved gets stored as `0`. Most visible symptom: saving the Display tab (e.g. enabling the new ZIP cache) silently flipped `isoft_fmf_enable_counting` off, which made per-file and bundle downloads stop incrementing counters. Fix: register each tab's options to its own group (`isoft_fmf_general`, `isoft_fmf_display`, `isoft_fmf_security`, `isoft_fmf_advanced`, `isoft_fmf_maintenance`) and split the single shared form into one form per tab, each calling `settings_fields()` with the matching group. Settings stay at their existing `wp_options` keys — no migration. The Advanced tab's "Flush Now" button now verifies against the `isoft_fmf_advanced-options` nonce action (was `isoft_fmf_settings-options`).
- **Bundle "Download all" chip invisible on light themes.** The 0.10.3 redesign gave the chip a transparent background and `color: var(--isoft-fmf-meta-color, #666)`, which on near-white theme backgrounds was effectively invisible until you hovered. Added a subtle filled default state (`background: #f3f4f6; border: 1px solid #d0d4d9`) so the chip is discoverable; hover/focus still inverts to the dark fill. Both colors flow through CSS custom properties (`--isoft-fmf-bundle-btn-bg`, `--isoft-fmf-card-border`, `--isoft-fmf-meta-color`) for theme overrides.

## [0.10.7] — 2026-06-16

### Added
- **ZIP bundle cache** — new Settings → Display section with two fields: `Enable ZIP cache` (checkbox, default off) and `Cache duration` (number, default 7 days, range 1–365). When enabled, `ISOFT_FMF_Bundle_Handler` stores each generated bundle as `bundle-{download_id}.zip` + a `bundle-{download_id}.json` metadata sidecar under `wp-content/uploads/isoft-fmf-files/.bundle-cache/` (covered by the existing deny-all `.htaccess`). The activator creates the cache subdir on plugin activation. On subsequent bundle requests, `try_serve_from_cache()` checks three things before reusing the file: (1) the configured duration hasn't elapsed since `generated_at`, (2) the current file-ID set matches the cached `file_ids` array, and (3) the max filemtime across the current files matches the cached `max_mtime`. Any divergence falls through to a fresh build, which atomically renames the new tempfile over the old cache. This catches file additions, removals, AND in-place replacements without needing a separate mutation hook on `ISOFT_FMF_File_Manager`. Cache misses on the rename (cross-filesystem temp dir, permission denied, etc.) fall back to serving the tempfile directly so caching never breaks the download.

### Changed
- **`ISOFT_FMF_Bundle_Handler::stream_bundle()` refactored** to extract the post-build housekeeping (audit log, counter increments, headers, readfile) into a shared `dispatch_zip()` helper. The cache-hit path and the fresh-build path now both call `dispatch_zip()`, so the user-visible effects — audit log entry, per-file counter bump, `isoft_fmf_after_bundle_download` action — are identical regardless of whether the bundle was built fresh or served from cache. Previously the audit / counter / hook code was inlined and only ran on fresh builds.
- **`uninstall.php`** — added `isoft_fmf_enable_zip_cache` and `isoft_fmf_zip_cache_days` to the enumerated `delete_option()` list. Cache files themselves are cleaned by the existing `wp_filesystem->delete( isoft_fmf_files_dir(), true, 'd' )` call since they live inside that directory tree.
- **`includes/class-settings.php`** — dropped the stale "Planned: …" comments on `isoft_fmf_block_user_agents` and `isoft_fmf_enable_zip_bundle`; both have been wired up for releases (0.10.0 and earlier) and the comments were misleading.

## [0.10.6] — 2026-06-16

### Fixed
- **`[isoft_fmf_categories]` shortcode (and the Category Grid block that wraps it) returned an empty grid** even when categories existed. Root cause: `get_terms()` was called with `'orderby' => 'meta_value_num'` + `'meta_key' => '_isoft_fmf_cat_sort_order'`, which INNER-joins the termmeta table and silently filters out every term that doesn't have that meta key set — and most terms on a fresh install (including all the demo categories) don't have it. The result on the Local site reported during 0.10.5 manual testing was "No categories found" even with 15 demo categories present. Fix: added a `meta_query` with `relation => OR` and both `EXISTS` + `NOT EXISTS` clauses so terms without the meta are included, and a secondary `name` sort so terms missing the order meta fall through to alphabetical instead of arbitrary ordering. Same query shape recommended in the WordPress documentation for this exact pattern.

## [0.10.5] — 2026-06-16

### Fixed
- **ZIP bundle downloads weren't incrementing the per-file or post-level counters.** `ISOFT_FMF_Bundle_Handler::stream_bundle()` wrote the audit-log entry but skipped the counter call — so a user clicking "Download all" got every file but no statistics moved. Added a per-file `increment_count()` loop right after the audit log, gated on `isoft_fmf_get_settings()['enable_counting']`. The post-level `_isoft_fmf_download_count` meta is the SUM of per-file counters (see `ISOFT_FMF_File_Manager::increment_count`), so the parent meta moves up by `count( $files )` automatically — no separate parent-level increment needed.

## [0.10.4] — 2026-06-16

### Changed
- **ZIP-bundle button label trimmed** to `Download all (<size>)`. The previous wording duplicated information that's already obvious from context (file count is visible in the rows directly under the button; "as ZIP" is implied by the icon + action). Same string now used for the visible hover label and the `title=` / `aria-label=` attributes, collapsing the two-string scheme from 0.10.3 to one. One canonical translatable string.

## [0.10.3] — 2026-06-16

### Changed
- **"Download all as ZIP" bundle button restyled** as a compact icon-only chip aligned to the top-right of multi-file download cards. On hover or keyboard focus the icon (`dashicons-download`) swaps for a short label — `Download all · <size>` — so the per-card surface stays uncluttered while still surfacing the bundle size on intent. The full "(N files, X MB) as ZIP" string is preserved on the native `title` tooltip and the `aria-label` for assistive tech. Fixes the long-label-overlapping-the-card-title visual on narrow / sidebar contexts, reported during the 0.10.2 manual testing pass. New CSS rules `.isoft-fmf-bundle-btn`, `.isoft-fmf-bundle-btn__icon`, `.isoft-fmf-bundle-btn__label` in `public/css/public-style.css`. Dropped `wp-element-button` from the bundle button — deliberate visual de-emphasis vs the per-file Download buttons, which remain the primary CTAs.

## [0.10.2] — 2026-06-16

### Fixed
- **Category Grid block "Show children of" picker hangs on the spinner.** The block fetched top-level categories with `getEntityRecords( 'taxonomy', 'isoft_fmf_category', { parent: 0, ... } )`. WP's core-data resolver memoises queries by serialised params and has known quirks with numeric-zero keys — depending on the WP / Gutenberg version, either the resolver doesn't fire or the response never lands in the cache slot the selector reads. Either way the selector returns `undefined` forever and the `! topCategories` check keeps the spinner up. The Download List block uses the same REST endpoint without the `parent: 0` filter and works, which confirmed where the differential was. Fix: drop the REST-side filter, fetch all categories in one call, filter top-level client-side. The block also surfaces an empty-state message ("No top-level categories found…") when the site has no categories at all, so the panel stops being indistinguishable from "still loading."
- Bundled blocks rebuilt to reflect the source change (`npm run build`); `blocks/build/category-grid.js` regenerated.

## [0.10.1] — 2026-06-16

### Fixed
- **`ISOFT_FMF_Bundle_Handler::stream_bundle()` fatal on the front end.** `wp_tempnam()` is defined in `wp-admin/includes/file.php`, which WordPress only auto-loads in admin context. Clicking "Download all as ZIP" hit `Call to undefined function wp_tempnam()` during `template_redirect`. Swapped for PHP's built-in `tempnam( sys_get_temp_dir(), ... )` — same atomic-create / unique-suffix semantics, always available. The other admin-only function calls in the codebase (`wp_handle_upload`, `wp_upload_bits`, `wp_generate_attachment_metadata`) are all in admin-only execution paths that already `require_once` the relevant `wp-admin/includes/*.php` before calling — only this one slipped through because the bundle endpoint runs as a public template-redirect handler.

## [0.10.0] — 2026-06-16

Feature batch for the v1.0 push — five PRs that close out the last set of dangling settings and meta keys registered as placeholders since 0.5.x.

### Added
- **Category-level access role with per-download inherit semantics.** `register_term_meta()` for `_isoft_fmf_cat_access_role` is now actually called (commented out under a "TODO v1.0" since 0.2.x), and the field is rendered + saved on both the add and edit category screens with a sanitiser that rejects anything outside the known role list. On the download side, the per-download role select gets a new `— Inherit from category —` option which is the default for newly-created downloads. Resolution order: literal per-download role → most-restrictive `_isoft_fmf_cat_access_role` across the download's categories → `isoft_fmf_default_access_role` option. Empty category roles (`''` = "no category default") are skipped — they don't pull other categories' roles down. The resolved value is denormalised into `_isoft_fmf_effective_access_role` post meta and kept in sync by three hooks (`save_post_isoft_fmf_file`, `set_object_terms`, `edited_isoft_fmf_category`); the SQL filter in `add_access_clauses()` JOINs the effective-role cache instead of the literal meta so the query path stays flat even when 'inherit' is involved. `ISOFT_FMF_Activator::run_migrations()` is a new version-gated upgrade hook that backfills the effective role for every existing download on the 0.10.0 boundary.
- **Arbiter addon announcement.** New "I-Soft File Manager: Foundation Arbiter" entry on the Extensions tab (alongside Sentinel + Orbit) describing the planned one-shot jDownloads importer. The readme FAQ that previously claimed "a migration tool is planned but not yet shipped" now points at Arbiter explicitly. Splitting the importer into its own plugin keeps Foundation core lean (jDownloads-aware code only runs when Arbiter is installed) and gives the importer its own WP.org release cycle.
- **Featured-first listings.** New `ISOFT_FMF_Featured` class hooks `posts_clauses` and prepends `COALESCE(featured_meta+0, 0) DESC` to the ORDER BY of every `isoft_fmf_file` query (archives, taxonomy pages, shortcodes, blocks). Downloads with `_isoft_fmf_featured = 1` always render first within their result set; non-featured posts fall through to whatever sort the query originally asked for. Opt out per-query via `'isoft_fmf_featured_first' => '0'` in WP_Query args, or site-wide with `add_filter( 'isoft_fmf_featured_first_enabled', '__return_false' )`. `orderby=rand` queries are skipped automatically. The Featured ★ column has existed in the admin download list since 0.6.x — now there's a checkbox under Version & License to actually set the meta.
- **External-only flag** on a per-download basis. When `_isoft_fmf_external_only = 1`, the public download card hides every `file_type = 'local'` row and only renders external URLs. Local files stay in storage (good for archival / fallback) but never appear on the front end. Checkbox sits under Version & License alongside Featured.
- **User-agent blocklist.** Activates the long-dormant `isoft_fmf_block_user_agents` setting (placeholder since 0.5.0). New textarea on Settings → Security accepts one pattern per line; each is matched as a case-insensitive substring against the request `User-Agent` header. Enforced in both the per-file download handler and the new bundle handler before the rate-limit check. Empty lines and requests with no User-Agent header are not blocked — guards against an admin accidentally locking out every visitor with a blank textarea. Fires `isoft_fmf_user_agent_blocked( $ip, $download_id )` action for custom logging.
- **ZIP bundle for multi-file downloads.** New `ISOFT_FMF_Bundle_Handler` serves every local file attached to a download as a single archive at `?isoft_fmf_bundle=<post_id>&nonce=<...>`. Off by default; toggle is on Settings → Display ("Show a 'Download all as ZIP' button on multi-file downloads"). When enabled, multi-file cards render a button above the file list: `Download all (N files, X MB) as ZIP`. External-URL files are skipped (can't archive a URL); missing files are skipped; per-file basename collisions are deduplicated with the file ID. Reuses the existing access-control, hotlink, and rate-limit checks — one bundle counts as one rate-limit hit and produces one audit-log entry with `file_id = 0`. New `isoft_fmf_before_bundle_download` and `isoft_fmf_after_bundle_download` actions plus an `isoft_fmf_bundle_headers` filter for hosts that need custom Content-Disposition. Requires the PHP `zip` extension — the Settings checkbox is disabled with a red explainer when ZipArchive isn't available, and the button is hidden on the front end in the same case.

### Changed
- **`isoft_fmf_client_ip()` extracted to a public helper** in `includes/functions.php`. The download and bundle handlers now share one IP-detection path (Cloudflare → X-Forwarded-For → X-Real-IP → REMOTE_ADDR) instead of carrying duplicate private methods. The pre-extract copy in `ISOFT_FMF_Download_Handler` is removed.
- **`isoft_fmf_get_bundle_url( $download_id )`** added next to `isoft_fmf_get_download_url( $file_id )` for consistency.

## [0.9.1] — 2026-06-04

Plugin prefix bumped from `isfm` (4 chars) to `isoft_fmf` (8 chars). Driven by the round-3 reviewer comment ("don't try to use two- or three-letter prefixes anymore. We host almost 100,000 plugins on WordPress.org alone... you're likely to encounter conflicts"). `isfm` met the stated 4-char minimum but the reviewer's tone telegraphed that the floor and the comfortable target aren't the same number.

### Renamed (lockstep)
- **PHP**: `ISFM_X` → `ISOFT_FMF_X` (classes, constants), `isfm_X` → `isoft_fmf_X` (functions, post type `isfm_file` → `isoft_fmf_file`, taxonomies `isfm_category`/`isfm_tag` → `isoft_fmf_category`/`isoft_fmf_tag`, options, capabilities, hook names, AJAX actions)
- **DB tables**: `wp_isfm_files`, `wp_isfm_download_log`, `wp_isfm_licenses` → `wp_isoft_fmf_*`
- **Postmeta + usermeta keys**: `_isfm_X` → `_isoft_fmf_X`
- **CSS**: classes (`.isfm-card` → `.isoft-fmf-card`), custom properties (`--isfm-card-bg` → `--isoft-fmf-card-bg`)
- **File storage dir**: `wp-content/uploads/isfm-files/` → `wp-content/uploads/isoft-fmf-files/`
- **Theme template overrides**: `templates/archive-isfm_file.php` → `templates/archive-isoft_fmf_file.php` (and the three sibling templates)

### Unchanged (already long-form)
- Text domain: `isoft-fm-foundation`
- REST namespace: `isoft-fm-foundation/v1`
- Block names: `isoft-fm-foundation/download-list`, `isoft-fm-foundation/download-button`, `isoft-fm-foundation/category-grid`
- WP.org slug: `isoft-fm-foundation`

### Migration
None. The plugin has not shipped publicly, so test installs should remove `wp-content/uploads/isfm-files/` and the `wp_isfm_*` tables, then activate fresh. Same posture as 0.8.0.

### phpcs.xml.dist
- Updated prefix list (`ISFM_` / `isfm_` → `ISOFT_FMF_` / `isoft_fmf_`).
- Dropped `WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed` exclusion — `isoft_fmf` (8 chars) isn't short.

### Incidental
- **`package-lock.json`** — fixed `webisfm-conversions` corruption back to `webidl-conversions`. The 0.8.0 (`idl` → `isfm`) sed pass had accidentally rewritten the lockfile's reference to the `webidl-conversions` npm package, breaking `npm install` for downstream contributors. Excluded from this rename pass to prevent reoccurrence.

## [0.9.0] — 2026-05-31

Round-3 WordPress.org review fixes. Every finding addressed; one informational item (the `wp_ajax_delete-tag` "prefix" flag) noted as a false positive — that hook is a core WP action, not our declaration.

### Security
- **Plugin URI + Author URI** moved to https://github.com/I-SOFT-Mionica/isoft-fm-foundation and https://github.com/I-SOFT-Mionica respectively. The isoft.rs cert subject didn't cover the bare hostname; GitHub URLs are reachable today and the source is canonical there anyway.
- **`ISFM_Taxonomy::save_term_fields()`** — added explicit `wp_verify_nonce()` against `update-tag_<id>` / `add-tag` plus `current_user_can( 'manage_categories' )` even though `edited_/created_<taxonomy>` only fire after WP core has already verified the nonce. Re-verification keeps static analyzers and reviewers happy.
- **`ISFM_Category_Folders::ajax_guard_delete()`** — taxonomy gate runs first so non-`isfm_category` deletes pass through untouched (their nonce isn't ours to consume); for our deletes we now call `check_ajax_referer( 'delete-tag_<id>' )` and verify the `delete_term` capability.
- **`admin/views/licenses-page.php` and `admin/views/log-viewer.php`** — belt-and-braces `current_user_can()` check at the top of each view. The menu pages are already capability-gated but the reviewer wants the check at the data-access layer too.
- **`ISFM_Category_ACL::enforce_category_on_save()` and `save_profile_field()`** — explicit `wp_verify_nonce()` against `update-post_<id>` / `update-user_<id>` plus `array_map( 'absint', wp_unslash(...) )` sanitization of the posted term/category IDs.
- **`ISFM_Admin_Meta_Boxes::ajax_upload_file()`** — stopped falling back on `$_FILES['file']['type']` for the stored mime (browser-supplied, trivially spoofable). Now uses `mime_content_type()` against the saved-on-disk file, falling back to `wp_check_filetype()` on the extension. Cached `(int) $upload['size']` once instead of touching `$upload` again after sanitization.

### Output escaping
- **`ISFM_Admin_Columns::render_column()`** — `wp_kses( ..., array( 'a' => array( 'href' => true ) ) )` around the category-link `implode()`.
- **`ISFM_Shortcodes`** — `wp_kses_post()` around `paginate_links()`, and `wp_kses( ..., self::allowed_html() )` around the four `echo $this->search_shortcode(...)` / `echo $this->render_download_button(...)` sites. New `allowed_html()` helper holds a narrow allowlist (div/span/p/form/label/input/button/a + the `data-agree-*` attributes the agreement modal needs).
- **`ISFM_Download_Handler::php_stream()`** — replaced the `fopen`/`fread` loop with `readfile()`. Still can't be HTML-escaped (the payload is raw file bytes), but `readfile` is a single line with a clearer rationale comment.
- **`admin/views/maintenance-tab.php`** — moved `esc_attr()` into the echo (escape-late) instead of pre-escaping into a `$time_str` variable.
- **`public/views/download-card.php`** — `wp_kses_post()` around the license agreement HTML block.

### Code
- **`ISFM_Pdf_Thumbnail::save_as_attachment()`** — dropped the redundant `require_once 'wp-admin/includes/media.php'` (none of its functions are used). The remaining `file.php` and `image.php` requires are now commented with the WP function names that use them immediately after the require, matching the reviewer's stated exception ("require_once to load them and to use a function from that file immediately after loading").

### Docs
- **`readme.txt`** — new **== Source code ==** section pointing at the GitHub repo and documenting the `npm install && npm run build` flow that produces the minified bundles under `blocks/build/`. Addresses the "no publicly documented resource for your generated/compressed content" finding.

## [0.8.3] — 2026-05-31

Plugin Check runtime warnings cleared once CI started running them. All three findings came from the same place: `ISFM_Shortcodes::enqueue_assets()` hooked into `wp_enqueue_scripts` unconditionally.

### Changed
- **`includes/class-shortcodes.php`** — `enqueue_assets()` now early-returns unless a new `page_needs_assets()` helper confirms the page actually renders plugin content (single download, download archive/taxonomy, or a post containing one of our shortcodes or blocks). Public CSS and JS no longer load on every front-end page.
- **`includes/class-shortcodes.php`** — `wp_enqueue_script()` for `isfm-public` switched to the array-args form (`'in_footer' => true, 'strategy' => 'defer'`). Clears `NonBlockingScripts.NoStrategy`.

### CI
- **`.github/workflows/plugin-check.yml`** — replaced the upstream `wordpress/plugin-check-action` wrapper (which silently no-ops on Node 24.16.0 / libuv 1.52.1 when `.wp-env.json` carries URL-source plugins; see [WordPress/plugin-check-action#579](https://github.com/WordPress/plugin-check-action/issues/579)) with a direct `wp-env` invocation. `.wp-env.json` is URL-plugin-free; Plugin Check is installed post-boot via `wp plugin install plugin-check --activate`. `phpVersion: 8.4` lets the plugin actually activate so runtime checks fire. A `wp cli info` step gates Docker actually being up before the check runs — wp-env can exit 0 without the WordPress container.

## [0.8.2] — 2026-05-30

Plugin Check round-2 cleanup.

### Changed
- **`uninstall.php`** — replaced the wildcard `DELETE FROM {$wpdb->options} WHERE option_name LIKE 'isfm_%'` with explicit `delete_option()` calls over an enumerated list (40-ish keys spanning settings, internal state, and legacy entries). Drops the `WordPress.DB.DirectDatabaseQuery.DirectQuery` + `NoCaching` warnings without needing the previous phpcs:ignore. Added matching `delete_transient()` for `isfm_missing_count` and `isfm_stats_overview`, plus `delete_metadata( 'user', 0, '_isfm_allowed_categories', '', true )` to clean per-user ACL meta the wildcard never touched. Per-IP rate-limit transients (`isfm_rl_*`) are dynamic and not enumerated — they self-expire via TTL.

### Fixed
- **`languages/.gitkeep` → `languages/index.php`** with the standard WordPress `// Silence is golden.` content. Plugin Check's `hidden_files` rule flagged the dotfile. The folder still exists for the `Domain Path` header to resolve to.

## [0.8.1] — 2026-05-30

Local Plugin Check fixes — three errors WP.org's tool flagged after WordPress 7.0 released and reviewer-strict variable-prefix warnings.

### Fixed
- **`outdated_tested_upto_header` (ERROR)** — bumped `Tested up to: 7.0` in `readme.txt`. WordPress 7.0 shipped between the rename PR and now.
- **`wp_function_not_compatible_with_requires_wp` (ERROR)** — bumped `Requires at least: 6.7` in both `readme.txt` and the main plugin header. `ISFM_Blocks::register_block_template()` calls `register_block_template()`, a WP 6.7+ function. The `function_exists()` guard prevents fatal errors on older WP but Plugin Check still flags the mismatch.
- **`plugin_header_nonexistent_domain_path` (ERROR)** — recreated `languages/` directory (with a `.gitkeep`) so the `Domain Path: /languages` header in the main file points to an existing folder. Was deleted alongside the stale POT file in 0.8.0.

### Changed
- Added a single `// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Locals passed in by the including class; not actual globals.` line to every view (`admin/views/*.php`), template (`templates/*.php`, `public/views/*.php`), block render (`blocks/*/render.php`), and `uninstall.php`. Plugin Check ignores our `phpcs.xml.dist` exclude patterns for these files, so the suppression has to live in source.

## [0.8.0] — 2026-05-16

Plugin renamed end-to-end. The WordPress.org plugin-review team accepted the new name "I-Soft File Manager: Foundation" with slug `isoft-fm-foundation`. Since the plugin had not yet shipped publicly, no migration path is needed — every identifier moves in lockstep.

### Changed
- **Plugin slug:** `i-downloads` → `isoft-fm-foundation`.
- **Display name:** `i-Downloads` → `I-Soft File Manager: Foundation`.
- **Main file:** `i-downloads.php` → `isoft-fm-foundation.php`.
- **Text domain:** `'i-downloads'` → `'isoft-fm-foundation'` (~440 strings).
- **Classes:** `IDL_*` → `ISFM_*` (28 classes — `ISFM_Settings`, `ISFM_File_Manager`, `ISFM_Post_Type`, `ISFM_Activator`, etc.).
- **Constants:** `IDL_VERSION` → `ISFM_VERSION`, `IDL_PLUGIN_DIR`/`URL`/`FILE`/`BASENAME` → `ISFM_PLUGIN_DIR`/`URL`/`FILE`/`BASENAME`.
- **Function prefix:** `idl_*` → `isfm_*` (e.g. `idl_get_settings()` → `isfm_get_settings()`, `idl_files_dir()` → `isfm_files_dir()`, `idl_sanitize_filename()` → `isfm_sanitize_filename()`).
- **Post type:** `idl` → `isfm_file`. WP-core hooks that derive from it (`save_post_idl` → `save_post_isfm_file`, `manage_idl_posts_columns` → `manage_isfm_file_posts_columns`, etc.) and template-hierarchy files (`templates/archive-idl.php` → `templates/archive-isfm_file.php`, `templates/single-idl.php` → `templates/single-isfm_file.php`, `templates/taxonomy-idl_category.php` → `templates/taxonomy-isfm_category.php`, `templates/taxonomy-idl_tag.php` → `templates/taxonomy-isfm_tag.php`) renamed accordingly.
- **Taxonomies:** `idl_category` → `isfm_category`, `idl_tag` → `isfm_tag`. Taxonomy hooks like `created_idl_category` → `created_isfm_category` follow.
- **Database tables:** `wp_idl_files` → `wp_isfm_files`, `wp_idl_download_log` → `wp_isfm_download_log`, `wp_idl_download_daily` → `wp_isfm_download_daily`, `wp_idl_licenses` → `wp_isfm_licenses`.
- **Options:** `idl_*` option keys → `isfm_*` (e.g. `idl_default_access_role` → `isfm_default_access_role`).
- **Post meta:** `_idl_*` → `_isfm_*` (e.g. `_idl_access_role` → `_isfm_access_role`).
- **User meta:** `_idl_allowed_categories` → `_isfm_allowed_categories`.
- **Capabilities:** `idl_*` → `isfm_*` (e.g. `idl_view_logs` → `isfm_view_logs`).
- **Hooks (ours):** every `wp_ajax_idl_*`, `admin_post_idl_*`, `update_option_idl_*`, transient prefix `_transient_idl_` → corresponding `isfm_` form. Public action/filter names (`idl_after_download`, `idl_listing_query_args`, etc.) → `isfm_*`.
- **JS globals:** `IDL` → `ISFM`, `IDLTmce` → `ISFMTmce`, `IDLPublic` → `ISFMPublic`, `idlBrokenLinks` → `isfmBrokenLinks`.
- **CSS:** every `.idl-*` class → `.isfm-*`, every `--idl-*` custom property → `--isfm-*` (Theming docs in `readme.txt` and Display settings tab updated accordingly).
- **Block namespace:** `i-downloads/download-list` → `isoft-fm-foundation/download-list` (same for `/download-button` and `/category-grid`). The demo-page generator emits the new namespace.
- **REST namespace:** `i-downloads/v1` → `isoft-fm-foundation/v1`.
- **File storage directory:** `wp-content/uploads/idl-files/` → `wp-content/uploads/isfm-files/`.
- **POT file:** `languages/i-downloads.pot` → `languages/isoft-fm-foundation.pot` (regeneration with `wp i18n make-pot` recommended after merge).
- **Build script (`build.py`):** main-file reference, output zip filename pattern, and zip-root folder all updated to use the new slug. Local clone folder name (`i-downloads/`) stays unchanged — the rename is plugin-identity, not repo-rename.
- **PHPCS config (`phpcs.xml.dist`):** allowed prefix list now `ISFM_` / `isfm_` / `ISFM`.

### Internal-only

- 28 class files renamed in content (autoloader still computes filenames via `str_replace( array( 'ISFM_', '_' ), array( '', '-' ), $class )` so disk filenames stay `class-foo.php` form).

## [0.7.2] — 2026-05-16

Demo content now ships a showcase page so users can see all three embed patterns in one place.

### Added
- **`IDL_Demo_Content::create_demo_page()`** runs after `create_downloads()` and inserts a published WP page (`post_type=page`) titled "i-Downloads — Demo Page" with Gutenberg block markup demonstrating: the Download Entry block (`<!-- wp:i-downloads/download-button {"downloadId":N} /-->`) using the first created download, the Download List block in list mode (`{"layout":"list","limit":6}`), and the Download List block in grid mode (`{"layout":"grid","limit":6}`). Each block sits under a heading + caption explaining what it is. Bilingual content follows the existing `cyrillic_titles` setting.
- **`IDL_Demo_Content::demo_page_content()`** builds the block markup string. All translated content escaped with `esc_html()` before concatenation into the block comments; `downloadId` is cast to `int`.

### Changed
- **`IDL_Demo_Content::create_downloads()`** now returns `list<int>` of created download IDs so the demo page can reference one for the single-download section. Previously returned `void`.
- **`IDL_Demo_Content::remove_demo_posts()`** now queries `post_type => array( 'idl', 'page' )` so the Remove Demo Content button cleans up the new demo page along with the downloads. File cleanup is gated on `get_post_type() === 'idl'` since pages have no associated `idl_files` rows.

## [0.7.1] — 2026-05-16

In-admin theming reference.

### Added
- **"Theming" section on the Display settings tab.** Mirrors the `Customizing appearance` block in `readme.txt` but rendered inside `wp-admin` so it's discoverable before WordPress.org approval (the readme block only renders nicely on the WP.org plugin page). Three collapsible `<details>` blocks: a copy-paste example (open by default), the full table of 18 `--idl-*` CSS variables with defaults and descriptions, and the public BEM class hierarchy. Plus a primary-button link that deep-links to `customize.php?autofocus[section]=custom_css`.
- `.idl-theming-details`, `.idl-theming-snippet`, `.idl-theming-table` styles in `admin/css/admin-style.css` — minimal, scoped to this section.

## [0.7.0] — 2026-05-14

Theming refactor — public stylesheet is now a public API. Replaces the removed Custom CSS textarea (0.6.1) with a WordPress-approved customization path: users override `--idl-*` CSS custom properties from `Appearance → Customize → Additional CSS`. No plugin code accepts user CSS.

### Added
- **CSS custom properties** for every color in `public/css/public-style.css`, defined on `:root` with the `--idl-*` prefix. 18 variables in total covering surfaces (`--idl-card-bg`, `--idl-card-border`, `--idl-row-border`, `--idl-title-band-bg`), typography colors (`--idl-meta-color`, `--idl-empty-color`), the HOT badge (`--idl-badge-hot-bg`, `--idl-badge-hot-color`), and all nine file-type colors (`--idl-icon-pdf-bg` … `--idl-icon-file-bg` plus `--idl-icon-color`). All applied via `var(--idl-*, #fallback)` so the visual default holds even if `:root` is somehow nuked.
- **"Customizing appearance" section in `readme.txt`** between the FAQ and Screenshots, documenting both the 18 CSS variables and the public BEM class hierarchy. Includes a copy-paste snippet showing how to use it from Customizer → Additional CSS.

### Changed
- **File-type colors deduplicated.** Previously the same hex (e.g. `#c0392b` for PDF) was hardcoded twice — once on `.idl-icon--pdf` for the list-mode tile and again on `.idl-grid .idl-meta--type.idl-type--pdf` for the grid-mode badge. Both now resolve through `var(--idl-icon-pdf-bg)` so a single override changes both renderings.
- **Grid-mode meta color consolidated** from `#555` to `#666` so it matches list mode and shares the `--idl-meta-color` variable. Marginal visual shift; users who preferred the darker tone can set `:root { --idl-meta-color: #555; }` in Additional CSS.

### Deliberately excluded
- **No `--idl-btn-bg` / `--idl-btn-color`.** Adding them would either be orphan vars (defined but not applied) or would force a `background:` declaration on `.idl-download-btn` that overrides the theme's `wp-element-button` styling — a visual regression for every existing install. Users wanting button restyling target `.idl-download-btn` directly (documented in the class hierarchy section).
- **No spacing variables** (card padding, grid gap, etc.). Changing those breaks the 1.5:2.7 portrait lock and container-query thresholds. Save for a later release if requested.
- **No admin-side variables.** Admin UI styling isn't a customization surface; users don't customize wp-admin chrome via plugins.

## [0.6.1] — 2026-05-13

WordPress.org plugin review (round 1) fixes.

### Removed
- **Custom CSS feature.** `idl_custom_css` setting, the Advanced-tab textarea, the sanitization map entry, and the `wp_add_inline_style()` enqueue all gone. Reviewer flagged it as arbitrary code injection (Guideline 11 — no custom CSS/JS/PHP). Upgrade path: `IDL_Activator::drop_legacy_columns()` calls `delete_option( 'idl_custom_css' )` so existing rows are removed on activation. Uninstall already wildcards `idl_%`.

### Changed
- **REST permission tightening.** New `IDL_Rest_Api::logs_permission()` callback (`current_user_can( 'idl_view_logs' )`) replaces `editor_permission()` on `/stats/overview` and `/logs`. Both endpoints expose download history; the `idl_view_logs` cap is the same one used by the admin Logs screen.
- **Block render output escaped.** New `idl_allowed_html()` helper in `includes/functions.php` returns a kses allowlist built on `wp_kses_allowed_html('post')` plus `data-*`, `hidden`, `role`, and `aria-*` attributes our card / list / grid templates use. The three block render files (`blocks/download-list/render.php`, `blocks/category-grid/render.php`, `blocks/download-button/render.php`) now wrap their `do_shortcode()` / `ob_get_clean()` output in `wp_kses( $output, idl_allowed_html() )` and drop the previous `phpcs:ignore`.
- **Inline `<style>` moved to enqueued CSS.** `.idl-soon-badge` rules from `admin/views/extensions-tab.php` now live in `admin/css/admin-style.css` (already enqueued by the Settings page).
- **Inline `<script>` replaced with `wp_localize_script`.** TinyMCE modal config (`IDLTmce` global) registered against a data-only script handle (`wp_register_script( 'idl-tinymce-config', false, ... )`) in `IDL_Tinymce::enqueue_assets()`. The TinyMCE plugin (`admin/js/tinymce-plugin.js`, loaded via `mce_external_plugins`) reads `window.IDLTmce` at init time exactly as before.
- **PHP 8.4 chained-constructor syntax rewritten** (`new Class()->method()` → `( new Class() )->method()`) across 14 call sites in 9 files. Reviewer's static analyzer doesn't grok 8.4 syntax even though `Requires PHP: 8.4`. The parenthesized form is parser-compatible back to PHP 7.0 and behaves identically. Files: `i-downloads.php` (bootstrap block), `includes/class-post-type.php`, `includes/class-download-handler.php`, `includes/class-pdf-thumbnail.php`, `includes/class-broken-links-ajax.php`, `includes/class-admin-meta-boxes.php` (6 call sites in this one file alone), `public/views/download-card.php`.
- **`readme.txt` cleanup.** `Contributors:` now `chillic, isoftmionica` (chillic is the WP.org owner account; isoftmionica is the same person under the I-SOFT enterprise). Description no longer references jDownloads by name (defuses the name-confusion concern flagged by the reviewer's AI).

### Documented
- **`wp_ajax_delete-tag` hook** in `IDL_Category_Folders::register_hooks()` now has an explanatory comment: `delete-tag` is WP core's own AJAX action name, not our prefix. The reviewer's tool flagged it as an unprefixed common-word hook (false positive).

### Deferred
- **Plugin name change.** Reviewer's AI flagged "i-Downloads" as not distinctive (single-letter prefix + generic word; pattern similar to jDownloads / JDownloader). We keep the slug for now and will argue with the human reviewer when it surfaces.

## [0.5.2] — 2026-04-18

### Added
- **Query-level RBAC enforcement.** All frontend `idl` queries (shortcodes, archives, taxonomy pages, search) now filter by `_idl_access_role` via a centralized `pre_get_posts` + `posts_clauses` hook in `IDL_Access_Control`. Restricted downloads no longer leak titles, metadata, or file info to unauthorized users. Uses `LEFT JOIN` on postmeta so downloads without `_idl_access_role` meta inherit the global `idl_default_access_role` setting.
- **"Restricted" label** shown to logged-in users who lack the required role — in download cards, `[idl_button]`, `[idl_download]`, and table layout. Previously showed a blank action column.
- **Access check on `[idl_count]`** — returns empty string for restricted downloads to prevent information disclosure.
- **`edit_post` capability check** on REST endpoint `GET /downloads/{id}/files` — admin-facing endpoint now properly gates on WP's mapped capabilities.
- **Password-protection guard** in download handler — `post_password_required()` check blocks direct-URL bypass of password-protected posts.
- **Access Role in Publish box** — replaces WordPress Visibility toggle (Public/Private/Password) with the plugin's own Access Role dropdown. WP Visibility section hidden via CSS for `idl` post type. `post_password` force-stripped on save.
- **Agreement fields moved** from Download Settings to Version & License meta box, grouped with the License picker.

### Removed
- **Download Settings meta box** — emptied after Access Role moved to Publish box and Agreement moved to Version & License. View file `admin/views/meta-box-settings.php` deleted.

### Changed
- **`can_access_download()` fallback** now uses `get_option('idl_default_access_role', 'public')` instead of hardcoded `'public'`.
- **Version Info meta box** renamed to "Version & License" to reflect added Agreement fields.

### Disabled (TODO v1.0)
- `_idl_featured` — will pin downloads to top of category when sort=featured.
- `_idl_external_only` — will prefer external source when download has both local and remote files.
- `_idl_cat_access_role` — will enforce category-level read access in `IDL_Access_Control`.

## [0.5.1] — 2026-04-17

### Fixed
- **Default Access Role** (`idl_default_access_role`) now used as the fallback when rendering and saving the per-download access role meta box. Previously hardcoded to `'public'` in both the display default ([class-admin-meta-boxes.php:112](i-downloads/includes/class-admin-meta-boxes.php#L112)) and the save fallback ([class-admin-meta-boxes.php:155](i-downloads/includes/class-admin-meta-boxes.php#L155)).
- **Download Counting** (`idl_enable_counting`) now gated in `class-download-handler.php`. `increment_count()` is only called when the setting is enabled. Previously the setting was read into `idl_get_settings()` but never checked before counting.
- **Items Per Page** (`idl_items_per_page`) now used as the default `limit` in the `[idl_list]` shortcode. Previously the shortcode hardcoded a default of 10; the setting only affected search results.
- **Custom CSS** (`idl_custom_css`) now enqueued on the frontend via `wp_add_inline_style( 'idl-public', ... )` in `IDL_Shortcodes::enqueue_assets()`. Previously the CSS was saved to the database but never applied to any page.

## [0.5.0] — 2026-04-17

### Added
- **Rate limiting enforcement.** The "Rate Limit (per IP/hour)" setting in Settings → Security now works. Uses per-IP transients (`idl_rl_{hash}`) with `HOUR_IN_SECONDS` TTL. Returns HTTP 429 when exceeded. Fires `idl_rate_limit_exceeded` action with the IP and configured limit for custom logging or ban integration.
- **Hotlink protection enforcement.** The "Block downloads from external referers" checkbox in Settings → Security now checks `HTTP_REFERER` against `home_url()` and blocks mismatches with HTTP 403. Empty referer (direct navigation, privacy extensions) is allowed through — only off-site referers are rejected.
- Registered `idl_block_user_agents` setting placeholder for future user-agent blocklist enforcement.
- Registered `idl_enable_zip_bundle` setting placeholder for planned one-click ZIP bundle of multi-file downloads.
- `hotlink_protection` key added to `idl_get_settings()` return array.

## [0.4.9] — 2026-04-16

### Changed
- **`%i` identifier placeholder** across all custom-table queries in `IDL_File_Manager`, `IDL_License_Manager`, `IDL_Download_Logger`, `IDL_Log_Table`, `IDL_Export`, and `IDL_Rest_Api`. Table names and `ORDER BY` columns now use the WP 6.2+ `%i` placeholder in `$wpdb->prepare()` instead of string interpolation — eliminates every `InterpolatedNotPrepared` and `UnescapedDBParameter` warning without any suppression comment.
- **Admin columns file count** now routes through the cached `IDL_File_Manager::get_files()` instead of a raw `COUNT(*)` query — drops both `DirectQuery` and `NoCaching` warnings and benefits from the object-cache layer added in 0.4.8.
- Added `phpcs:ignore` with rationale to `uninstall.php` wildcard option cleanup (no WP API for wildcard `delete_option()`).

## [0.4.8] — 2026-04-15

### Added
- **Object cache layer** for `IDL_File_Manager` and `IDL_License_Manager`. Hot-path reads (`get_files`, `get_file`, `get_all`, `get`) cache under the `idl_files` / `idl_licenses` groups with `HOUR_IN_SECONDS` TTL. On a 60-item download listing this collapses N+1 file lookups to a single warm-up query plus cache hits. All write paths bust the affected keys via a per-download + per-file key helper; `IDL_File_Manager::bust_cache_for()` is exposed as a public static for external callers (broken-links AJAX, integrity scan, category-folder rename).
- **5-minute transient cache** for the stats dashboard. New `idl_get_stats_overview()` helper in `includes/functions.php` wraps four `COUNT(*)`s + three aggregates behind a single `idl_stats_overview` transient; admin dashboard and REST `stats/overview` share the same cache.
- **`FileManagerCacheTest`** and **`LicenseManagerCacheTest`** — 12 new phpunit tests covering prime, hit, and every write-path bust (`add_external_link`, `update_meta`, `delete_file`, `increment_count`, `update_sort_order`), plus external `bust_cache_for()` invalidation.

### Changed
- **SQL-fragment refactor** in `class-log-table::prepare_items`, `class-export::fetch_rows`, and `class-rest-api::get_logs`. Removed the `$base_sql` / `$where` string-building pattern; each call site now branches on the filter state and passes `$wpdb->prepare()` a single literal SQL string per branch. The `ORDER BY $orderby $order` interpolations stay — `$orderby` is allowlisted and `$order` is hardcoded `ASC|DESC` — but static analysis can now verify the prepare first-arg is a literal. This eliminates every `InterpolatedNotPrepared` and `UnescapedDBParameter` warning on those three files without a single suppression.
- **`IDL_File_Integrity`** — inlined `{$wpdb->prefix}idl_files` at all six query sites (the `$table` local was a readability shortcut that cost a sniff hit per use). `run_scheduled_check` loop body wrapped in a rationale-tagged `phpcs:disable` block.
- **`IDL_Broken_Links_Ajax`** — cache busts centralized in `refresh_inode` and `mark_healthy` (the two chokepoints every handler goes through), plus explicit busts at the reassign sibling-loop and split handler. Class-level `phpcs:disable` with rationale (every `handle_*` calls `$this->guard()` which runs `check_ajax_referer`; the sniff cannot follow the indirection).
- **Structured suppression sweep** — every remaining `phpcs:ignore` across `class-activator`, `class-deactivator`, `class-cron`, `class-download-logger`, `class-category-folders`, `class-admin-meta-boxes`, `class-admin-columns`, `class-download-handler` (the deliberate `wp_redirect` for off-site external links), `class-shortcodes`, `class-tinymce`, `admin/views/settings-page.php`, and `admin/views/log-viewer.php` now carries a rationale a reviewer can verify locally (write-path / cron / activator / one-shot / false-positive / index-backed slow-query hint / read-only display filter).

## [0.4.7] — 2026-04-15

### Added
- **File integrity system.** New `IDL_File_Integrity` class with serve-time and scheduled detection of local files missing from their expected path. Cron hook `idl_integrity_check` runs daily at a configurable time (default 02:30, offset from the 01:00 HOT job). Per-run summary stored in `idl_integrity_last_run` option and surfaced as an admin notice.
- **Inode-based rename recovery.** `IDL_File_Manager::add_local_file()` captures `fileinode()` at upload time. When a file is renamed in place, the scan finds it via stat-loop over the category folder (not a brute-force hash scan), verifies with SHA-256 to guard against inode recycling, and auto-relinks. Gated behind `idl_integrity_use_inode` option (default on, **disable on Windows/NTFS hosting** — non-POSIX filesystems don't expose stable inodes).
- **Broken Links admin screen** at Downloads → Broken Links. `WP_List_Table` subclass with per-row recovery dialog offering cross-category hunt, Move back, Reassign download, Split into new draft, Reupload, Detach. Recovery dialog does one-shot hash verify before committing any move/reassign.
- **Friendly end-user page** (`templates/file-unavailable.php`) replaces the raw `wp_die()` 404 at serve time. Renders with `status_header(503)`, headline "temporarily unavailable", and a "Contact site administrator" mailto button with pre-filled subject and body.
- **Maintenance settings tab** — enable toggle, daily time picker, auto-relink toggle, inode toggle with prominent Windows warning, Run Now button, last-run readout.
- **Auto-republish** on recovery, gated by `_idl_auto_unpublished_at` postmeta so manually-drafted posts are not flipped back to publish by the integrity system.
- **Partial-missing rendering** — in `public/views/download-card.php`, missing files render with `idl-file-item--missing` class (opacity .55, strike-through, no download button) while healthy siblings remain clickable.
- **10 new phpunit tests** under `tests/IntegrityTest.php` covering missing-flag defaults, `handle_missing()` marking + idempotency + conditional unpublish, `try_relink_by_inode()` on renamed files, scan healing previously-missing rows, cron rescheduling on option change, auto-republish flag gating.

### Changed
- `IDL_Download_Handler::serve_local_file()` — when the local file is unreadable, delegates to `IDL_File_Integrity::handle_missing()` + `render_unavailable_page()` instead of `wp_die()`.
- Schema migration adds `is_missing TINYINT(1)`, `missing_since DATETIME`, and `inode BIGINT UNSIGNED` columns to `wp_idl_files`, plus `idx_file_hash` and `idx_is_missing` indexes. `dbDelta()` handles the upgrade idempotently.
- Settings page — new "Maintenance" tab registered alongside existing tabs.
- Broken Links submenu label shows a red badge with the current missing count.

## [0.4.6] — 2026-04-14

### Changed
- **Full WPCS 3.0 pass.** Reduced phpcs violations from 1,575 errors + 399 warnings down to **0 errors + 18 intentional warnings**. Every remaining warning has a rationale-bearing `phpcs:ignore` suppression (direct filesystem ops where `WP_Filesystem` doesn't apply, external `wp_redirect()` for off-site download targets, read-only `$_GET` display filters in admin list tables, reserved-keyword parameter names in autoloaders and filter callbacks, Ghostscript `exec`/`shell_exec` for PDF thumbnails).
- Custom phpcs ruleset (`phpcs.xml.dist`) pinned to WPCS 3.0, PHP 8.4, WP 6.6+. Excludes long-array syntax, docblock sniffs, and template-scope variable globals — keeps short `[]` syntax and the class-file autoloader naming convention while enforcing the rest of WordPress core style.
- `composer.json` now requires PHP `>=8.4` to match the plugin header (was `>=8.1`).

### Added
- **PHPUnit test suite** under `tests/` — 16 tests, 45 assertions, all green on wp-phpunit 6.9 + PHPUnit 9.6.
  - `ActivationTest` — custom tables exist, CPT and taxonomies register, `idl_files_dir()` is under uploads.
  - `FileManagerTest` — add/get/get_files/update_meta/increment_count/delete for external links.
  - `HelpersTest` — `idl_create_draft_download()` title requirement, CPT/status/category/meta wiring; `idl_cyrillic_to_latin()` transliteration; `idl_category_folder_path()` ancestor walking; end-to-end Cyrillic-name → ASCII-folder-path invariant.
- `phpunit.xml.dist` + `tests/bootstrap.php` + `tests/wp-tests-config-sample.php` + `tests/php.ini` + `tests/php-wrapper.bat` (Windows/Local-by-Flywheel harness).

## [0.4.5] — 2026-04-11

### Changed
- Marked Sentinel and Orbit extensions as **Coming soon** in the Extensions tab with an amber badge. Learn More buttons marked `aria-disabled`.

## [0.4.4] — 2026-04-11

### Added
- **Frontend unpublished-download visibility filter.** Drafts and private downloads are now hidden from frontend queries unless the current user's allowed-category set covers them. Implemented via `posts_clauses` for SQL-level OR between `post_status = 'publish'` and "user is in scope" — `WP_Query` can't express this natively.
- **Classic editor category metabox filter.** `get_terms_args` filter scoped to `post.php` / `post-new.php` on `idl` posts injects an `include` list of the user's effective term IDs, so editors only see categories they can actually pick.

## [0.4.3] — 2026-04-11

### Fixed
- External-link downloads silently redirecting to `/wp-admin/`. `wp_safe_redirect()` rejects any URL whose host isn't in WordPress's allowlist and falls back to admin — the opposite of what you want for an intentional off-site link. Switched to `wp_redirect()` with explicit URL validation.

## [0.4.2] — 2026-04-11

### Fixed
- Multi-file grid cards bursting out of their fixed-aspect tile because each file rendered as its own flex row. Cards with a `__title` header (multi-file indicator) now release the 1.5:2.7 aspect lock and stack files compactly, using CSS `:has()` to detect the case.

## [0.4.1] — 2026-04-11

### Fixed
- File-type badge CSS specificity bugs: grid badges rendered grey instead of colored, and list-mode showed duplicate badges next to the big icon tile. `.idl-file-item__meta .idl-meta--type` (2-class) now matches `.idl-file-item__meta .idl-meta` for the hide rule, and type colors use a 3-class selector to beat the fallback.

## [0.4.0] — 2026-04-11

### Changed
- File-type badges on the public download card are now **grid-only**. Single-download views and the Download Button block were showing a duplicate small badge next to the already-colored big icon tile.

## [0.3.9] — 2026-04-11

### Changed
- **Container queries instead of media queries.** The public download list now adapts to whatever container it's dropped into — narrow sidebar, full-width FSE template, two-column layout — independent of viewport. `.idl-list-wrap`, `.idl-grid`, `.idl-category-grid` are query containers; breakpoints moved from `@media` to `@container` with rem-based thresholds so zoom scales them naturally.
- **px → em/rem where lossless.** Grid track minmax (`180px` → `11rem`), list-mode file icon tile (`42px × 52px` → `2.6em × 3.25em`), HOT badge sizing, modal dimensions. Kept px for 1-pixel hairlines, tap-target minimums (WCAG 2.5.5 is in physical px), and dashicon glyph sizing.

## [0.3.8] — 2026-04-11

### Fixed
- Mobile rendering of grid cards — the portrait aspect-ratio was leaving massive whitespace when only one card fit per row. Released the aspect lock on narrow viewports so cards size to their content.

## [0.3.7] — 2026-04-11

### Fixed
- Grid-card title clipping to a single line instead of wrapping. `white-space: nowrap` was cascading from the list-mode title rule; the grid override now explicitly resets `white-space`, `text-overflow`, and puts `-webkit-line-clamp: 3` directly on the title element.

## [0.3.6] — 2026-04-11

### Changed
- Grid-card layout rewritten with three fixed bands: **30% title strip**, **55% meta block**, **15% full-width download button**. Title band gets a distinct light-grey background and bottom divider. Button `padding: 0; line-height: 1` so text actually centers vertically (`.wp-element-button` ships with padding that was pushing text off-center).
- Meta row reflows column-wise in grid mode, `font-size: .95em` (up from `.75em`), dashicons bumped to `18px`.

## [0.3.5] — 2026-04-11

### Changed
- Grid card: title on top with 3-line clamp, file type as a colored inline badge in the meta row, full-width bottom button. Date formatting now falls back to `get_option('date_format')` when the plugin's date format setting is empty.

## [0.3.4] — 2026-04-11

### Changed
- Grid tracks use `repeat(auto-fill, minmax(180px, 1fr))` instead of `repeat(3, 1fr)` so cells never stretch wider than a card when the row is half-empty.

## [0.3.3] — 2026-04-11

### Added
- **"Include subcategories" toggle** on the Download List block (Filter panel) and `[idl_list]` shortcode. Default `true`, matching previous implicit behaviour; can be turned off for "this category exactly" listings.

### Fixed
- Rewrite flush triggered on upgrade fixes `idl_category` taxonomy archive 404s when the slug option is freshly set.

## [0.3.2] — 2026-04-11

### Fixed
- Non-admin users getting locked out of draft save with "you don't have permission to edit this post". `can_edit_download()` returned `false` for posts with no assigned category (fresh auto-drafts), which `map_meta_cap` translated into a `do_not_allow` on `edit_post`. Brand-new drafts now pass through; save-time `tax_input` enforcement still blocks forbidden categories.
- Dropped the save-time "source category" check. By the time `save_post_idl` fires, `wp_insert_post` has already written the new `tax_input` terms, so the "source" read back was actually the target. Source is already enforced by `map_meta_cap` at screen/REST entry, so the save-side check was both broken and redundant.

## [0.3.1] — 2026-04-11

### Added
- `wp_insert_post_data` filter transliterates Cyrillic characters in `idl` post slugs to Latin. Same urldecode-first pattern as the category fix.

### Fixed
- Dropzone click not opening the file picker. `jQuery.trigger('click')` fires a synthetic event — browsers only open the file-picker dialog in response to a real user gesture, which means the native DOM `element.click()` method. Called that directly instead.

## [0.3.0] — 2026-04-11

### Added
- **User-category ACL (write-side permissions).** New `IDL_Category_ACL` class:
  - `_idl_allowed_categories` user meta — array of explicit term IDs.
  - `get_effective()` expands each explicit ID with `get_term_children()` so inheritance works down the subtree.
  - `map_meta_cap` filter on `edit_post` / `delete_post` / `publish_post` denies via `do_not_allow` when the user can't write the download's category. Covers admin UI, REST, inline row actions, quick edit, bulk edit, and all AJAX handlers gated on `current_user_can('edit_post', $id)`.
  - `save_post_idl` priority 1 rejects the save with `wp_die(403)` if posted `tax_input[idl_category]` contains a forbidden term.
  - `pre_get_posts` admin list filter injects a `tax_query` restricting to effective categories. Empty set → shows nothing.
  - Profile UI with collapsible `<details>` category tree (zero JS), admin-only. Branches auto-open when a descendant is selected.
  - Admins (`manage_options`) always unrestricted.

## [0.2.9] — 2026-04-10

### Added
- **Per-file inline metadata editing.** Edit button on each file row opens an inline editor for title + description. `IDL_File_Manager::update_meta()` writes only those two fields; file path / name / size / hash / mime are never touched. Optimistic row update on save.

## [0.2.8] — 2026-04-10

### Removed (Dead-weight purge)
- `wp_idl_files.attachment_id` column dropped via activator migration (`drop_legacy_columns()`, idempotent via `INFORMATION_SCHEMA` check).
- `IDL_File_Manager::attach_media()` method.
- `wp_ajax_idl_attach_media` handler.
- Media-library fallback in `IDL_Download_Handler::resolve_path()`.
- `get_attached_file($file->attachment_id)` in `IDL_Pdf_Thumbnail` — now reads from `file_path`.
- `idl_storage_mode` and `idl_custom_folder` options.
- `_idl_storage_mode` post meta (cleaned up across all posts).
- `idl_attach_file()` and `idl_file_exists_by_hash()` wrapper functions from `functions.php`.
- Storage-mode dropdowns from `settings-page.php` and `meta-box-settings.php`.
- `wp_enqueue_media()` call.

### Changed
- Settings → General now shows a read-only "Storage Location" display with the absolute `idl_files_dir()` path.

## [0.2.7] — 2026-04-10

### Fixed
- Cyrillic category slug transliteration not triggering. `sanitize_title()` URL-encodes non-ASCII characters, so by the time `force_latin_slug()` checked `preg_match('/\p{Cyrillic}/u', …)`, the string was already `%d0%bf…` — pure ASCII, no Cyrillic to match. Fix: `urldecode()` the stored slug before testing and transliterating.

## [0.2.6] — 2026-04-10

### Changed
- `created_idl_category` / `edited_idl_category` hooks register at `PHP_INT_MAX` priority so no later callback can overwrite the slug after we rewrite it.
- Added `error_log()` diagnostics inside `force_latin_slug()` for debugging.

## [0.2.5] — 2026-04-10

### Added
- `pre_term_slug` filter — intercepts and transliterates inside `wp_insert_term()` before the slug is stored. Runs alongside the `created_idl_category` DB safety net.

## [0.2.4] — 2026-04-10

### Added
- `IDL_Category_Folders::force_latin_slug()` — bulletproof DB-level slug rewrite. Reads via `$wpdb`, transliterates, updates via `$wpdb->update()`, invalidates term cache. Handles uniqueness by appending `-2`, `-3`, etc. on collision. Unconditional (removes dependency on filter chains being intact).

### Removed
- `wp_insert_term_data` / `wp_update_term_data` filters — unreliable, replaced by the DB-level approach above.

## [0.2.3] — 2026-04-10

### Added
- **Upload popup rewrite.** Files meta box replaced with tabbed UI:
  - **Upload** — drag-and-drop dropzone with per-file XHR upload and progress bars. Native `click()` on the hidden file input. Files land directly in the target category folder via `idl_sanitize_filename()` + collision check.
  - **From Folder** — lists physical files currently in the category folder, flags tracked vs untracked, one-click link import.
  - **External URL** — the pre-existing URL form, preserved.
- `IDL_File_Manager::add_local_file()` — inserts a DB row for a file already on disk.
- Three new AJAX handlers: `ajax_upload_file`, `ajax_browse_category`, `ajax_import_file`.
- Target-category bar at the top of the meta box; warning state when no category is assigned or the post is unsaved.

### Changed
- Category filter on the admin Downloads list now uses `include_children` explicitly (true by default).

### Removed
- Dependency on `wp_enqueue_media()` and the old Media Library picker flow.

## [0.2.2] — 2026-04-10

### Changed
- PHP requirement bumped to **8.4**. Adopted new-without-parens syntax (`new IDL_X()->register_hooks()` instead of `(new IDL_X())->register_hooks()`) throughout the bootstrap.
- `define('IDL_VERSION', …)` replaced with `const IDL_VERSION` where the IDE suggested it.
- Various string interpolation and arrow-function hygiene fixes from IDE hints.

## [0.2.1] — 2026-04-10

### Added
- **Custom folder + category filesystem architecture.** First cut. Every `idl_category` term maps to a physical folder under `wp-content/uploads/idl-files/`, nested by slug chain.
- `idl_files_dir()` helper with static cache.
- `idl_category_folder_path(int)` and `idl_category_fs_path(int)` helpers that walk the ancestor chain.
- **`IDL_Category_Folders` class**:
  - Folder creation on `created_idl_category`.
  - Folder rename on `edited_idl_category` (with prefix-replace SQL updating all affected `idl_files.file_path` rows in one query).
  - Blocking error on category delete if any downloads are still assigned.
  - Auto-move files on disk when a download's category assignment changes (`set_object_terms` hook).
- **Filename sanitization pipeline** (`idl_sanitize_filename()`):
  - Strip duplicate extension (`file.pdf.pdf` → `file.pdf`).
  - Lowercase extension against allow-list from settings.
  - Serbian Cyrillic → Latin transliteration.
  - `remove_accents()` for Latin diacritics.
  - Slugify to `[a-z0-9-]`.
  - 80-char stem length cap, blocking error above.
- `idl_filename_collision()` blocking-collision check.
- `idl_cyrillic_to_latin()` and `idl_latin_to_cyrillic()` transliteration maps (digraph-aware).
- `idl_autofill_title()` — Latin → Cyrillic conversion for the title field when the "Cyrillic titles" setting is on.
- `.htaccess` deny-all written to `idl-files/` on activation (Apache; Nginx handled via settings hint).
- Auto-upgrade on version mismatch via `plugins_loaded` priority-1 version check that calls `IDL_Activator::activate()`.
- Settings → General: **Allowed File Extensions** textarea, **Cyrillic Titles** switch.
- Single-download page template now reads `idl_files_dir()` with `realpath` path-traversal guard.

### Changed
- `IDL_Download_Handler::resolve_path()` now uses `idl_files_dir()` as the single source of truth.
- `plugins_loaded` bootstrap registers `IDL_Category_Folders`.

### Fixed
- Single download page 404 from the activation-hook `flush_rewrite_rules()` firing before `plugins_loaded` (CPT not yet registered). Deferred flush flag pattern: `idl_flush_rewrite_rules` option set on activation, consumed at `init` priority 999.
- `idl_mime_icon_class()` fatal redeclaration — moved from the inline `download-card.php` template (which was included once per download in a list) into `functions.php`.
- Download Button block rendered as a bare button instead of a full card — now loads `get_post()` and renders `download-card.php`.
- Live-search insert UI on the Download Entry block, with debounced `apiFetch`.
- Global **Default Button Text** setting in Settings → Display.
- Classic editor TinyMCE insert button with modal search.

[0.4.5]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.4.5
[0.4.4]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.4.4
[0.4.3]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.4.3
[0.4.2]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.4.2
[0.4.1]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.4.1
[0.4.0]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.4.0
[0.3.9]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.9
[0.3.8]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.8
[0.3.7]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.7
[0.3.6]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.6
[0.3.5]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.5
[0.3.4]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.4
[0.3.3]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.3
[0.3.2]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.2
[0.3.1]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.1
[0.3.0]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.3.0
[0.2.9]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.9
[0.2.8]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.8
[0.2.7]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.7
[0.2.6]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.6
[0.2.5]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.5
[0.2.4]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.4
[0.2.3]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.3
[0.2.2]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.2
[0.2.1]: https://github.com/isoft-mionica/i-downloads/releases/tag/v0.2.1
