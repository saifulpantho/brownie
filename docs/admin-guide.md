# Installing, connecting and using Brownie

[← Back to README](../README.md)

## Installation, Connecting an AI, Daily Usage & Uninstalling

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