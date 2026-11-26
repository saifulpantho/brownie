# Changelog

## 2.3.0 — first public release
- New admin layout: 12 menu items became 6 — Home, SEO & Health, Tools, Activity log, Connections, Settings — with tabs.
- Tools: every tool has a **Try it** button (replaces "Run a tool"). Editors see switched-off or paused tools greyed out with the reason.
- Preview first: write actions show Preview; **Apply now** appears inside the preview.
- New Home: Pause/Resume, Needs attention, connected AIs at a glance, last jobs. Red alert notice hidden on Home.
- Settings tabs: General, Safety limits, Advanced (each saves only its own settings).
- Connections: AI connections and Companion plugins.
- Old page links redirect to the new pages. Self-Test is admin-only.
- Fix: unused-images works on SQLite (WordPress Playground).

## 2.2.2
- Watchdog: 45-second time budget, skipped/partial results, short-page rule only for 2xx pages.
- Safe external link checks, per-post read/edit permission checks, private 404 log (path only).
- Batched large-site reports, validated tool results, revoke warning for undoable changes.
- `Brownie_Extension_API::change()` for companion plugins; text object keys (`object_key`, DB 2.2.2).

## 2.2.1
- Companion plugins: minimum capability, all tools start OFF, verified plugin identity, inactive approvals visible.

## 2.2.0
- Companion plugin gateway (Approved Plugins). MCP-safe tool IDs, required `supports_dry_run` for previews.

## 2.1.3
- 60-second pairing keys, trusted-proxy IP selection, secret-free access history, Connected AIs panel.

## 2.0.x
- Version 2 rebuild: direct REST door and MCP abilities, jobs, change log with undo, watchdog, self-protection.
