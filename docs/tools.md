# Built-in tools

[← Back to README](../README.md)

### Built-In Tools (32 Tools Across 8 Sections)

#### Info
- `ping` *(read)* — Tests connectivity and returns Brownie version, site info, active user/roles, pause state, detected SEO plugin, and available tools.
- `site-profile` *(read)* — Reports WordPress/PHP versions, active theme, Elementor / Atomic v4 status, SEO plugin, cache plugin, WooCommerce status, and published content counts.
- `list-pages` *(read)* — Paginated list of pages, posts, or products with IDs, titles, URLs, statuses, and modified timestamps.
- `page-text` *(read)* — Renders a page (including Elementor frontend output) and extracts headings and plain text so an AI can read actual page content before editing SEO metadata.
- `health-report` *(read)* — Summarizes core/theme/plugin versions, pending updates, overdue WP-Cron jobs, and WordPress Site Health direct test issues.
- `sitemap-robots-check` *(read)* — Fetches `robots.txt` and the active XML sitemap (Rank Math, Yoast, or WordPress core) to detect `Disallow: /`, `blog_public = 0`, and URL counts.
- `security-check` *(read, `manage_options`)* — Audits admin account count, `admin` username presence, `WP_DEBUG` / `WP_DEBUG_DISPLAY`, `DISALLOW_FILE_EDIT`, HTTPS, open registration roles, XML-RPC, default `wp_` prefix, pending updates, and inactive plugins.
- `php-errors` *(read, `manage_options` or Editors if enabled)* — Reads the tail (256 KB) of the PHP error log, groups identical errors with counts, and redacts server paths, email addresses, and IP addresses.

#### SEO
- `seo-get` *(read)* — Reads SEO title, meta description, focus keyword, canonical URL, robots directive, and social image (Rank Math, Yoast SEO, or core fallback) along with character lengths.
- `seo-list` *(read)* — Paginated SEO audit table across posts/pages/products with issue flags (`missing_title`, `title_too_long`, `missing_description`, `description_too_long`, `missing_keyword`, `noindex`) and an `only_issues` filter.
- `heading-check` *(read)* — Checks live rendered HTML and post content for H1 counts and flags missing or multiple H1 headings (up to 20 pages per call).
- `images-list` *(read, `upload_files`)* — Lists image attachments with file names, titles, alt text, captions, and parent posts; filters by `missing_alt`, search text, or IDs.
- `broken-links` *(read)* — Scans rendered page HTML for internal (and optionally up to 30 external) links returning HTTP 400+ errors, with 1-hour transient caching.
- `orphan-pages` *(read)* — Builds an internal link graph across published content and navigation menus (cached 1 hour, 40-second time budget) to find pages with zero incoming links.
- `oversized-images` *(read, `upload_files`)* — Finds image attachments exceeding file size (`min_kb`, default 300 KB) or pixel dimensions (`max_px`, default 2560 px), sorted largest first.
- `seo-update` *(write)* — Updates SEO title, description, focus keyword, canonical URL, robots directive (`default`, `index`, `noindex`), and social image (attachment ID or URL). Supports `expected_old` and `dry_run`.
- `images-update` *(write, `upload_files`)* — Updates alt text, title, and caption for 1–20 image attachments without altering media files. Supports `expected_old` and `dry_run`.

#### Redirects
- `redirects-list` *(read)* — Lists configured Rank Math redirects with sources, destinations, HTTP status codes, active/inactive status, and hit counts.
- `not-found-list` *(read)* — Lists top 404 URIs ordered by hit count from Rank Math 404 Monitor or Brownie's built-in 404 logger.
- `redirect-create` *(write)* — Creates a Rank Math redirect (`301`, `302`, `307`) while blocking exact active duplicates and infinite redirect loops. Undoing sets the redirect `inactive` rather than deleting it.
- `redirect-set-status` *(write)* — Toggles a Rank Math redirect between `active` and `inactive`.

#### Content
- `find-replace` *(write, **default OFF**)* — Replaces visible plain text in `post_content` and Elementor JSON (including Elementor 4 atomic text props) while never altering HTML tags, block comments, or Elementor structural/style/URL keys. Requires a minimum 3-character search string, enforces `unfiltered_html` if `<` or `>` appears in the replacement, and supports `dry_run` + `expected_count`.
- `business-info-get` *(read)* — Reads stored business details (`brownie_business` option) used by `[brownie_info]`.
- `business-info-update` *(write)* — Updates business details (name, phone, email, address fields, hours, website, social links) with validation, `expected_old`, `dry_run`, and full undo.

#### Maintenance
- `unused-images` *(read, `upload_files`)* — Finds oldest image attachments not referenced as featured images, WooCommerce galleries, site icon/logo, post content, or Elementor data. Read-only; Brownie never deletes media files.
- `cache-clear` *(write, **default OFF**)* — Purges detected caches (LiteSpeed, Elementor CSS, WP Rocket, W3 Total Cache, WP Super Cache) when `confirm: true`. Logged for audit; marked non-undoable.

#### Reports
- `report-data` *(read)* — Summarizes monthly Brownie activity (changes by tool/status, pages touched, SEO fields filled, alt texts added, redirects created/toggled, undos, jobs, incidents) plus current SEO/health snapshot counts.

#### Jobs
- `job-start` *(write)* — Opens a named batch job (`job_...`) so multiple write calls are grouped together and checked as a unit.
- `job-finish` *(write)* — Closes an open job and runs the Site Watchdog across changed pages.
- `undo-change` *(write)* — Reverts a single `applied` log entry if the current value still matches what Brownie wrote.
- `undo-job` *(write)* — Reverts all `applied` changes in a job in reverse order and reports any fields refused because they were modified afterwards.

#### Log
- `log-list` *(read)* — Paginated query over `wp_brownie_log` filtered by `job_id`, `status`, or `tool` (values truncated to 200 characters).

---


