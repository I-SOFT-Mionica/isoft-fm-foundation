=== I-Soft File Manager: Foundation ===
Contributors: chillic
Tags: downloads, file manager, document management, categories, download counter
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.2-dev
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Document and download manager with real on-disk folder organization, per-department access control, and multi-file downloads.

== Description ==

**I-Soft File Manager: Foundation** is a modular download manager built for modern WordPress.

Unlike standard media plugins that dump every upload into a single dated folder, Foundation is designed for municipalities, universities, libraries, and any team that needs to manage thousands of public documents, maintain a strict category tree, and give different departments their own secure upload spaces.

= What's new in 1.0.2 =

**Know when background work has stopped.** Site Health now warns when scheduled tasks of any plugin are running late, which happens on servers that cannot reach themselves, and explains in plain words what to ask your host for.

**A clear answer for editors.** An editor who opens a download outside their categories is now told at once that it is not their category, instead of finding out only when saving.

= What's new in 1.0.1 =

**Upload right after saving.** In the block editor, the Files box opens for uploads as soon as you save a download with a category. No more reloading the page first.

**Editors see what they may change.** On the categories screen, an editor limited to some categories now sees which ones are theirs, instead of being refused without a reason.

**Editors keep their categories.** Saving a user's profile no longer removes the categories that user is allowed to work in, and categories you tick on the profile are saved whichever button you press.

= Key features =

* **True folder organization.** Every category you create maps 1:1 to a real folder on disk under `wp-content/uploads/isoft-fmf-files/`. Rename a category and the folder renames itself; every file path in the database updates instantly.
* **Department-level access control.** Restrict editors to specific categories so HR uploads only land in the HR folder, IT uploads only in the IT folder, and so on. Restricted users cannot see drafts from other departments either.
* **External file sync and "From Folder" browser.** Because categories are real folders, drop files into them via SFTP, rclone, or any external sync tool. The From Folder browser detects untracked files instantly so you can link them to a download with one click.
* **One-click multi-file downloads.** Upload multiple files to a single entry via drag-and-drop. Visitors can grab individual files or everything at once as an automatically generated ZIP bundle.
* **Built-in analytics and audit log.** Statistics dashboard tracks per-file and aggregate counts, recalculates HOT badges nightly, and the optional audit log records timestamps, IP addresses, and user agents with configurable retention.
* **Secure download handler.** Files live behind an `.htaccess`-protected directory; every download routes through PHP with nonce verification, role checks, rate limiting, and hotlink protection. X-Sendfile and X-Accel-Redirect supported for high-traffic hosts.
* **Search in Cyrillic and Latin alike.** A visitor typing "resenje" finds "Решење" and "Rešenje", in titles, descriptions, file names, categories and tags, with the best matches first.
* **Cyrillic transliteration.** Uploaded filenames and category slugs are automatically transliterated from Serbian Cyrillic to Latin for safe disk storage; display titles keep their original characters.
* **Native builder support.** Gutenberg blocks ship out of the box. Eight shortcodes work in Elementor, WPBakery, Divi, Beaver Builder, and Bricks — see the [full shortcode reference](#shortcodes) below.
* **Themeable via CSS variables.** Recolor every card, badge, and icon from **Appearance → Customize → Additional CSS** without writing complex selectors — see [customizing appearance](#customizing-appearance) below.

= Architecture in one line =

The filesystem **is** the source of truth. Moving a download to a different category auto-moves its files on disk; deleting a category is blocked if any download still references it. This is what lets external automation tools sync files in and out without having to understand WordPress internals.

= Extensions (coming soon) =

* **I-Soft File Manager: Sentinel** — server-side automation. Monitors category folders for new files, creates draft download entries, and supports rclone mirroring, SFTP bulk upload, and scheduled folder scans.
* **I-Soft File Manager: Orbit** — Google Shared Drive sync. Departments drop files into shared folders; Orbit imports them as drafts for review.
* **I-Soft File Manager: Nomad** — one-shot importer from jDownloads. Rebuilds your categories, downloads, files, and counters in Foundation, preserving slug paths so existing URLs keep working.
* **I-Soft File Manager: Arbiter** — extended licensing and enforcement. Per-license acceptance gates (read-and-confirm checkbox, scroll-through, read timer), signed download receipts that bundle a verifiable rider PDF with the file, and custom rider templates with your institution's branding — logos, fonts, colors, per-department layouts.

== Installation ==

1. Upload the `isoft-fm-foundation` folder to `/wp-content/plugins/`, or install via **Plugins → Add New → Upload Plugin**.
2. Activate through the **Plugins** menu.
3. Visit **I-Soft File Manager: Foundation → Settings** to configure storage, access roles, PDF thumbnails, and log retention.
4. Create at least one **Download Category** — this is required before any file can be uploaded. Categories map directly to folder names under `wp-content/uploads/isoft-fmf-files/`.
5. To restrict an editor to specific folders, edit their user profile (**Users → Edit User**) and check the allowed categories under **I-Soft File Manager: Foundation — Allowed Categories**. Leave empty for no access. Administrators are always unrestricted.

= Server requirements =

* PHP 8.2 or higher
* WordPress 6.7 or higher
* MySQL 5.7+ or MariaDB 10.3+
* Apache with `mod_rewrite` + `mod_authz_core`, or Nginx
* Database user with `CREATE`, `ALTER`, `INDEX`, `REFERENCES`, and `DROP` on the WordPress database (needed once on activation to create the plugin's tables; common on locked-down shared hosts to be missing)
* Imagick PHP extension for PDF thumbnails

= Nginx, Caddy and other servers =

Downloads are stored in `wp-content/uploads/isoft-fmf-files/` and must only ever be served through the plugin, which checks who may download what. Apache, LiteSpeed and IIS keep that folder closed automatically. Nginx, Caddy and similar servers need one line in their configuration. **Tools > Site Health** checks this for you and shows the exact rule for your site when it is missing.

For nginx, inside the `server` block:

`location ^~ /wp-content/uploads/isoft-fmf-files/ { deny all; return 403; }`

For Caddy:

`@isoftfmf path /wp-content/uploads/isoft-fmf-files/*`
`respond @isoftfmf 403`

== Frequently Asked Questions ==

= Why not just use the default WordPress Media Library? =

The Media Library flattens everything into `wp-content/uploads/YYYY/MM/`, which breaks predictable automation and makes category-based permissions impossible. Foundation keeps files organized by category — which is what large organizations actually need when managing thousands of documents.

= How does the Category-as-Folder architecture work? =

Foundation stores files outside the Media Library in a predictable per-category folder tree (`wp-content/uploads/isoft-fmf-files/`). The filesystem is the source of truth. Moving a download to a different category auto-moves its files on disk. This lets external automation tools (Rclone, SFTP, scheduled scans) sync files in and out without having to understand WordPress internals.

= Can I assign a download to multiple categories? =

No — each download lives in exactly one category. Categories are physical folders on your server, and a file can only sit in one folder at a time (just like on your computer). If you need a document to appear under several groupings, use tags instead — those are intentionally many-to-many and don't affect storage.

= Can I migrate from jDownloads? =

Yes — but via a separate companion plugin, **I-Soft File Manager: Nomad** (coming soon). Foundation's data model is intentionally close to jDownloads to make a one-shot import practical; Nomad imports jDownloads' own backup export and rebuilds the category tree, downloads, files and counters in Foundation, keeping slug paths so existing URLs keep working.

= How do I restrict a user to only some categories? =

Open their user profile (**Users → Edit User**), scroll to **I-Soft File Manager: Foundation — Allowed Categories**, and check the boxes. Users inherit access to every descendant of a checked category. Administrators bypass all access checks.

= What happens to downloads if I delete a category? =

Nothing is lost: a category can only be deleted when it is empty. While it still has downloads, subcategories or any file in its folder (including files of downloads in the Trash and files copied there from outside WordPress), deleting is refused and the message tells you what is left. Move or delete those first. Once the category is empty, its folder is removed with it.

= I keep the download folder in sync with rclone or a similar tool. What should I know? =

Foundation works with the folder as it is on the server, so the direction of your sync matters.

* **The folder is filled from another place** (a shared drive or a cloud folder copied to the site): delete and rename files and categories at the source. A file deleted only on the site comes back with the next sync. Where the source should always win, a developer can switch off removing deleted files from the folder with the `isoft_fmf_delete_file_from_disk` filter.
* **The folder is backed up to another place:** a plain sync removes deleted files from the backup as well. To keep them for a while, sync with a dated backup folder, for example `rclone sync <storage> <remote>:files --backup-dir <remote>:deleted/2026-11-02`.
* A category cannot be deleted while a transfer into its folder is still running.

= What file types are allowed? =

Configured under **Settings → General → Allowed File Extensions**. The default list covers common document, archive, image, audio, and video formats. Executables (`.exe`, `.sh`, `.bat`) are not in the default list and should only be added if you know what you're doing.

= Does it support Cyrillic or other non-Latin filenames? =

Yes. Uploaded filenames and category slugs are automatically transliterated from Serbian Cyrillic to Latin for disk storage. Display titles keep the original characters. A setting under **Settings → General → Cyrillic Titles** can auto-fill download titles in Cyrillic from uploaded Latin filenames. Search finds downloads in either script, with or without diacritics.

= After updating, search finds only some downloads. Why? =

Search reads from an index that Foundation builds once after the update, a little at a time while you use the admin screens. Until it is complete, downloads not yet indexed are not found. You can see its progress, and finish it, under **Settings → Maintenance → Search Index**.

= Does it work with Full Site Editing (block) themes? =

Yes. On block themes a download's page uses Foundation's "Single Download" template, which you can edit in the Site Editor. On classic themes it uses your theme's own post layout, with the download card added to the content; a theme can provide its own layout at `isoft-fm-foundation/single-isoft_fmf_file.php`. With Elementor Pro you can design the download page as a single template.

= Does it work with Elementor, WPBakery, Divi, Beaver Builder, or Bricks? =

Yes. Foundation ships eight shortcodes that drop into every major builder's HTML or Shortcode widget. See the [full shortcode reference](#shortcodes) below for attributes; the [builder widget table](#shortcodes) at the end of that section shows which widget to paste into in each builder. Lists and buttons are styled and working anywhere the builder shows them: on the page itself, in saved templates and global widgets, in theme templates such as a header, footer or single-post template, in loop items and in popups. Native, point-and-click widgets for each builder are planned as separate companion plugins.

= The plugin installed but every upload fails with "Could not save file record." What's wrong? =

Your WordPress database user almost certainly lacks the `CREATE` privilege, so the plugin's tables never got created on activation. As of 0.10.19 every admin page shows the exact MySQL error plus a ready-to-paste `GRANT` statement to fix it; visit any plugin admin page to see the notice. On many cPanel hosts you'll need to also re-add the user to the database via cPanel after granting in SQL — the literal-vs-wildcard underscore escaping bites here.

== Shortcodes ==

Foundation ships eight shortcodes. Drop them in any classic-editor page, any Gutenberg "Shortcode" block, or any builder's HTML / Shortcode widget. Every `category` and `tag` attribute accepts either the term **slug** (preferred — stable across exports) or its numeric **term ID**. Slugs are visible on the Downloads → Categories screen and as the chip next to the category name on the download edit screen.

= [isoft_fmf_list] — filtered list of downloads =

Renders a grid, list, or table of downloads. Same renderer as the Download List block.

| Attribute | Default | What |
|---|---|---|
| `category` | empty | slug or term ID; empty = all categories |
| `include_subcategories` | `"1"` | also include downloads in descendant categories; `"0"` restricts to the exact category |
| `tag` | empty | slug or term ID |
| `limit` | per-page setting | how many to render |
| `orderby` | `"date"` | `date` / `title` / `download_count` / any WP_Query orderby |
| `order` | `"DESC"` | `ASC` / `DESC` |
| `layout` | display setting | `grid` / `list` / `table` |
| `show_search` | `"0"` | render a search box scoped to the same category |

Common recipes:

`[isoft_fmf_list category="resolutions"]`
`[isoft_fmf_list category="resolutions" layout="grid" limit="12"]`
`[isoft_fmf_list category="resolutions" orderby="download_count"]`
`[isoft_fmf_list category="resolutions" show_search="1"]`

= [isoft_fmf_download id="123"] — a single download card =

Renders one download's full card by post ID.

| Attribute | Default | What |
|---|---|---|
| `id` | required | the download post ID |
| `show_description` | `"1"` | include the description below the title |
| `show_files` | `"1"` | render the per-file list with download buttons |
| `style` | `"card"` | `card` / `compact` / `button-only` |

= [isoft_fmf_categories] — category grid =

Clickable cards leading to each category's archive page. Same renderer as the Category Grid block.

| Attribute | Default | What |
|---|---|---|
| `parent` | `0` | term ID of the parent category to show children of; `0` shows top-level |
| `columns` | `3` | grid columns |
| `show_count` | `"1"` | show the count of downloads per category |
| `show_description` | `"1"` | show the category description text |

= [isoft_fmf_search] — search box =

Renders a search form that filters Foundation downloads.

| Attribute | Default | What |
|---|---|---|
| `category` | empty | scope the search to a single category (slug or term ID) |
| `placeholder` | "Search downloads…" | the input placeholder text |

= [isoft_fmf_recent] — latest downloads =

Pre-set list, newest first.

| Attribute | Default | What |
|---|---|---|
| `limit` | `5` | how many to render |
| `days` | `0` | restrict to downloads posted in the last N days; `0` = no time limit |
| `category` | empty | scope to a single category |

= [isoft_fmf_popular] — most-downloaded =

Pre-set list, ordered by download count.

| Attribute | Default | What |
|---|---|---|
| `limit` | `5` | how many to render |
| `period` | `"all"` | `all` / `30d` / `7d` |
| `category` | empty | scope to a single category |

= [isoft_fmf_button file_id="42"] — a single download button =

Renders just a download button for one specific file (not the whole download post). Useful inline in body content.

| Attribute | Default | What |
|---|---|---|
| `file_id` | required | the file ID (visible in the per-file list on the download edit screen) |
| `text` | "Download" | button label |
| `class` | empty | extra CSS classes appended to the button |

= [isoft_fmf_count] — download counter =

Renders just a number — either a single file's count or a whole download post's total.

| Attribute | Default | What |
|---|---|---|
| `id` | `0` | download post ID (uses the post's aggregate counter) |
| `file_id` | `0` | specific file ID (uses that file's counter) |
| `format` | `"%s"` | sprintf format string for the number, e.g. `"%s downloads"` |

Exactly one of `id` or `file_id` should be set.

= Builder widget reference =

The shortcodes above drop into every major builder's HTML or Shortcode widget. Where to paste:

| Builder | Widget |
|---|---|
| Elementor | Widgets panel → **Shortcode** |
| WPBakery | Add element → **Text Block** (source view) or **Raw HTML** |
| Divi | Module → **Code** |
| Beaver Builder | Basic Modules → **HTML** |
| Bricks | Basic Elements → **Shortcode** |

Native, point-and-click widgets for each builder (with full attribute panels instead of writing shortcode strings) are planned as separate companion plugins.

== Customizing appearance ==

I-Soft File Manager: Foundation exposes its styling via CSS custom properties on `:root` so you can recolor cards from **Appearance → Customize → Additional CSS** without writing any selectors.

Example — recolor the PDF icon to match your theme blue and soften card borders:

`:root {
    --isoft-fmf-icon-pdf-bg: #1a73e8;
    --isoft-fmf-card-border: #ddd;
}`

= Available CSS variables =

* `--isoft-fmf-card-bg` — Card background
* `--isoft-fmf-card-border` — Card and grid borders
* `--isoft-fmf-row-border` — Per-file row separator
* `--isoft-fmf-title-band-bg` — Grid-mode title band background
* `--isoft-fmf-meta-color` — Date / size / count text
* `--isoft-fmf-empty-color` — "No files available" text
* `--isoft-fmf-badge-hot-bg` — HOT badge background
* `--isoft-fmf-badge-hot-color` — HOT badge text
* `--isoft-fmf-icon-color` — File-type icon/badge text
* `--isoft-fmf-icon-pdf-bg` — PDF file color
* `--isoft-fmf-icon-doc-bg` — DOC / DOCX color
* `--isoft-fmf-icon-xls-bg` — XLS / XLSX color
* `--isoft-fmf-icon-ppt-bg` — PPT / PPTX color
* `--isoft-fmf-icon-zip-bg` — Archive (ZIP / RAR / 7Z) color
* `--isoft-fmf-icon-img-bg` — Image color
* `--isoft-fmf-icon-vid-bg` — Video color
* `--isoft-fmf-icon-aud-bg` — Audio color
* `--isoft-fmf-icon-file-bg` — Generic / unknown file color

= Targeting individual classes =

For deeper changes (layout, spacing, typography), all public classes use the `.isoft-fmf-` prefix with BEM naming. Key entry points:

* `.isoft-fmf-download-card` — Outer wrapper around one download
* `.isoft-fmf-download-card__title` — Multi-file card heading
* `.isoft-fmf-file-item` — Per-file row
* `.isoft-fmf-file-item__icon` — Large file-type tile (list mode only)
* `.isoft-fmf-file-item__title` — File or download title link
* `.isoft-fmf-file-item__meta` — Date / size / count meta block
* `.isoft-fmf-file-item__action` — Action column (button or status label)
* `.isoft-fmf-download-btn` — The action button (intentionally not theme-locked via CSS variables; targets WP `wp-element-button` so theme styling stays in control)
* `.isoft-fmf-meta--type` — Inline file-type badge (grid mode only)
* `.isoft-fmf-badge--hot` — HOT marker
* `.isoft-fmf-grid` — Grid wrapper (use `.isoft-fmf-grid--cols-3` etc. for per-column-count overrides)
* `.isoft-fmf-list-wrap` — List wrapper
* `.isoft-fmf-category-grid` — Category grid wrapper

== Source code ==

Full source — including the un-minified React/JSX for the three Gutenberg blocks — is hosted publicly at:

https://github.com/I-SOFT-Mionica/isoft-fm-foundation

The compiled block bundles shipped under `blocks/build/` are produced from `blocks/<block-name>/{index,edit}.js` via `@wordpress/scripts` (webpack). To rebuild from a clean checkout:

`npm install
npm run build`

The build script reads `webpack.config.js`, compiles each block's `index.js` entry, and writes `blocks/build/<block-name>.js` plus an `<block-name>.asset.php` dependency manifest. Running `npm run start` instead watches the sources and rebuilds on save during development.

== Screenshots ==

1. Download edit screen with drag-and-drop upload, per-file progress, and the From Folder browser.
2. Download list block in grid mode — portrait tiles with file-type badges.
3. Per-user category ACL tree on the profile screen.
4. Statistics dashboard with HOT downloads and per-file counts.
5. Download handler settings — security, logging, and serve method.

== Changelog ==

= 1.0.2 =

* **New:** Site Health warns when scheduled tasks are overdue and says how to fix it.
* **Fixed:** an editor limited to some categories could open a download outside them and was refused only on saving; the edit screen now says at once that it is not their category.

= 1.0.1 =

* **Fixed:** saving a user's profile with "Update User" removed the categories that user is allowed to work in. Their categories now stay, and categories ticked on the profile are saved by either button.
* **Fixed:** in the block editor, uploads to a new download opened only after reloading the page; they now open as soon as the download is saved with a category.
* **Fixed:** an editor limited to some categories got no explanation on the categories screen; it now names their categories.
* **Fixed:** add-on details were missing on list entries of downloads without files.
* **For developers:** a function for importers to correct the date a file was added, the date its download card shows; see the developer documentation.

= 1.0.0 =

* **Added:** search finds downloads in Cyrillic and Latin alike, with or without diacritics, in titles, descriptions, file names, categories and tags, best matches first. Progress and a rebuild button under Settings → Maintenance.
* **Added:** the download log shows a permanent number for each entry and can be searched by it; the date column sorts both ways.
* **Changed:** the search box of a download list filters that list itself, and search results have pages.
* **Fixed:** on classic themes with block-template support (for example Hello Elementor), a download's page showed without the site's header, menu and footer.
* **Fixed:** a download without files showed no title in lists and search results.
* **For developers:** a search function and public search route, and hooks for add-ons; see the developer documentation.

= 0.20.3 =

* **Fixed:** download buttons, compact embeds and table lists did not count downloads of files that link to another website.
* **Fixed:** after agreeing to a licence, a link to another website opened in the same tab even when set to open in a new one.

= 0.20.2 =

* **Changed:** the minimum PHP version is now 8.2 (was 8.4).

= 0.20.1 =

* **Fixed:** downloads in a subcategory of a restricted category now follow that restriction; existing downloads are updated once after the update.
* **Fixed:** with "External links only", shortcodes and the ZIP link no longer offer the local backup copy, and a download button is not shown for a download that is not published.
* **Fixed:** the statistics chart and the logging notice were wrong on first load until Refresh.
* **Fixed:** Broken Links recovery could pick an identical file belonging to another download, and searched the ZIP cache.
* **Fixed:** links without a query string encoded non-Latin names twice.
* **Fixed:** exporting the download log now follows the same limits as viewing it: only the categories a user may see, and no IP addresses or browsers unless detailed logging is on.

= 0.20.0 =

* **Added:** replace a stored file with a new version in place, keeping its link, count and history; the download is marked as updated.
* **Added:** an optional "Updated" mark on downloads whose file was replaced in the last days you choose (Settings > Display).
* **Added:** download links without a query string, off by default (Settings > Advanced).
* **Added:** the download log in WordPress's personal data export and erasure.
* **Added:** functions for moving a library between sites with its dates, details, log and statistics.
* **Fixed:** a cached "Download all" ZIP kept old file names after a rename, and a replacement that kept the old file date went unnoticed.
* **Fixed:** renaming a category now tells static builds and caches that its downloads' files moved.
* **Fixed:** replacing a missing file from Broken Links no longer removes the old file before the new one is in place.
* **Fixed:** the icon, order, access role and license chosen when adding a new category were not saved (setting them afterwards on the Edit screen worked).
* **Fixed:** a new download now follows its category's license, the same way it follows its access role. Existing downloads keep the license they have.
* **Fixed:** the file check could reconnect a missing file to an identical copy that belongs to another download.
* **Fixed:** saving a category now notifies caches and static builds once instead of several times.

= 0.19.5 =

* **Fixed:** the Parent list on the category screens offered editors limited to some categories every category, not just their own.
* **Fixed:** cloud-stored files are counted by what is sent, so an unusual range request can no longer download one uncounted; a range past the end gets the standard "range not satisfiable" answer.

= 0.19.4 =

* **Changed:** editors limited to some categories can only edit, delete, create and move categories within their own.
* **Changed:** only users allowed to post unfiltered HTML can set a shortcode as a category icon.
* **Fixed:** agreement text lost its formatting in download tables and compact embeds.
* **Fixed:** single-download embeds, buttons and the Download Button block showed downloads from categories awaiting approval.
* **Fixed:** a name clash while moving a download with several files could leave its files split between two folders.
* **Improved:** with detailed logging off, editors do not see IP addresses recorded earlier.

= 0.19.3 =

* **Changed:** the download log is for administrators only unless "Editors can view the download log" is on; editors then see their own categories.
* **Fixed:** editors limited to some categories could file downloads elsewhere from the block editor.
* **Fixed:** category pickers in the block editor listed subcategories away from their parents; they are now searchable and in tree order, and the Download Button block offers every category, not only the first 100.
* **Fixed:** downloads in a category awaiting approval were listed and downloadable on the site.
* **Fixed:** agreement pop-ups in download lists, address changes in Settings, nginx serving of files in subfolders, admin links on subfolder installs, the hourly download limit, and spreadsheet-safe log exports.
* **Improved:** a clear notice instead of a crash on servers with PHP older than 8.4.

= 0.19.2 =

* **Fixed:** the Downloads list can be filtered by category, file format and kind.
* **Fixed:** sorting by the Downloads column, and the category shown twice in the list.
* **Fixed:** a clear message when adding a link fails because the site could not be reached.
* Tested up to WordPress 7.2.

= 0.19.1 =

* **Fixed:** the "Manage files" button did nothing when the panel below the block editor was collapsed.
* **Fixed:** clicking "Add Link" twice could add the same link twice.

= 0.19.0 =

* **Improved:** leftover code from the pre-0.12 admin screens and old upgrade steps removed; activation and updates do less work.
* **Fixed:** adding or editing a license with an empty slug caused an error.
* **Fixed:** the Licenses screen showed every license as the default, and saving an edit made it the default.
* **Improved:** a download's own page shows the license inherited from its category.
* **Fixed:** adding an external link in the Files box reloaded the editor.
* **Fixed:** the Tools screens logged a PHP deprecation notice on each visit.
* **Fixed:** uninstalling with "Delete all plugin data" left categories, tags and a few settings behind, or stopped halfway when run from WP-CLI.

= 0.18.0 =

* **New:** importers can set a download's license, or have it follow its category.
* **New:** headless sites can deliver cloud-stored files under the same rules as the site's own download links.
* **Fixed:** the download settings in the editor's sidebar (license, access, version, featured and the rest) were not shown or saved.
* **Fixed:** a download created by an importer to follow its category's license got the wrong license.

= 0.17.1 =

* **Fixed:** Tools > Statistics showed numbers up to five minutes old, even after Refresh.
* **Fixed:** Statistics counted files left behind by downloads that no longer exist.
* **Fixed:** a file on hold showed a short "forbidden" message. It now shows the "temporarily unavailable" page.
* **Fixed:** link checkers and link previews were counted as downloads.

= 0.17.0 =

* **New:** interrupted downloads resume from where they stopped, when files are served by PHP (the default).
* **New:** importers can find or create licences and add external links.
* **Changed:** a resumed download, or one fetched over several connections, is counted once.
* **Fixed:** a category name over 200 characters failed with a database error. It now says the limit.

= 0.16.0 =

* **New:** the Needs attention screen under Downloads lists everything waiting on you in one place: missing files, categories waiting for approval, tasks that stopped early and unavailable files. Stopped tasks can be dismissed there.
* **New:** files can be stored in the cloud and delivered through a plugin, with every access check, password and counter in place. Nothing changes until a plugin uses this.
* **New:** importers can create categories, keep a download's old web address and set download counts.
* **Changed:** for administrators, the waiting-items number moves from Tools to Needs attention.
* **Changed:** Tools > Statistics total size counts only files stored on your server.
* **Fixed:** the missing-file number stayed for a few minutes after the file was removed or fixed.

= 0.15.1 =

* **Fixed:** the proxy reminder stayed on screen after you had filled in Settings, until you dismissed it. It now ends once a visitor address source is chosen.
* **Changed:** Settings shows "Not chosen yet" when no visitor address source has been picked, and listing your proxy addresses selects "Other reverse proxy".

= 0.15.0 =

* **New:** heavy tasks work within time and memory limits and stop cleanly; anything that stops is shown in a notice and under Tools > Site Health > Info.
* **Changed:** PDF thumbnails are made in the background after the upload, with limits on memory, disk and time. PDFs over 200 MB get no thumbnail. Uploads through the block editor now get thumbnails too.
* **Changed:** the integrity check works in steps and continues in the background on large libraries.
* **Changed:** "Download all" ZIPs are limited to 100 files and 512 MB by default, and are built faster. Over the limit, the download's edit screen shows a note.
* **Changed:** the Broken Links search for a moved file stops after a short time on very large storage instead of hanging.
* **Fixed:** download lists, buttons and the licence agreement dialog shown through page builder templates, theme templates, loop items or popups were unstyled, and the agreement dialog did not open. They now load their styles and scripts wherever they appear.
* **Fixed:** the notice about a file missing from disk showed its link as code. It is now a link to the Broken Links screen.
* **Fixed:** the nightly file check stayed scheduled after the plugin was deactivated or removed. Now nothing is left behind.
* **Fixed:** PDF thumbnails of ordinary white pages, such as Word or browser exports, came out black. They are now white.
* **Fixed:** when a PDF was too heavy for the server to draw, its thumbnail silently never appeared. You now get a notice naming the file.
* **Fixed:** deleting a download permanently left its files on the server. They are now deleted with it; the Trash still keeps them.
* **Fixed:** a file left behind that way could not be removed from the admin. It can now be linked to a download and removed.
* **Fixed:** deleting a category from the list did nothing when it was not empty. It now says why.

= 0.14.3 =

* **Fixed:** after agreeing to a licence, clicking Download did nothing. It now starts the download.
* **Fixed:** the nightly file check no longer leaves a "0 healed, 0 relinked, 0 still missing" notice when it found nothing, and the results of nights you missed are combined into one notice, so rarely visited sites are not greeted by a pile of them.
* **Fixed:** inside a page builder popup, the licence agreement dialog opened behind the popup, and using it closed the popup. It now opens on top and leaves the popup open.
* **Changed:** deleting a file also removes it from the download folder, unless another entry still uses the same file. Broken Links "Detach" still removes only the entry.
* **Changed:** a category can be deleted only when it has no downloads, no subcategories and nothing in its folder; its folder is then removed with it.
* **Fixed:** the public data API no longer shows the address of an external link that is marked unavailable.

= 0.14.0 =

**Security update, plus pending categories and file holds.**

* **Security:** editors limited to certain categories can only edit, delete, reorder or import files within the downloads and category folders they may work in. Import from disk only accepts untracked files from the download's own folder.
* **Security:** script and server-configuration file types (PHP and its variants, .htaccess, .user.ini and similar) are refused on every upload, import and attach, even if the allowed-file-types setting is empty or lists them.
* **Security:** the download storage folder now also carries IIS and directory-listing guards, and a new **Site Health** test checks that it cannot be opened by URL, with the rule to add for nginx and Caddy when it can.
* **Pending categories:** hold a category back from the public until it is approved, with an Approve action in the category list.
* **Unavailable files:** keep a file listed with a passive message instead of a download button; the wording is set under **Settings > Display**.
* **For add-ons and headless sites:** one public-visibility rule, a single change signal for caches and static builds, feature detection, image sizes and category paths in the public data API, and a documented public API.

= 0.13.0 =

**Works behind static sites, CDNs and page caches.**

* **Optional cache-friendly download links.** Turn on **Settings > Security > Cache-friendly download links** and links to public downloads stop expiring, so pages kept by a caching plugin, a CDN or a static site keep working. Restricted and password-protected downloads are never affected. Off by default, so nothing changes until you choose it; a download limit per visitor (120 an hour, adjustable under Settings > Security) applies automatically while it is on.
* **Optional public read-only REST API** for headless sites and apps. Turn it on under **Settings > Advanced**, where you can also set how long its answers may be cached. Visitors only see what they could already see on your site, server file paths are never exposed, and downloads that ask visitors to accept terms tell the app to do the same.
* **Count downloads served elsewhere.** An edge server or CDN can report downloads afterwards, so download counts, HOT badges and the license-at-download record stay accurate, even when a report is retried.
* **Better refresh signals.** Static sites and caches are told when files or licenses change, including after a broken-link repair, and bulk imports can announce themselves once instead of once per file.
* **Visitor addresses can no longer be faked.** A new **Client IP source** setting (Settings > Security) makes the download limit and log believe forwarding headers only from Cloudflare or a proxy you list, so visitors behind Cloudflare are counted by their real address. Existing sites are asked once to choose; nothing changes until they do.
* **Non-Latin file names** (e.g. Cyrillic) now arrive intact when downloaded.
* **Fixed** list and grid blocks picking up the category icon styling.
* **External-link downloads are now counted** like any other download.
* Tested up to WordPress 7.1.

= 0.12.0 =

**The React admin rewrite.**

* **Rebuilt admin.** Every I-Soft File Manager: Foundation admin screen — Statistics, Download Log, Broken Links, Licenses, Settings — now runs as a Gutenberg-native React app on a shared REST API. Navigation between them is instant after the first page load.
* **Reorganised Downloads menu.** The sidebar collapses to All Downloads, Add New, Categories, Tags, Licenses, **Tools**, Settings. Statistics, Download Log, and Broken Links move under one **Tools** page with horizontal sub-tabs. Old direct URLs still resolve so bookmarks keep working.
* **Editor sidebar for downloads.** The download post-edit screen runs on the block editor. Version, license, changelog, author, agreement gate, and access role live in a right-hand sidebar. The classic multi-category checkbox picker is replaced by a single-select dropdown that matches the one-folder-per-download filesystem model.
* **DataViews-powered Download Log and Broken Links.** Server-side pagination, per-download filter, live search, sortable columns, and debounced typing so the table stays responsive under load.
* **Rebuilt Broken Links recovery.** Per-row Recover action opens a modal that shows where the file was found vs. where it was expected, with the same seven recovery paths (relink, move back, reassign, split, reupload, detach) but a clearer flow.
* **Statistics dashboard rewrite.** Same KPI cards, 30-day bar chart, and Top-N tables — now with a Refresh button and a five-minute cached backend.
* **Schema-driven Settings.** Six sub-tabs (General, Display, Security, Advanced, Maintenance, Extensions) on a horizontal tab strip, with per-tab Save Changes and only-changed-fields writes.
* **Category icons.** Category admin gets a small icon picker (dashicon, image URL, or shortcode).
* **Public REST API.** Every admin surface reads and writes through `/isoft-fm-foundation/v1/*`.
* **Faster page loads.** Single admin JavaScript bundle instead of five, initial data ships inline (no extra REST fetch on page render), lazy per-section hydration, batched log-retention purge, and lighter frontend load (REST controllers, admin classes, and legacy handlers only load when needed).
* **Category assignment is single-select.** The 0.11.0 known issue where the checkbox UI let admins pick multiple categories but the filesystem only honoured the first is resolved. Existing multi-category downloads are migrated to their oldest assignment on upgrade (idempotent, logged, visible on the Maintenance tab).
* **Removed:** legacy admin AJAX handlers, the classic-editor TinyMCE shortcode inserter, two `WP_List_Table` subclasses, and the pre-React PHP fallback forms. Everything flows through REST now.

Existing data (downloads, categories, files, licenses, logs, per-user category permissions) is preserved. Please back up before upgrading and test on staging when possible — this is a large rework of the admin layer.

= 0.11.0 =
* **New: category-level default license with file inheritance.** Each category now has a "Default License" dropdown on its Add/Edit screen. Downloads in a category that have their License field set to "— Inherit from category —" pick up the category's default automatically. Per-file overrides still win. Set Public Domain on your "Budget" and "Assembly decisions" categories, set CC BY-SA 4.0 on your "PR archive" — every file in each category inherits the right license without per-file fiddling.
* **New: two more seeded licenses out of the box.** Public Domain — Serbian Law (Art. 6 ЗАСП) for official municipal acts that are public domain by operation of law (different mechanism than CC0's author-release PD). Creative Commons BY-SA 4.0 with the standard summary and URL. Both ship alongside the existing four defaults.
* **New: "Restore seeded licenses" button** on Downloads → Licenses. Adds any default licenses missing from your install. Add-only — existing licenses with the same slug are never overwritten. Use this after a plugin update that ships new default licenses to pull them in with one click.
* **New: download log now records which license governed each download.** A new column on the download log preserves the legal trail. Even if you change a file's license later, you can still answer "what license was on this file when User X downloaded it on date Y?" — important for Creative Commons compliance (CC licenses are irrevocable for already-distributed copies).
* **New: license chip on download cards.** When a download has a license set (or inherits one from its category), the title now appears as a chip in the meta row. If the license has a URL, the chip links out to the canonical source (creativecommons.org, etc.).
* **Improved: lock icon on download cards now shows the required role** ("Subscriber+", "Editor+", etc.) next to the icon, so visitors know what login level they'd need.
* **Improved: license change warning.** When you change a file's license in the editor, a warning appears if anyone has already downloaded that file. Reminds you that Creative Commons and most permissive licenses are irrevocable for already-distributed copies — the change only affects new downloads.
* **Heads up — known issue with a quick fix on the way.** WordPress's standard category picker on the post edit screen still lets you check multiple categories, but Foundation stores every file in exactly one folder on disk (categories are physical folders, not labels) — only the first checked category actually drives where the file lives. For now, please assign each download to a single category. The next patch swaps the picker for a proper single-select dropdown so this can't happen by accident.

= 0.10.21 =
* **Fixed: download cards no longer show a lock icon on publicly accessible files.** Files set to "Inherit from category" whose categories had no access role configured were cascading correctly to the site-wide default (Public) — but the card was reading the literal "inherit" value when deciding whether to show the lock, so visitors saw a lock chip on files they could actually download without logging in. The card now reads the cascade-resolved role and only shows the lock when the visitor really does need to authenticate.

= 0.10.20 =
* **HOT badge and Top Downloads panel now work on new and quiet sites.** The HOT recalculation was looking at the last 7 days only — fine for busy sites but it left brand-new installs and low-traffic sites with an empty Top Downloads panel forever, because there simply wasn't enough recent data. The cron now tries 7 days first, widens to 30 if that's empty, and last-resort falls back to all-time download counts. The Top Downloads dashboard panel labels itself honestly so you can see when it's showing all-time vs recent data.
* **Fixed: the Top Downloads (Last 30 Days) panel was silently showing 8 days at most**, because the daily aggregate table was being purged too aggressively. The retention is now 32 days, so the panel and the 30-day chart actually show 30 days of data.

= 0.10.19 =
* **Database setup failures are now visible.** When the plugin can't create its required tables (usually because the WordPress database user lacks `CREATE` privilege — common on locked-down shared hosts), every admin page now shows a clear warning with the exact MySQL error and a ready-to-paste `GRANT` statement to fix it. Previously the install appeared to succeed but every upload silently failed with "Could not save file record" and the admin had no clue why.
* **More helpful upload and save errors.** Failed file uploads now report the specific reason (file too large, server out of temp space, security plugin blocked it, etc.) instead of a generic "upload error." Failed database saves include the underlying MySQL error so you can see whether a column is missing, the disk is full, or something else.

= 0.10.18 =
* **New: External Link Target setting** under Settings → Display. Choose whether external-URL download buttons (Google Drive, Dropbox, etc.) open in a new tab or the same window. Defaults to new tab — the modern web convention and what visitors usually expect for off-site links. Local-file downloads are unaffected.
* **Fixed: downloads failed to start on Nginx and similar hosts** where auto-mode picked a serve method the server couldn't actually fulfill. Auto-mode now safely streams via PHP; admins who have X-Sendfile or X-Accel-Redirect properly configured can opt in via Settings → Security → File Serving Method.
* **Fixed: PHP-streamed downloads hung** on hosts with output gzip, nested output buffers, or aggressive FastCGI buffering. The stream now drains every level of output buffering, disables on-the-fly compression, and pushes data in 8 KB chunks so the file starts arriving immediately instead of waiting for the whole response to assemble.
* **Fixed: Cyrillic-titled downloads kept the locale's auto-draft slug** (for example `automatski-nacrt` under Serbian Latin, `auto-draft` under English) instead of transliterating the title. User-customized slugs are still preserved as before.
* **Fixed: download links silently failed on themes using AJAX page navigation** (djax, pjax, swup, hotwire-turbo, instantclick). Those libraries intercept every link click and try to swap the response into the page as HTML — which explodes when the response is a binary file. Download buttons now ship with the HTML5 `download` attribute and the plugin's own click handler runs first so the theme can't hijack the request.

= 0.10.17 =
* **Smart ZIP bundle cache expiry.** Bundle cache now expires on *idle time* (last access), not build age — so a bundle being downloaded daily no longer gets rebuilt on a schedule. A hard ceiling at 3× the configured duration guarantees an eventual refresh regardless.

= 0.10.13 — 0.10.16 =
* **Faster statistics dashboard.** Now reads from a daily aggregate table instead of scanning the full per-event log; refreshes immediately on every download instead of after a 5-minute cache.
* **ZIP bundle self-cleanup.** A daily sweep removes stale or orphaned bundles from disk; deleting a download immediately clears its cache. A "Clear bundle cache now" button covers manual cleanup.
* **Broken-link recovery on Windows hosts.** Renamed or moved files are now relinked via SHA-256 content matching, not just POSIX inode (Linux/POSIX still uses the faster inode path).
* **Manual "Run integrity check now" button** on the Broken Links screen, with overlap protection and auto-recovery if the scan crashes mid-flight.
* **Realistic demo content** that models a real document lifecycle (release-day spike, decay, weekend dampening) so first-impression screenshots look like a live site.

= 0.10.0 — 0.10.12 =
* **Category-level access roles.** Categories can declare their own minimum role (Public, Subscriber+, Editor+, etc.). Downloads can be set to inherit the strictest permission across their assigned categories.
* **One-click ZIP bundles** for multi-file downloads. Visitors can grab everything as a single archive; optional on-disk cache via Settings → Display.
* **Multi-file summary tiles.** In listings, multi-file downloads now render as a single summary card (file count, distinct types, total size, single "Download all" button) instead of one row per file.
* **User-agent blocklist** under Settings → Security for blocking specific scrapers or bots.
* **Featured-first listings.** Downloads marked Featured pin to the top of any list regardless of sort order.
* **External-only flag** for downloads where the external URL is canonical and the local file is just a backup.
* Plus a bundle of fixes for the Category Grid block and a settings-tab regression where saving one tab wiped checkboxes on the others.

= 0.8.0 — 0.9.1 =
* **WordPress.org review preparation.** Full Coding Standards compliance pass, escape and nonce audits, REST capability hardening, and the official rename to **I-Soft File Manager: Foundation** (slug `isoft-fm-foundation`).

= 0.7.0 — 0.7.2 =
* **Themeable via CSS custom properties.** Every color in the public stylesheet is exposed as a `--isoft-fmf-*` variable on `:root` — recolor anything by overriding a single variable in Customizer → Additional CSS.
* **Demo content creates a showcase page** automatically so new users can see all three embed patterns side-by-side.

= 0.5.0 — 0.6.1 =
* **Rate limiting and hotlink protection** fully enforced (configurable per IP/hour, configurable referer check).
* **Lighter PDF thumbnail backend** — Imagick-only; removed every `exec()` call from the codebase.

= 0.4.0 — 0.4.9 =
* **Broken-link recovery.** Daily scheduled scan detects missing files. Visitors hitting a missing file see a friendly "temporarily unavailable" page instead of an error.
* **Object cache layer** for hot-path reads, and the **Broken Links admin screen** with per-row recovery options (Move back, Reassign, Split, Reupload, Detach).
* **Container-query grid** that adapts to any sidebar or column width.

= 0.3.0 — 0.3.9 =
* **Per-user category access control** with subtree inheritance.
* **Grid view redesign** with colored file-type badges and clean layout bands.

= 0.2.1 — 0.2.9 =
* **Category-as-folder architecture introduced.** Creating a category creates a real physical folder on the server.
* **From Folder browser** for files dropped in via external tools.
* **Cyrillic-to-Latin transliteration** for safe filesystem storage.
* **Inline metadata editing** directly from the file list.

== Upgrade Notice ==

= 1.0.2 =
A Site Health warning when scheduled tasks stop running, and a clear message for editors who open a download outside their categories. No database changes.

= 1.0.1 =
Important for sites with editors limited to some categories: saving a user's profile no longer removes their categories. Also: uploads open right after saving in the block editor, a clearer categories screen for limited editors, and file dates importers can correct. No database changes.

= 1.0.0 =
Search in Cyrillic and Latin alike, numbered log entries, and download pages that keep a classic theme's header and footer. Adds one database table (the search index), filled in the background after the update.

= 0.20.3 =
Downloads of files on other websites are now counted from buttons and table lists too. No database changes.

= 0.20.2 =
Now runs on PHP 8.2 and newer (was 8.4). No other changes, no database changes.

= 0.20.1 =
Downloads in a subcategory of a restricted category now follow that restriction (updated once after the update). "External links only" is enforced everywhere. Recommended.

= 0.20.0 =
Release candidate for 1.0. New: replace a file in place, an optional "Updated" mark, links without a query string, the log in the personal data tools. Nothing changes for visitors until you turn it on. No database changes.

= 0.19.5 =
Editors limited to some categories see only their own categories in the Parent list. No database changes.

= 0.19.4 =
Editors limited to some categories can now only manage categories within their own. No database changes.

= 0.19.3 =
Privacy and access fixes. The download log becomes administrators-only: if your editors use it, turn on "Editors can view the download log" in Settings after updating. No database changes.

= 0.19.2 =
Filters for the Downloads list, sorting by downloads, and tested with WordPress 7.2. No database changes.

= 0.19.1 =
Fixes the "Manage files" button in the block editor and stops links being added twice. No database changes.

= 0.19.0 =
Cleanup and fixes: leftover code removed, adding a license with a blank slug works again, and uninstalling removes everything. No database changes.

= 0.18.0 =
The download settings in the editor's sidebar are shown and saved again; please re-check any you changed there since 0.12. Also new functions for importers and headless sites. No database changes.

= 0.17.1 =
Statistics stay current, files on hold get a friendly page, and link checks are no longer counted as downloads. No database changes.

= 0.17.0 =
Interrupted downloads of large files now resume instead of starting again, and are counted once. No database changes.

= 0.16.0 =
A new Needs attention screen gathers everything waiting on you, and Foundation is ready for cloud-stored files and importers. Updates one column of the files table; no data is changed.

= 0.15.1 =
The proxy reminder now goes away by itself once you choose where visitor addresses come from in Settings.

= 0.15.0 =
Background PDF thumbnails, safe limits for heavy tasks, download lists that work in page builder templates and popups, and deleting a download now deletes its files from the server.

= 0.14.3 =
Fixes downloads that ask visitors to agree to a licence: Download now works after agreeing. Also, deleting a file now removes it from the download folder; if your folder is filled by a sync from elsewhere, read the FAQ on sync tools first.

= 0.14.0 =
Security update, recommended for all sites: tighter file permission checks for category-restricted editors, executable file types always refused, and a Site Health check that download storage is closed on every web server. Adds a column and an index on update; no data is changed.

= 0.13.0 =
New optional cache-friendly download links and public REST API (both off until you enable them), and a Client IP source setting you will be asked to review. Adds one column to the download log on update; no data is changed.

= 0.11.0 =
License inheritance from categories. Two new seeded licenses (Serbian PD, CC BY-SA 4.0). License chip on cards. Download log records its license. Click Restore seeded licenses on Downloads → Licenses. Known: assign one category per download — picker fix in next patch.

= 0.10.21 =
Fix for a misleading lock icon shown on publicly accessible files that inherited their access role from a category with no default set. Otherwise routine.

= 0.10.20 =
HOT downloads and the Top Downloads dashboard panel now work on new and low-traffic sites (silent fallback to all-time when there's no recent data). The 30-day chart and panel now actually cover 30 days of data instead of 8.

= 0.10.19 =
If the plugin appeared to install but your uploads kept failing with "Could not save file record," this release surfaces the underlying cause (usually a missing database privilege) and gives you the SQL to fix it. Otherwise routine.
