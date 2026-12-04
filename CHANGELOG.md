# Changelog

## 2.5.0
- **Fix:** AI connection tokens (`brn1_...`) work again on WordPress 6.8 and newer. Before this, every token was refused with `brownie_invalid_token`.
- **New look:** night-sky header with the Brownie icon, pill tabs, softer cards, pop-up messages, "Copied" feedback, folding sections. Colours live in one block at the top of `assets/admin.css`. Loads only on Brownie screens.
- **Plugin split into files:** `brownie.php` + `includes/` (one file per part) + `assets/`.
- **Tools:** collapsible boxes with an on/off switch in each header, a switch per tool, full descriptions, presets (Read-only, SEO only, Everything) and live search.
- **Home:** Getting started checklist and three number tiles (changes this week, connected AIs, tools on).
- **Connections:** cards for each connected AI (last used, "Not used for 90+ days" flag, a warning when a token was rejected), a "Connect an AI" wizard (Claude Code, Claude Desktop, Codex, DSH, Other app) with one thing to copy, a live 60-second pairing status, and the old manual setup under Advanced.
- **Activity log:** "Who" filter.
- **Alt text:** the images tool accepts up to 100 images per call (was 20), so big jobs need fewer approvals.
- **Security (from 2.4.1):** Brownie tokens and Brownie Application Passwords only work on Brownie's own REST routes; HTTP pairing only on local/private sites; MCP batches capped at 20; AI changes can no longer be labelled "Manual"; Windows support in the skill scripts.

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
