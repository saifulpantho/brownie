# How Brownie works

[← Back to README](../README.md)

## Philosophy: Why Brownie Exists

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

