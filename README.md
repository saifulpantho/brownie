# Brownie

**Your AI's little magic helper inside WordPress.**

Brownie gives AI assistants (Claude, local models, any MCP or REST client) a small set of safe tools to look after a WordPress site: SEO, images, redirects, health checks and business info. Every change is previewed, logged and easy to undo, and the AI never gets administrator access.

> In Scottish folklore, a brownie is a little house spirit who quietly does the chores while the family sleeps.

## Why Brownie

- **Safe by design.** The AI connects as a dedicated Editor account with a key that only works for Brownie. No plugin installs, no user changes, no code.
- **Preview first.** Every write tool shows old vs. new values before anything is saved.
- **Everything can be undone.** Changes are grouped into jobs; undo one change or a whole job in one click.
- **It protects your site.** After a job, a watchdog loads the changed pages. If the site breaks, Brownie undoes the job and pauses itself. Speed limits, crash guards and an emergency off switch are built in.
- **You can do it yourself too.** Every tool the AI uses has a **Try it** button in the admin, with the same preview and undo.

## What it can do

- **SEO:** read and update titles, descriptions, focus keywords and robots settings (Rank Math, Yoast), find pages with SEO issues, check headings.
- **Images:** alt text, oversized and unused images.
- **Redirects & 404s:** create and switch redirects, see missing pages.
- **Health checks:** site health report, security check, PHP errors, sitemap and robots.txt, broken links, orphan pages.
- **Business info:** name, phone, address and hours for the AI and the `[brownie_info]` shortcode.
- **Companion plugins:** other plugins can add their own tools after an admin approves them.

Full list: [docs/tools.md](docs/tools.md).

## Requirements

- WordPress 6.9 or newer (uses the WordPress Abilities API)
- PHP 8.0 or newer
- HTTPS for connecting an AI (Application Passwords)

## Install

1. Download `brownie.zip` from the [latest release](https://github.com/Saifulpantho/brownie/releases/latest).
2. In WordPress: **Plugins → Add New → Upload Plugin**, choose the zip, activate.
3. Go to **Brownie → Connections**, click **+ Connect an AI**, pick your AI (Claude Code, Claude Desktop, Codex, DSH or another app) and follow its steps.
4. Turn tools on or off in **Brownie → Tools**.

Updates appear in **Plugins** like any other plugin (each download is checked with SHA-256).

## The admin at a glance

**Home** (Getting started checklist, status, Pause/Resume, things that need attention) · **SEO & Health** · **Tools** (switches, presets, Try it) · **Activity log** (changes with Undo, reports) · **Connections** (AI connections, companion plugins) · **Settings**

## Documentation

- [How Brownie works](docs/how-it-works.md): philosophy and safety layers (preview, read-back, watchdog, speed limits, crash guard)
- [Installing, connecting and using Brownie](docs/admin-guide.md): setup, daily use, cleanup, uninstalling
- [Built-in tools](docs/tools.md): every tool and what it does
- [Security](docs/security.md): pairing keys, scoped passwords, trusted proxy, access history
- [Companion plugins](docs/companion-plugins.md): developer guide for adding your own tools
- [Changelog](CHANGELOG.md) · [Security policy](SECURITY.md)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
