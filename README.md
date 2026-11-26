# Brownie

**Your AI's little magic helper inside WordPress.**

Brownie gives AI assistants safe, auditable, reversible tools for WordPress SEO, redirects, content updates, media metadata, site health, and approved companion plugins — without granting full administrator access or letting an AI model silently break your site.

---

## 1. Philosophy: Why Brownie Exists

Connecting an AI assistant directly to WordPress via generic REST endpoints or full administrator credentials creates serious operational risks:

1. **Over-privileged access:** Standard WordPress REST APIs let an administrator-level token install plugins, edit users, or delete content permanently.
2. **Hallucinated or malformed inputs:** Small or local models can send unexpected fields, invalid HTML, oversized batches, or stale values.
3. **Silent breakage:** Without read-back verification or post-change site checks, a bad edit can break a page or SEO tag without anyone noticing.
4. **No single-click rollback:** WordPress meta and third-party plugin tables do not always provide easy batch undo across multiple pages.

Brownie solves this by acting as a **strict, zero-trust tool gateway** inside WordPress:

- **Least privilege:** AI assistants connect as a dedicated `brownie-ai` user with the **Editor** role (never Administrator), using an Application Password scoped exclusively to `/brownie/v1/*`.
- **Structured, schema-validated tools:** Every tool exposes a strict JSON Schema. Unknown keys are stripped by default, types are coerced safely, and HTML/scripts are filtered.
- **Every write is logged and reversible:** Before/after values are recorded in `wp_brownie_log`, grouped into jobs, verified on read-back, checked by the Site Watchdog, and undoable individually or as an entire job.
- **Self-protecting:** Speed limits, 5-error auto-disable, PHP fatal crash guards, and an emergency `wp-config.php` kill switch keep the site safe even if an AI or plugin misbehaves.

---

## 2. Built-In Features & Why Each Exists

### Authentication, Pairing & Access Control

- **60-Second One-Time Pairing (`brownie1:...`):**
  Instead of manually copying long Application Passwords into chat prompts, administrators can generate a one-time pairing key in **Brownie → Connections → AI connections**. The key expires in **60 seconds**, is hashed with HMAC-SHA256 using `wp_salt('auth')`, uses an atomic `add_option()` claim so it can only be redeemed once, requires HTTPS, and is rate-limited (`5` attempts per 15 minutes; `5` successful pairings per IP per hour). The pairing key never contains the Application Password itself.
- **`brownie-ai` Editor Account Flow:**
  Brownie includes a one-click helper to create the `brownie-ai` user with the **Editor** role. Pairing refuses to run if `brownie-ai` is missing the Editor role or has Administrator privileges.
- **Scoped Application Passwords (`/brownie/v1/*`):**
  Every Brownie-created Application Password is tagged with `BROWNIE_DSH_APP_ID`. A `rest_pre_dispatch` guard blocks that credential from calling any core WordPress or third-party REST route outside `/brownie/v1/*` (returning HTTP `403`).
- **Trusted Proxy Header Selection:**
  In **Brownie → Settings → Advanced**, administrators explicitly choose whether client IPs come directly from `REMOTE_ADDR` (`None`, the default) or from `X-Forwarded-For` / `CF-Connecting-IP`. Keeping `None` by default prevents visitors from spoofing forwarded headers.
- **Secret-Free Access History & Connected AIs Dashboard:**
  **Brownie → Connections → AI connections** displays active Brownie connections, per-connection daily and 7-day call counts, device labels, self-reported AI names, last seen IPs, unused pairing codes (with Cancel buttons), one-click Revoke buttons, and recent access events (`wp_brownie_ai_access`). Credentials and request bodies are never stored in logs or access history.

---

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

### Safety & Self-Protection Layers

1. **Dry-Run Previews (`dry_run: true`):** Every write tool can preview old vs. new values and record `dry_run` entries without modifying site data or consuming rate-limit quota.
2. **`expected_old` & `expected_count` Guards:** Prevents stale AI writes from overwriting changes made by a human editor or another process (`skipped_old_mismatch`).
3. **Read-Back Verification:** Immediately after writing any field, Brownie reads it back from WordPress. If the stored value differs from what was written, Brownie restores the old value, logs `failed`, and records a guard error.
4. **Jobs + Site Watchdog (with Inconclusive Handling):** When a job finishes (or after an auto-job write), Brownie fetches the homepage and up to 9 changed post permalinks (plus approved extension frontend URLs). Each request waits up to 8 seconds, and the whole check has a 45-second time budget (filter `brownie_watchdog_time_budget`). URLs not reached in time are listed as skipped instead of failed. If any URL returns HTTP 500+, HTTP 404 for a published page, a successful (2xx) page under 500 bytes, or WordPress's critical error text (after one retry), Brownie **automatically undoes the entire job** and **pauses itself**. A normal short 404 or redirect is no longer treated as broken because of its size. If *every* URL fails at the network layer (e.g., hosting blocks loopback HTTP requests), or nothing could be checked, the watchdog marks the result `inconclusive` and alerts the admin instead of falsely undoing valid work.
5. **Speed Limits:** Enforces per-minute (`120` default) and per-hour (`1000` default) applied change limits, checking the full planned change count upfront so multi-field calls never stop halfway.
6. **5-Error Auto-Disable & Crash Guard:** Five errors on a tool within 60 minutes automatically disable that tool. An in-flight marker (`brownie_inflight`) paired with `register_shutdown_function()` and a 120-second stale timeout check disables any tool involved in a PHP fatal error or killed request.
7. **Emergency Off Switch (`BROWNIE_DISABLE`):** Adding `define( 'BROWNIE_DISABLE', true );` to `wp-config.php` immediately halts all Brownie routes, hooks, and tools while showing an admin notice.
8. **Admin Email Alerts:** Guard incidents (crashes, error limits, watchdog failures, inconclusive watchdogs) send throttled email alerts (max once per 15 minutes per incident type) and appear as dismissible admin notices.
9. **Per-post permissions:** reading a post (`page-text`, `seo-get`) needs `read_post` for that post; changing one needs `edit_post`. Listing drafts, pending or private content (`list-pages`, `seo-list`) needs that post type's "edit others" capability, and `private`/`any` also needs "read private".
10. **Safe link checking:** external link checks use WordPress's safe HTTP functions, which refuse localhost and private-network addresses, also after redirects.
11. **Private 404 log:** only the path of a missing URL is stored (no `?query` part), and referrers keep only scheme, host and path. Upgrading to 2.2.2 deletes old 404 rows that contained query strings.
12. **Large sites:** `seo-list` with `only_issues` and `oversized-images` scan in batches and stop at 5,000 posts / 10,000 images (filters `brownie_scan_cap`, `brownie_image_scan_cap`); results then include `scan_limited: true`.

---

### Front-End & Admin Extras

- **`[brownie_info]` Shortcode:** Outputs stored business info anywhere on your site (e.g., `[brownie_info field="phone" link="1"]`, `[brownie_info field="address"]`, `[brownie_info field="hours"]`).
- **Built-In 404 Logger:** When enabled in **Brownie → Settings → General** (useful if Rank Math 404 Monitor is not active), logs non-bot, non-static-asset 404 hits in `wp_brownie_404` with 1-minute per-URI transient throttling and a 5,000-row cap.
- **"AI at work" Admin-Bar Badge:** Shows `AI at work: <name>` in the WordPress admin bar for 5 minutes after an AI write call or while an AI job is open.
- **Auto Cache Purge:** Automatically purges LiteSpeed Cache and WP Rocket page cache for posts modified or undone by Brownie (`auto_purge` setting).
- **Monthly Reports & Formula-Safe CSV Export:** Printable **Brownie → Activity log → Reports** view and CSV export (`admin-post.php?action=brownie_export_csv`) with UTF-8 BOM and spreadsheet formula-injection neutralization (`'`, prefixing leading `=`, `+`, `-`, `@`, `\t`, `\r`).
- **Try it (auto-generated forms):** every tool on **Brownie → Tools** has a **Try it** button that opens a form generated from the tool's `input_schema` (nested object/array/JSON inputs; Job ID, "Send empty" and extra JSON under "More options"). Read tools run directly; write tools show **Preview** first and the **Apply now** button appears inside the preview. Companion write tools that cannot preview ask for confirmation before applying.
- **WordPress Abilities API & MCP Support:** Registers all active Brownie tools (and approved extension tools) under the `brownie` category (`brownie/<tool-id>`) with `wp_register_ability()`, `show_in_rest => true`, and `mcp.public => true`.
- **SHA-256 Verified GitHub Updater:** Checks `Saifulpantho/brownie` releases on GitHub, restricts downloads to official GitHub HTTPS domains, and verifies the downloaded `brownie.zip` against `brownie.zip.sha256` before WordPress installs an update.

---

## 3. Zero-Trust Extension Gateway & Approved Plugins System

### Why This Was Added

Companion WordPress plugins (such as form builders like FumiForm or booking plugins) often want to expose safe AI tools without duplicating authentication, pairing keys, rate limiting, job tracking, Change Log auditing, or Undo infrastructure.

Brownie's Extension Gateway lets companion plugins plug into Brownie cleanly while keeping `brownie.php` completely generic and free of companion-specific code.

### Zero-Trust Guardrails

1. **Explicit Admin Allowlist (`approved_plugins`):** Calling `Brownie_Registry::register_extension()` only announces a plugin to Brownie. Its tools are **not** loaded into `Brownie_Registry::get_tools()`, REST `/tools` or `/run`, MCP `wp_register_ability()`, Undo, Watchdog, or speed-limit hooks until an Administrator explicitly clicks **Approve** in **Brownie → Connections → Companion plugins**.
2. **Immutable `wp-config.php` Lock (`BROWNIE_APPROVED_PLUGINS`):** Defining `BROWNIE_APPROVED_PLUGINS` in `wp-config.php` overrides the database allowlist and locks the **Approved Plugins** panel so no additional plugins can be approved or revoked from the admin UI:

       define( 'BROWNIE_APPROVED_PLUGINS', array(
           'fumiform/fumiform.php',
       ) );

3. **Every Companion Tool Starts OFF:** When an approved extension is first discovered, every external tool (read and write) defaults to **OFF** in `brownie_settings` until an Administrator turns it on in **Brownie → Tools**. The Approved Plugins table lists each tool with its kind, capability and whether it supports previews before you approve. Revoking an extension clears its saved tool switches (also for inactive plugins), so a future re-approval starts with everything OFF.
   - **Capability floor:** read tools must use a capability that subscribers and customers lack (e.g. `edit_posts`); write tools one that contributors and authors lack too (e.g. `edit_others_posts`). `read`, `exist` and `level_0` are always refused. Weaker tools are skipped with a `_doing_it_wrong` notice.
   - **Verified identity:** `plugin` must be the basename of an **active** plugin (or an mu-plugin), and every callback (tools, `can_undo`, `read_object`, `write_object`, `watchdog_urls`, `count_changes`) must be defined inside that plugin's own files. Built-in PHP functions are refused as callbacks. Otherwise the whole registration is refused.
   - **Inactive approvals:** approved plugins that are deactivated stay listed as *Approved, not active* with a **Revoke** button.
4. **Core Protection Against Collisions:** External extensions can never override or collide with any built-in Brownie tool ID or any built-in `object_type` (`post`, `attachment`, `redirect`, `option`, `cache`, `application`), nor hijack another extension's tool IDs or `object_types`. External tools cannot set `manage_job => true`.
5. **Fail-Closed Custom Undo:** When undoing a change whose `object_type` is owned by an extension, `Brownie_Core::undo_change()` requires the extension to be currently approved, requires `can_undo` to be callable and return strictly `true` (`=== true`) for `( $user_id, $object_type, $object_id, $field )`, and verifies restoration via `read_object` and `write_object`. If `can_undo` is missing or returns anything other than `true`, the undo is refused with a `forbidden` error.
6. **Strict Input Normalization with Opt-In `additionalProperties`:** `Brownie_Core::normalize_input()` strips undeclared keys by default. Only when a schema explicitly sets `'additionalProperties' => true` are extra keys accepted—with dynamic keys sanitized via `sanitize_key()` and recursion strictly capped at 5 levels.

---

### Developer Reference: Registering a Companion Plugin

Companion plugins should hook into `brownie_register_extensions` (fired on WordPress `init` at priority `5`, before `Brownie_MCP` registers abilities) and call `Brownie_Registry::register_extension()`. Custom `object_types` must be lowercase keys up to 20 characters (`varchar(20)` in `wp_brownie_log`). Tool IDs may only use lowercase letters, digits and single dashes (max 60 characters, e.g. `my-plugin-update`) so they work as MCP ability names; other IDs are skipped with a `_doing_it_wrong` notice.

    add_action( 'brownie_register_extensions', function () {
        if ( ! class_exists( 'Brownie_Registry' ) ) {
            return;
        }

        Brownie_Registry::register_extension( array(
            'plugin'        => plugin_basename( __FILE__ ),
            'name'          => 'My Companion Plugin',
            'description'   => 'Adds safe AI tools for custom records.',
            'object_types'  => array( 'my_record' ), // max 20 chars, non-builtin
            'can_undo'      => function ( int $user_id, string $object_type, int $object_id, string $field ): bool {
                // Return strictly true only when allowed (note: Watchdog passes $user_id = 0).
                if ( 0 === $user_id ) {
                    return true;
                }
                return user_can( $user_id, 'edit_others_posts' );
            },
            'read_object'   => function ( string $object_type, int $object_id, string $field ) {
                // Return current scalar string value or WP_Error.
                return get_my_record_field( $object_id, $field );
            },
            'write_object'  => function ( string $object_type, int $object_id, string $field, string $value ) {
                // Restore old value; return true or WP_Error/false.
                return update_my_record_field( $object_id, $field, $value );
            },
            'watchdog_urls' => function ( array $object_ids, string $job_id, string $object_type ): array {
                // Optional: return same-site frontend URLs for Watchdog to verify.
                return array(
                    array( 'url' => home_url( '/my-records/' ), 'must_exist' => true ),
                );
            },
            'count_changes' => function ( string $tool_id, array $args ): int {
                // Optional: return planned change count for rate limiting (defaults to 1).
                return 1;
            },
            'tools'         => array(
                array(
                    'id'           => 'my-plugin-list',
                    'section'      => 'My Plugin',
                    'label'        => 'List Records',
                    'description'  => 'Lists custom records.',
                    'kind'         => 'read',
                    'capability'   => 'edit_others_posts',
                    'idempotent'   => true,
                    'input_schema' => array(
                        'type'       => 'object',
                        'properties' => array(
                            'limit' => array( 'type' => 'integer', 'default' => 20, 'minimum' => 1, 'maximum' => 100 ),
                        ),
                    ),
                    'callback'     => 'my_plugin_tool_list',
                ),
                array(
                    'id'           => 'my-plugin-update',
                    'section'      => 'My Plugin',
                    'label'        => 'Update Record',
                    'description'  => 'Updates a custom record field with Undo support.',
                    'kind'         => 'write', // Defaults OFF in Brownie -> Tools
                    'supports_dry_run' => true, // Required for previews: your callback must check $context['dry_run'] and change nothing when it is true. Without this, Brownie refuses dry runs.
                    'capability'   => 'edit_others_posts',
                    'idempotent'   => true,
                    'input_schema' => array(
                        'type'                 => 'object',
                        'required'             => array( 'id' ),
                        'additionalProperties' => true, // Opt-in dynamic keys (sanitized & max depth 5)
                        'properties'           => array(
                            'id'    => array( 'type' => 'integer', 'minimum' => 1 ),
                            'title' => array( 'type' => 'string' ),
                        ),
                    ),
                    'callback'     => 'my_plugin_tool_update',
                ),
            ),
        ) );
    } );

#### Writing changes safely: Brownie_Extension_API::change()

Companion write tools should never write data directly. Instead, they call `Brownie_Extension_API::change( $context, $change )` with the `$context` their callback received.

The `$change` array uses these keys:

- `object_type` (string, required): must be one of the extension's own `object_types`.
- `object_id` (int, optional).
- `object_key` (string, up to 191 characters, optional): use it for things named by text, such as a menu location (`primary`), an option name, or a product SKU.
- `field` (1–60 characters).
- `new_value` (string or number).
- `expected_old` (optional): if the current value differs, the change is skipped with status `skipped_old_mismatch`.
- `read` (callable): returns the current value as a string.
- `write` (callable): takes the new string value.

Brownie then does the following:

1. Reads the current value.
2. Respects dry runs automatically. In a dry run, the status is `dry_run` and nothing is written.
3. Writes the new value.
4. Reads the value back.
5. If the read-back value is different, restores the old value and sets the status to `failed`.
6. Logs the change, so it can be undone and checked by the Watchdog.

`change()` returns an array with `field`, `old`, `new`, `read_back`, `status` and `change_id`. For bad input, such as an `object_type` that the tool's extension does not own, it returns a `WP_Error`.

Tools that use `change()` for every write can safely set `'supports_dry_run' => true`.

Tool callbacks must return `Brownie_Extension_API::ok( $data )` or `Brownie_Extension_API::error( $code, $message )`. These work the same as `Brownie_Core::ok()` and `Brownie_Core::error()`. If a callback returns a `WP_Error`, Brownie converts it to a Brownie error. Any other return value becomes the error `bad_tool_result`.

Example:

    function my_plugin_tool_update( array $args, array $context ): array {
        $res = Brownie_Extension_API::change( $context, array(
            'object_type' => 'my_record',
            'object_id'   => (int) $args['id'],
            'field'       => 'title',
            'new_value'   => (string) $args['title'],
            'read'        => function () use ( $args ) { return (string) get_my_record_field( (int) $args['id'], 'title' ); },
            'write'       => function ( string $v ) use ( $args ) { return update_my_record_field( (int) $args['id'], 'title', $v ); },
        ) );
        if ( is_wp_error( $res ) ) {
            return Brownie_Extension_API::error( $res->get_error_code(), $res->get_error_message() );
        }
        return Brownie_Extension_API::ok( array( 'changes' => array( $res ) ) );
    }

**Other rules for companion tools:**

- `object_key` is passed as an extra LAST argument to `can_undo( $user_id, $object_type, $object_id, $field, $object_key )`, `read_object( $object_type, $object_id, $field, $object_key )` and `write_object( $object_type, $object_id, $field, $value, $object_key )`. `watchdog_urls( $object_ids, $job_id, $object_type, $object_keys )` receives the list of keys as a 4th argument. Older callbacks with fewer parameters keep working.
- Write tools may set `'destructive' => true` (for example, delete tools). This is shown to MCP clients.
- Input nesting is limited to 5 levels. Send big nested data, such as Elementor JSON, as a string and decode it in your tool.
- With `'additionalProperties' => true`, extra input keys are kept exactly as written when they only use letters, digits, `_` or `-` (max 64 characters, for example `ProductSKU`). Other keys are cleaned with `sanitize_key()`.
- WPCode snippets cannot register as companions, because their code is not inside a plugin folder. Use a small plugin or a must-use plugin in `wp-content/mu-plugins/` instead.
- Revoking a plugin that still has undoable changes asks for confirmation first ("Revoke anyway"). After revoking, Brownie can no longer undo or Watchdog-check those changes.

---

## 4. Installation, Connecting an AI, Daily Usage & Uninstalling

### Installation

1. Upload the `brownie` folder (containing `brownie.php`) to `wp-content/plugins/brownie/`.
2. Activate **Brownie** in WordPress **Plugins**.
3. On activation, Brownie creates its custom tables (`wp_brownie_jobs`, `wp_brownie_log`, `wp_brownie_404`, `wp_brownie_ai_usage`, `wp_brownie_ai_names`, `wp_brownie_ai_access`), initializes default settings, and schedules the daily `brownie_cleanup` WP-Cron job. The `wp_brownie_log` table has an `object_key` column (added in 2.2.2).
4. *(Optional)* To lock approved companion plugins via `wp-config.php`, define `BROWNIE_APPROVED_PLUGINS` as an array of plugin basenames.

### Connecting an AI Assistant

1. Go to **Brownie → Connections → AI connections** (requires `manage_options` and HTTPS for Application Passwords / pairing).
2. Click **Create user "brownie-ai" (Editor)** (or select an existing Editor/Administrator account).
3. Either:
   - Click **Create one-time pairing key** and paste the `brownie1:...` key into your DSH / compatible client within 60 seconds, **or**
   - Click **Generate Application Password** and configure your REST or MCP client using the displayed Username, REST Base URL (`/wp-json/brownie/v1/`), or MCP Endpoint (`/wp-json/mcp/mcp-adapter-default-server`).
4. Click **Test connection** to verify `ping`, and monitor active clients in **Connected AIs**.

### Daily Usage & Maintenance

- **Home:** status with Pause/Resume (admins), "Needs attention" (incidents, tools Brownie switched off, failed watchdogs), connected AIs at a glance (admins), last 5 jobs. If no AI is connected, Home says so and points to Tools.
- **SEO & Health:** tabs SEO · Images · Redirects & 404s · Health checks · Business info. Changes are always previewed first; **Apply now** appears inside the preview.
- **Tools:** every tool with **Try it**. Admins also switch tools on or off here. Editors see switched-off or paused tools greyed out with the reason.
- **Activity log:** tabs Changes (filter, Watchdog results, CSV, **Undo** a change or a whole job) · Reports.
- **Connections** (admins): tabs AI connections (pairing key, Application Password, test, connected AIs) · Companion plugins (approve/revoke).
- **Settings** (admins): tabs General (alert email, cache purge, 404 logging, editor access to PHP errors) · Safety limits (changes per minute/hour, log retention, speed meter) · Advanced (trusted proxy header, uninstall cleanup, environment, **Self-Test**).
- Editors see Home, SEO & Health, Tools and Activity log. Old Brownie page links (for example from older alert emails) redirect to the new pages automatically.

### WP-Cron Cleanup

Brownie schedules a daily `brownie_cleanup` event that:
- Deletes `brownie_log`, `brownie_ai_access`, and finished `brownie_jobs` rows older than `retention_days` (default `90` days).
- Caps `brownie_404` at `5,000` rows (pruning oldest `last_seen` entries).
- Trims `brownie_ai_usage` to the recent 8-day window and `brownie_ai_names` to 90 days.
- Deletes expired pairing codes and checks for stale in-flight crash markers.

### Uninstalling

By default, deleting Brownie preserves your Change Log and settings in case you reinstall later. To erase all Brownie tables (`brownie_jobs`, `brownie_log`, `brownie_404`, `brownie_ai_usage`, `brownie_ai_names`, `brownie_ai_access`), options (`brownie_*`), and transients upon plugin deletion:

1. Go to **Brownie → Settings → Advanced**.
2. Check **Remove all Brownie data when the plugin is deleted** (`remove_data_on_uninstall`).
3. Save Settings, then deactivate and delete Brownie from **Plugins**.