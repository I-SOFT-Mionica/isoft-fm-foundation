# Public API for extensions

What other plugins (including the paid I-Soft File Manager extensions) may rely on. Everything listed here keeps its name, arguments and meaning across releases; a change goes through a deprecation period first. Anything not listed is internal and may change in any release.

A test (`PublicApiContractTest`) fails if a function or hook below disappears, so this list and the code cannot drift apart silently.

Conventions: functions are plain functions with the `isoft_fmf_` prefix. Nothing here makes a network request. Everything that changes what existing sites do is opt-in and inert until called.

## Registering an extension

- `ISOFT_FMF_Extension_Api::register( array $args )` / `isoft_fmf_register_extension()` with `slug`, `name`, `version`, inside the `isoft_fmf_extensions_init` action (fired on `init`, priority 20).
- `isoft_fmf_notify_admin( $message, $type, $key, $data )` queues an admin notice. With a `$key`, it replaces an unseen notice with the same key; `$data` is kept with it. `isoft_fmf_queued_notice( $key )` returns that unseen notice (or null), so a caller can fold repeats into one notice with running totals instead of queuing one per run.

## Admin menu

- `isoft_fmf_admin_parent_slug()` returns the slug of the Downloads menu (`edit.php?post_type=isoft_fmf_file`). Add extension screens with `add_submenu_page( isoft_fmf_admin_parent_slug(), ... )`.
- Capabilities: the `isoft_fmf_*` family (`isoft_fmf_manage_settings`, `isoft_fmf_manage_categories`, `isoft_fmf_view_logs`, `isoft_fmf_record_downloads`, ...). Administrators have all of them.

## Creating and reading content

| Function | Purpose |
|---|---|
| `isoft_fmf_create_draft_download( array $args ): int\|false` | `title`, `description`, `category_id`, `access_role`, `license_id`, optional `post_date` (`Y-m-d H:i:s`, site time; ignored when not a real date), optional `slug` (feature `draft_slug`: Latin rule applied and made unique at once, so `get_post_field( 'post_name', $id )` right after the call is the final slug) |
| `isoft_fmf_create_category( array $args ): array\|WP_Error` | Feature `create_category`. `name`, `parent` (term ID, 0 for top), optional `slug` (Latin rule applied), `description`, `access_role` (`public`, `subscriber`, `contributor`, `author`, `editor`, `administrator`), `license_id`, `pending` (bool), `icon` and `sort_order` (0.20.0, feature `library_write`: the same values as the category screen). Returns `term_id`, the actual `slug` and the storage-relative `path`; the folder exists on return. A taken slug gets a suffix, never an error. An unknown parent, role or license is refused (`isoft_fmf_invalid_category`) and nothing is created. The same name in the same place returns `term_exists` with the existing term ID as the error data. A name longer than 200 characters as stored (an `&` counts as 5) is refused with `isoft_fmf_invalid_category`, here and on the admin screen: shorten it yourself and keep the full title in `description`. PHP only, not reachable over REST |
| `isoft_fmf_find_license( array $by ): int` | Feature `license_api`. By `slug`, `title` (any case) and/or `url` (trailing slash ignored); every key given must match. Returns the ID, or 0. PHP only |
| `isoft_fmf_create_license( array $args ): int\|WP_Error` | Feature `license_api`. `title` (required), optional `slug`, `url`, `description`, `full_text`. Never becomes the site's default license. A taken slug returns `isoft_fmf_license_exists` with the existing ID as the error data. PHP only |
| `isoft_fmf_set_download_license( $download_id, $license_id ): int\|WP_Error` | Feature `download_license`. A license ID, `ISOFT_FMF_License_Resolver::INHERIT` (-1: follow the category, then its parents) or 0 (none). Returns the license the download now resolves to (0: none). An unknown download or license is refused (`isoft_fmf_invalid_download`, `isoft_fmf_invalid_license`). Fires `isoft_fmf_content_changed`. A download whose license was never set has none, even when its category has one: an importer that wants the category's license sets -1. (Since 0.20.0 a download opened new in the block editor starts on -1, like its access role; downloads made by functions, imports or WP-CLI do not.) `isoft_fmf_create_draft_download()` takes the same -1 in `license_id`. PHP only |
| `isoft_fmf_add_external_link( $download_id, $url, $args ): int\|WP_Error` | Feature `external_link`. A file row that sends the visitor to `$url` and is counted like any download. Only `http` and `https` addresses with a host (`isoft_fmf_invalid_link` otherwise). `$args`: `title` (default the address), `is_mirror`, `sort_order`, `created_at`. Fires `isoft_fmf_file_uploaded` and `isoft_fmf_content_changed`. PHP only |
| `isoft_fmf_set_download_count( $file_id, $count ): bool` | Feature `set_download_count`. Set a file's counter to an absolute value and refresh the download's total. Writes no log rows, so carried-over counts stay out of the statistics; a re-run changes nothing. False for a negative count or an unknown file. PHP only |
| `isoft_fmf_set_file_created_at( $file_id, $created_at ): true\|WP_Error` | Feature `file_created_at` (1.0.1). Change the date a file was added, the date its download card shows; for importers repairing carried-over dates. `$created_at` is `Y-m-d H:i:s` site time, a real date not in the future (checked as `isoft_fmf_attach_file()` checks it), else `isoft_fmf_bad_date`; an unknown file is `isoft_fmf_file_not_found`. Setting the same date again changes nothing. Announces `isoft_fmf_content_changed` (`download`) once per changed file: wrap bulk runs in `isoft_fmf_suspend_content_changed()` / `isoft_fmf_resume_content_changed()`. PHP only |
| `isoft_fmf_attach_file( $download_id, $source_abs, $args ): int\|WP_Error` | Put a server file into the download's category folder and register it. `mode`: `copy` (default), `move` (source removed only after the row is saved), `in_place` (file already sits directly in the category folder; renamed to its sanitized name if needed). A name clash returns `isoft_fmf_filename_collision`; nothing is renamed silently. Symlinks and non-regular files are refused. Optional `created_at`. PHP only, not reachable over REST |
| `created_at` on `isoft_fmf_attach_file()`, `isoft_fmf_attach_remote_file()`, `isoft_fmf_add_external_link()` | Feature `library_write` (0.20.0). When the file was added, `Y-m-d H:i:s` in site time, so a moved file keeps its date. A malformed date or one in the future is refused (`isoft_fmf_bad_date`), never replaced by today |
| `isoft_fmf_get_file( $file_id ): ?array` | Feature `file_info` (0.20.0). Any file, whatever its download's status or access: `id`, `download_id`, `type` (`local`, `external`, `remote`), `title`, `description`, `name` (stored file name), `rel_path` (local only), `size`, `mime`, `sha256`, `external_url` (external only), `is_mirror`, `is_missing`, `is_unavailable`, `missing_since`, `download_count` (this file), `sort_order`, `created`. Null for an unknown ID. Not a visibility check: use `isoft_fmf_public_file()` for that |
| `isoft_fmf_get_download_files( $download_id ): array` | Feature `library_read` (0.20.0). Every file row of a download in display order, in the shape above |
| `isoft_fmf_file_for_name( $original_name, $category_id ): int` | Feature `file_info` (0.20.0). The stored file a new file with this name would collide with in the category, or 0. Same rule as the collision check, so `Plan.PDF` finds `plan.pdf`. An untracked file on disk with that name still blocks an upload but returns 0 here |
| `isoft_fmf_replace_file( $file_id, $source_abs, $args ): array\|WP_Error` | Feature `replace_file` (0.20.0). Replace a stored local file's content from a file elsewhere on the server; its name, path, counts and log stay. `$args`: `mode` `copy` (default) or `move` (source removed only after success), `original_name`, `context` (passed to the veto). The veto runs on the source first (`origin` `replace`, with `file_id`). The new content is written to a hidden temporary file in the same folder and renamed over the old one, so a refusal or a failure leaves the old file and row exactly as they were. Updates hash, size, type and inode, clears a missing state, marks the download as updated (below), fires `isoft_fmf_file_replaced` and `isoft_fmf_content_changed` once. Returns `file_hash`, `file_size`, `previous_hash`. Refused: remote and external files, a source that is a symlink or not a regular file, and a source inside Foundation's storage (`isoft_fmf_source_in_storage`) |
| `isoft_fmf_mark_download_updated( $download_id ): bool`, `isoft_fmf_download_updated_at( $download_id ): int`, `isoft_fmf_download_is_updated( $download_id ): bool` | Feature `updated_mark` (0.20.0). Mark a download as updated now: its modified date moves to now (no save hooks run) and it remembers the time (`updated_at`, Unix time, 0 if never). `is_updated` is true while that is within the site's "Show Updated for N days" setting (Settings > Display, 0 = off, the default). `isoft_fmf_replace_file()` calls it; the public API reports `updated` and `updated_at` |
| `isoft_fmf_get_licenses(): array` | Feature `library_read` (0.20.0). Every license: `id`, `title`, `slug`, `description`, `full_text`, `url`, `is_default`, `sort_order` |
| `isoft_fmf_get_download_meta( $download_id ): ?array`, `isoft_fmf_set_download_meta( $download_id, $values ): array\|WP_Error` | Feature `download_meta` (0.20.0). A download's own fields by plain name: `version`, `changelog`, `author_name`, `author_url`, `date_published`, `require_agree`, `agree_text`, `featured`, `is_hot`, `external_only` (the last four and `require_agree` are booleans). Each value is cleaned as the edit screen cleans it; an unknown name refuses the whole call (`isoft_fmf_unknown_field`); one `isoft_fmf_content_changed` per call. Returns the fields after the change. The `_isoft_fmf_*` meta keys behind them are internal |
| Category icon and order | `_isoft_fmf_cat_icon` and `_isoft_fmf_cat_sort_order` term meta may be read with `get_term_meta()`. Write them with `isoft_fmf_create_category()` |
| `isoft_fmf_get_download_access( $download_id ): ?array`, `isoft_fmf_get_category_access( $term_id ): ?array` | Feature `access_info` (0.20.0). A download's own `access_role` (a role slug or `inherit`) and `license_id` (a license ID, -1 follow the category, 0 none or never set), plus `effective_access_role` and `effective_license_id`, what it resolves to. A category's own `access_role` (`''` = none of its own) and `license_id` (0 = none). Null for an unknown ID. The meta keys behind them are internal; write with `isoft_fmf_set_download_license()` |
| `isoft_fmf_file_exists_by_hash( $sha256 ): int` | ID of a stored file with this SHA-256, or 0 (also for malformed input) |
| `isoft_fmf_get_local_files( $after_id = 0, $limit = 200 ): array` | Local file rows in ID order for batch sweeps: `id`, `download_id`, `abs_path`, `file_hash`, `file_size`, `is_missing`. Limit 1 to 1000 |
| `isoft_fmf_accept_file_content( $file_id ): array\|WP_Error` | Accept a stored file's current content as its new baseline (re-hash, save hash and size). Runs the veto first (`origin` `accept`). Returns `changed`, `file_hash`, `file_size`; fires `isoft_fmf_file_replaced` only when the content really changed |
| `isoft_fmf_relink_file( $file_id, $new_rel_path ): true\|WP_Error` | Point a file row at where its file now lives inside storage. Same category folder: the row is updated. Another category's folder: the download and its other files move to that category, as the Broken Links reassign recovery does. Refuses paths outside storage, symlinks, folders, and paths another row owns |
| `isoft_fmf_set_file_unavailable( $file_id, $unavailable ): bool`, `isoft_fmf_file_is_unavailable( $file_id ): bool` | Hold a file back without deleting it: it stays listed, its button becomes a passive label, the download handler answers with the "temporarily unavailable" page (503, `Retry-After`), ZIP bundles skip it, the public API reports `unavailable: true` with no `download_url` |
| `isoft_fmf_unavailable_label(): string` | The text shown instead of the button for missing or unavailable files (Settings > Display, default "Temporarily unavailable") |
| `isoft_fmf_user_can_write_category( $user_id, $term_id ): bool` | Whether a user may add content to a category, by the per-user category rules |
| `isoft_fmf_category_for_folder( $rel_folder ): int` | Category that owns a storage folder, or 0. Pending categories count |
| `isoft_fmf_file_for_path( $rel_path ): int` | File row registered at a storage-relative path, or 0 |
| `isoft_fmf_category_folder_path( $term_id ): string` | The folder of a category, relative to storage |
| `isoft_fmf_files_dir(): string` | Absolute storage root |
| `isoft_fmf_sanitize_filename()`, `isoft_fmf_autofill_title()`, `isoft_fmf_cyrillic_to_latin()` | Filename and title helpers |
| `isoft_fmf_record_download( $file_id, $context )` | Record a download served elsewhere (see `idempotency_key`) |
| `isoft_fmf_client_ip()` | The visitor's address, honouring the Client IP source setting |

## Moving the download log (feature `log_transfer`, 0.20.0)

For moving a library to another Foundation site with its history. PHP only; the caller decides who may use them.

| Function | Purpose |
|---|---|
| `isoft_fmf_export_log( $after_id = 0, $limit = 500 ): array` | Log rows in ID order, every column (`id`, `download_id`, `file_id` (0: a ZIP bundle), `user_id`, `user_login`, `ip_address`, `user_agent`, `referer`, `license_id_at_download`, `idempotency_key`, `downloaded_at`, `log_date`). Limit 1 to 5000; keep the last `id` as your cursor |
| `isoft_fmf_export_daily( $after_download_id = 0, $after_date = '', $limit = 500 ): array` | Daily statistics rows (`download_id`, `log_date`, `count`) ordered by download, then day, after that position |
| `isoft_fmf_import_log_rows( $rows ): array\|WP_Error` | Insert rows already re-keyed to this site: `download_id`, `file_id` (must belong to that download, or 0), `downloaded_at` (`Y-m-d H:i:s`, site time, not in the future), `idempotency_key` (required, up to 64 of `A-Za-z0-9._:-`; a hash of source host and source log ID works); optional `user_id` (kept only when the user exists here), `license_id_at_download`, `ip_address`, `user_agent`, `referer`. No hooks, no counters, no daily rows. A key already stored for the same file is skipped, so a re-run adds nothing twice. Personal fields are kept only when this site has detailed logging on, as for its own downloads. Returns `inserted`, `skipped`, `invalid`. Refused (`isoft_fmf_logging_disabled`) when this site's log is off |
| `isoft_fmf_import_daily_rows( $rows, $replace = false ): array` | Daily rows for days whose log rows the source no longer has. Adds to a day's count, or with `$replace` sets it. Returns `written`, `invalid` |
| `isoft_fmf_rebuild_daily( $download_ids ): int` | Recount the daily rows of these downloads from their log rows: days with log rows get exactly their count, days without any are left alone. Returns how many downloads were recounted |

Set the counters themselves with `isoft_fmf_set_download_count()`. **Retention:** the target's daily purge deletes log rows older than its retention setting (`isoft_fmf_log_retention_days`, default 365), imported rows included; raise it before importing an older log. The daily table is never purged.

**Privacy (feature `privacy_tools`):** the log is in WordPress's personal data export and erasure (Tools). A person's rows are those with their user ID; erasing keeps the row (counts and statistics stay right) and clears user, login, IP address, user agent and referer.

## Download links without a query string (feature `clean_links`, 0.20.0)

Off by default (Settings > Advanced, needs pretty permalinks). When on, `isoft_fmf_get_download_url()` returns `/<base>/<file id>/<file name>` and `isoft_fmf_get_bundle_url()` `/<base>/zip/<download id>/<slug>.zip`; `<base>` is a setting (`isoft_fmf_clean_links_base()`, default `file`). Only the ID matters, the name is for people and browsers. Classic `?isoft_fmf_download=` links keep working, and so do links under the last five earlier bases after the setting changes. A download that needs a token keeps `?nonce=` on the clean path. Every gate (access, hotlink, user agent, rate limit) runs as before. `isoft_fmf_clean_links_enabled()` says whether it is on.

## Search (feature `search`, 1.0.0)

`isoft_fmf_search( string $q, array $args = array() ): array` searches the downloads the current visitor may open. Check `isoft_fmf_has_feature( 'search' )` first.

- **Arguments**, all optional:
  - `per_page`: 1 to 50, default 10;
  - `page`: 1-based;
  - `category`: a term ID; 0 means all;
  - `include_subcategories`: with `category`; default true.

  There is no user argument: results are always for the current visitor.
- **Returns** `array( 'total' => int, 'items' => array )`, one item per download, best first. Each item has:
  - `id`, `title` (as stored, not escaped), `url` (the download's page);
  - `excerpt`: plain text, at most 200 characters;
  - `date`: ISO 8601, site time zone;
  - `score`: higher is better; compare within one call only;
  - `matched_in`: a subset of `title`, `description`, `file_name`, `category`, `tag`;
  - `categories`: each with `id`, `name` and `url`;
  - `files`: each with `id`, `name` and `url`, where `url` is the counted link from `isoft_fmf_get_download_url()`. Mirrors are left out.

  An empty or 1-character query returns `total` 0 and no items. It never returns a WP_Error.
- **Access:** the same rules as the listings. That covers access roles, the category ACL, pending categories hidden and published only. `total` counts only those. The matching runs inside an ordinary `WP_Query`, so language plugins filter it as they filter the listings.
- **Matching:** text and query are normalised the same way:
  1. lower case;
  2. Cyrillic to Latin;
  3. `č ć → c`, `š → s`, `ž → z`, `đ → dj` (so `dž → dz`);
  4. anything not a letter or digit becomes a space.

  Every query word of 2 characters or more must match the start of a word in one of these, which need not be the same for every word:
  - the title;
  - the description (content and excerpt);
  - an attached file's title or name;
  - the name of a category or tag the download is filed under directly.

  So `resenje`, `rešenje` and `решење` find the same downloads.
- **Order:** a title hit outranks the rest, and a whole word outranks a word start. On a tie, the newer download comes first. Only the order is promised.
- **Filters for add-ons:**
  - `isoft_fmf_search_item( array $item, WP_Post $post )` adds keys to a result, under the add-on's own name. Foundation's keys keep Foundation's values.
  - `isoft_fmf_search_score( int $score, WP_Post $post, string $q )` raises or lowers a score before sorting and paging. It cannot add results or bring back one the visitor may not see.
  - `isoft_fmf_search_index_text( string $text, WP_Post $post )` (feature `search_index_text`) adds text a download is found by, such as an official number (`02-15/2025` is then found by `02-15`). It is matched like the description and reported as `description` in `matched_in`. It runs when the download is indexed: call `isoft_fmf_content_changed( 'download', $id )` when the text changes. After an add-on is first activated, existing downloads pick the text up with a rebuild (Settings > Maintenance, or `wp isoft-fmf search-index rebuild`).
- **Over HTTP:** `GET /isoft-fm-foundation/v1/public/search?q=&per_page=&page=&category=&include_subcategories=` returns the items as the body, with `X-WP-Total` and `X-WP-TotalPages`. It is only available while the public API is on.
- **Foundation's own search:** the search form (`[isoft_fmf_search]`, also the list's `show_search`) and the `search` parameter of `GET /public/downloads` use the same matching. The latter keeps the order it is asked for.
- **The index** (`{prefix}isoft_fmf_search`) follows every `isoft_fmf_content_changed`, also while announcements are suspended, and category and tag renames and deletions. A new or outdated index is rebuilt in budgeted chunks:
  - on admin requests;
  - after the daily cron;
  - from Settings > Maintenance;
  - with `wp isoft-fmf search-index rebuild`.

  Until a rebuild finishes, downloads not yet indexed are not found.

## Which downloads a visitor may see (feature `visible_downloads`, 1.0.0)

`isoft_fmf_visible_downloads( array $ids ): int[]` returns the given download IDs the current visitor would see in Foundation's listings, in the given order. Use it before showing links to downloads an add-on has stored itself, so a visitor never gets a link that leads nowhere.

- The rules: published only; not in a pending category; the visitor meets the download's effective access role (its own, its categories', or the site default). Administrators skip the role check, as in the listings.
- Password-protected downloads are kept; the listings show them and ask for the password on open.
- It answers for the current user, the same on front-end, admin and REST requests. As everywhere in Foundation, category managers and background jobs (cron, WP-CLI) also see downloads in pending categories. Unknown IDs, other post types and duplicates are dropped.

## Adding to Foundation's pages (1.0.0)

- **Cards and lists:** action `isoft_fmf_card_meta_extras( WP_Post $post )`, in the card's meta line. Since 1.0.1 it also fires on the list card of a download with no files, after "No files available.".
- **Single download page:** action `isoft_fmf_single_download_extras( WP_Post $post )`, at the end of Foundation's details inside `.isoft-fmf-single-download`. Print your own escaped section with your own classes.
- **Which downloads a list shows:** filter `isoft_fmf_listing_query_args( array $query_args, array $atts )` for `[isoft_fmf_list]` and the list block. For an attribute of your own, two steps:
  1. **Shortcode:** accept the attribute through WordPress's `shortcode_atts_isoft_fmf_list` filter. Then it is in `$atts`.
  2. **List block:** register the attribute on `isoft-fm-foundation/download-list`:
     - in PHP, with `register_block_type_args`;
     - in the editor, with `blocks.registerBlockType`.

     Then map it to a shortcode attribute with the filter `isoft_fmf_list_block_atts( array $atts, array $attributes, ?WP_Block $block )`. Values must be scalars, square brackets are removed, and Foundation's own attributes keep Foundation's values.

## What counts as public

One rule, so front ends, gateways and extensions never re-implement it:

- `isoft_fmf_download_is_public( $download_id ): bool` - published, no password, effective access role public, not under a pending category. Filter `isoft_fmf_download_is_public`.
- `isoft_fmf_category_is_public( $term_id ): bool` - neither it nor any ancestor requires a role, and it is not pending.
- `isoft_fmf_public_file( $file_id ): ?array` - a local file an anonymous visitor may download, with `id`, `download_id`, `abs_path`, `rel_path`, `name`, `size`, `mime`, `sha256`; null when the download is not public, the file is external, missing or unavailable, the download is "external links only", or the path does not resolve inside storage.

The public REST API applies the same rule: downloads under a pending category are left out of lists (totals stay right) and answer 404 singly, and unavailable files carry no `download_url`.

## Feature detection

In PHP: `isoft_fmf_features(): string[]` and `isoft_fmf_has_feature( $feature ): bool`. Over HTTP: `GET /isoft-fm-foundation/v1/public/info` (only while the public API is on) returns `name`, `version`, `api` (1), the same `features` and a few public `settings`. Identifiers: `public_api`, `gates`, `record_downloads`, `record_idempotency`, `content_changed`, `pending_categories`, `unavailable_files`, `category_path`, `public_rule`, `attach_file`, `pre_attach_veto`, `file_state`, `thumbnail_sizes`, `task_budget`, `create_category`, `draft_slug`, `set_download_count`, `attention_screen`, `remote_files`, `license_api`, `external_link`, `range_requests`, `download_license`, `public_remote_file`, `remote_416`, `file_info`, `replace_file`, `library_read`, `library_write`, `download_meta`, `log_transfer`, `privacy_tools`, `updated_mark`, `clean_links`, `access_info`, `search`, `search_index_text`, `visible_downloads`, `file_created_at`. They are only ever added. Filter `isoft_fmf_features` (extensions add identifiers prefixed with their slug). Test features, not version numbers.

A download's `thumbnail` carries `sizes`: every generated size plus `full`, each with `width`, `height`, `mime_type`, `source_url`, in the shape of WordPress' REST `media_details.sizes`.

Categories in the public API carry `path`: the slug chain from the top (`reports/2026`), the same as the storage folder and the archive URL.

## Pending categories

A category can be held back from the public until approved: it exists and files can be filed in it, but it (and everything beneath it) is hidden from visitors in category lists, shortcodes, blocks, the public REST API, download category lists, the category archive (404) and sitemaps.

- `isoft_fmf_set_category_pending( $term_id, $pending ): bool`
- `isoft_fmf_category_is_pending( $term_id ): bool`
- Action `isoft_fmf_category_pending_changed( $term_id, $pending )`.
- Users who can manage categories, cron and WP-CLI see pending categories. Pass `'isoft_fmf_include_pending' => true` to a `get_terms()` call to include them explicitly.
- Approving a category does not publish its downloads.
- Admin category lists show a Status column and an Approve action.

## Remote files

A third kind of file (`file_type` `remote`, feature `remote_files`): its content lives elsewhere, and the row holds no path and no URL. The plugin that owns it keeps its own reference, keyed by file ID. Foundation makes no network request for these.

- `isoft_fmf_attach_remote_file( $download_id, $args ): int|WP_Error`: `file_name` (required), optional `title`, `file_size`, `file_mime`. Fires `isoft_fmf_file_uploaded` and `isoft_fmf_content_changed`. PHP only.
- `isoft_fmf_update_remote_file( $file_id, $args ): true|WP_Error`: the same keys, and only those passed change.
- Both clean the name and refuse a type in `isoft_fmf_blocked_extensions()` with `isoft_fmf_blocked_file_type`. The name is treated as untrusted. Nothing builds a filesystem path from it.

Filter `isoft_fmf_resolve_remote_file( $resolution, $file, $context )` delivers the file. It runs after the status, password, access, hotlink, user-agent, rate-limit and unavailable checks and `isoft_fmf_before_download`, so a visitor who is refused never reaches it. `$context` has `download_id`, `range` (the raw Range header or '') and `head` (true for a HEAD request: Foundation sends the headers and does not call `stream`, so do not open the cloud file for it). Answers:

- `null` or a `WP_Error`, or anything unusable: the "temporarily unavailable" page (503), not counted. With nothing answering, that is what visitors see. An exception counts as no answer.
- `array( 'mode' => 'redirect', 'url' => $url )`: an http or https redirect, sent with no-cache headers.
- `array( 'mode' => 'proxy', 'stream' => $callable, 'headers' => array(), 'status' => 200 )`: Foundation sends its download headers (the type, attachment, nosniff, no-store), then calls `stream`, which echoes the body. Output buffers are off and the time limit is lifted where the host allows it. From `headers`, only `Content-Length`, `Content-Range`, `Accept-Ranges`, `ETag` and `Last-Modified` are used. `status` may be 206.
- `array( 'mode' => 'proxy', 'status' => 416, 'headers' => array( 'Content-Range' => 'bytes */<size>' ) )`: the range cannot be satisfied (it starts past the end, or `bytes=-0`). Foundation sends 416 with that `Content-Range`, `Content-Length: 0` and no body; `stream` is not needed and not called. Not counted. Feature `remote_416` (0.19.5); an older Foundation turns any other status into 200, so check the feature before answering 416.

The download is counted only after a usable answer, by what is sent (0.19.5): a proxied 200 counts (the whole file, whatever range was asked), a 206 counts when its `Content-Range` starts at byte 0 (without one, when the Range header does), a 416 never. For a redirect Foundation cannot see what the cloud sends, so it counts when there is no Range header or it starts at byte 0. A HEAD request is never counted, for any kind of file.

A gateway that serves downloads itself (a headless site) calls `isoft_fmf_resolve_public_remote_file( $file_id, $range = '', $head = false ): ?array` (feature `public_remote_file`). It applies the anonymous-visitor rule (public download, not "external links only", a remote file not held back) and asks the filter as user 0, exactly as the handler does, so the gateway follows any check Foundation adds later. It returns `array( 'mode' => 'redirect', 'url' )` or `array( 'mode' => 'proxy', 'stream', 'headers', 'status' )`, already cleaned: an http(s) URL, only the headers that describe the body, status 200, 206 or 416 (send a 416 with its `Content-Range` and an empty body, without calling `stream`). Null means the file may not or cannot be delivered: answer 503. It does not count and does not fire `isoft_fmf_before_download`. Record a served download with `isoft_fmf_record_download()` when `isoft_fmf_remote_response_counts( $resolution, $range )` is true and it was not a HEAD (0.19.5; before, `isoft_fmf_range_counts( $range )`, which still works for redirects). Rate limits, the user-agent blocklist and hotlink protection need the real visitor and stay the gateway's own.

Remote files are never put in a ZIP bundle. On the card, in shortcodes and in the public API they appear like local files, with a button or `download_url` through Foundation's handler (`type: remote`, `url: null`). They are not external links, so a download set to "external links only" does not show them. `isoft_fmf_public_file()` returns null for them; a gateway that serves files itself uses `isoft_fmf_resolve_public_remote_file()` instead (below). Integrity checks and Broken Links ignore them: report a dead file with `isoft_fmf_set_file_unavailable()`. Deleting one fires `isoft_fmf_file_deleted`, and there is nothing on disk to remove.

## Needs attention

One screen (Downloads > Needs attention, capability `isoft_fmf_manage_settings`) lists everything waiting on a person. Foundation fills it with missing files, categories waiting for approval, tasks that stopped early and files marked unavailable. Feature `attention_screen`.

Add a list inside `isoft_fmf_extensions_init`:

`isoft_fmf_register_attention_source( string $id, array $args ): bool`

| Key | Meaning |
|---|---|
| `label` | Heading of the list |
| `count` | `callable(): int`. The total number of items `items` can return, across all pages: it is the list's number, its paging and its share of the menu number. Runs on admin page loads, so it must be cheap |
| `items` | `callable( int $page, int $per_page ): array` of items, for that page only |
| `handle_action` | Optional. `callable( string $item_id, string $action ): true\|WP_Error`. Check the item's current state and any capability of your own here. Foundation has already checked the screen capability and the nonce |
| `capability` | Optional. The list is shown only to users with it |
| `in_menu_count` | Optional, default true. False lists the items without adding to the menu number. Use it for a state someone chose, which would otherwise keep the number from reaching zero |

An item is an array with `id` and `name`, and optionally `reason`, `date` (Unix timestamp), `download_id`, and `actions`. Each action has a `label` and either a `url` (a plain link) or an `action` (a key handed back to `handle_action` by a POST). An item without an `id` or `name` is dropped.

Each source keeps its own storage, so a deactivated plugin's items go with it. All text is treated as plain text and escaped by Foundation. A callback that throws shows "This list could not be read" and does not affect other lists. A list with nothing in it is not shown. `isoft_fmf_attention_url( $source )` links to the screen or to one list.

## Hooks

Actions: `isoft_fmf_file_uploaded( $file_id, $download_id )`, `isoft_fmf_file_deleted` (before the row goes), `isoft_fmf_file_removed_from_disk( $rel_path, $file_id, $download_id )` (an editor's delete also removed the stored file; skipped while another row uses the same path, and switched off by returning false from the filter `isoft_fmf_delete_file_from_disk( $remove, $file )`), `isoft_fmf_file_replaced( $file_id, $download_id )` (content replaced on purpose: a Broken Links reupload or `isoft_fmf_accept_file_content()`), `isoft_fmf_file_availability_changed( $file_id, $download_id, $unavailable )`, `isoft_fmf_integrity_check_complete( $summary )`, `isoft_fmf_download_logged`, `isoft_fmf_content_changed( $type, $id )` with `isoft_fmf_suspend_content_changed()` / `isoft_fmf_resume_content_changed()`. This is the one hook a static build or cache needs: it fires for downloads saved, trashed or deleted, file changes, licenses, category and tag edits (including Foundation term meta), term assignments and pending state. `$type` is `download`, `license`, `category`, `tag`, or `bulk` (id 0) after a suspended batch. It can fire more than once per request; listeners should be idempotent.

Filter `isoft_fmf_pre_attach_file( true|WP_Error $allowed, string $abs_path, array $context )`: return a `WP_Error` to refuse a file before it is stored. It runs on every way of adding or replacing file content: the upload form (on the PHP temp file, before it is copied into the public uploads directory), `isoft_fmf_attach_file()`, import from disk, the Broken Links reupload, and `isoft_fmf_accept_file_content()`. `$context` has `download_id`, `origin` (`upload`, `attach`, `import`, `replace`, `accept`), `original_name` and whatever the caller passed. A refusal without a status becomes HTTP 422. With no callback attached nothing changes.

## Heavy work: budgets and stops

Foundation's heavy tasks run within a time and memory budget and stop cleanly instead of letting PHP kill the request: the integrity check works in slices that continue in a cron run (`isoft_fmf_integrity_continue`), PDF thumbnails render in a one-off cron job (`isoft_fmf_pdf_thumbnail`) under Imagick resource limits, ZIP bundles have size caps, and the Broken Links search for a missing file gives up rather than hang the dialog.

Extensions can use the same tool for their own heavy work (feature `task_budget`):

```php
$budget = new ISOFT_FMF_Task_Budget( 'myext_import' ); // optional second argument: seconds
foreach ( $items as $item ) {
	process( $item );
	if ( $budget->exhausted() ) { // 'time' or 'memory' in $budget->reason()
		save_cursor( $item ); schedule_next_slice(); break;
	}
}
ISOFT_FMF_Task_Budget::guard( 'myext_render', fn() => render(), null ); // contains any Throwable and reports it
ISOFT_FMF_Task_Budget::report( 'myext_import', 'too_large', 'plain-text detail' );
```

The default budget is 20 seconds, never more than 60% of `max_execution_time` counted from the request start, and 80% of `memory_limit`. Filter `isoft_fmf_task_budget( $limits, $task )` (`seconds`, `memory_share`). Every stop fires `isoft_fmf_task_stopped( $task, $reason, $detail )`, is listed under Tools > Site Health > Info, and queues one admin notice per task and reason.

Limits for Foundation's own tasks: `isoft_fmf_pdf_thumbnail_limits` (`memory`, `map`, `disk`, `time`, `width`, `height`, `max_file_bytes`), `isoft_fmf_pdf_thumbnail_async` (false renders inside the upload request, for sites without WP-Cron), `isoft_fmf_bundle_limits` (`max_files`, default 100; `max_bytes`, default 512 MB; 0 means no limit) with `isoft_fmf_bundle_fits( $count, $bytes )`.

## Public styles and scripts

The public CSS and JS load in the page head when the page itself holds Foundation content: a shortcode or block in the post, a single download, or a download archive or category page. Content rendered from anywhere else (page builder templates, theme parts, popups, loop items) loads them when it renders, and WordPress prints them in the footer. To load them in the head on pages you know need them, return true from `isoft_fmf_needs_assets( $needs )`. To load them from your own code, call `ISOFT_FMF_Shortcodes::enqueue_public_assets()`; repeated calls are harmless.

## Storage that is a mount or a symlink

Foundation resolves every stored path with `realpath()` and refuses anything outside the resolved storage root, on a directory boundary (a sibling such as `isoft-fmf-files-backup` is outside).

- A drive **mounted at** the storage root, or at a category folder's path, is supported: the resolved path stays inside storage.
- A **symlink** that leads out of storage is not supported and will not serve. This is a deliberate security boundary; there is no setting to relax it.

## Storage guards

Foundation writes `.htaccess`, `web.config` and `index.php` into the storage root and keeps a small probe file there (`isoft-fmf-probe.txt`) for the Site Health reachability test. Extensions that walk storage (Sentinel's mirror watches) skip these, along with dot-files and `.bundle-cache/`. `isoft_fmf_blocked_extensions()` lists the file types that are refused everywhere.

## Compatibility promise

The functions, hooks and signatures on this page are public API. Additions are backwards compatible (new optional parameters, new keys in arrays). Removals and meaning changes are announced in the changelog one release ahead.
