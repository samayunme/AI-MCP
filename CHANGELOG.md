# AI MCP by WEBMOSH: Changelog

## v1.3.1

- **Upload a backup.** AI MCP > Backups has a new **Upload a backup** card. It takes a database dump (`.sql` or `.sql.gz`) from AI MCP, phpMyAdmin or another backup plugin, a zip that holds a `.sql`, or a zip of site files. Uploaded backups get an "Uploaded" badge and restore like any other.
- **Scan the backup folder.** Files bigger than the server's upload limit can be copied into the backup folder by FTP or the host's file manager; **Scan the backup folder** turns them into backups. The `backup_scan` MCP tool does the same for an AI.
- **Smarter database restore.** Reads standard mysqldump and phpMyAdmin exports (multi-line `CREATE TABLE`, exports without `DROP TABLE`), always keeps this site's address (`siteurl` and `home`) and refuses a dump whose tables use a different prefix.

## v1.3.0

- **New module: Backups.** AI MCP now makes its own backups, no other plugin needed. Back up the database, the files (all of wp-content or only uploads) or both with one click, or daily / weekly on a schedule. Backups live in a private folder inside uploads that the web can't open, and only the newest ones you choose to keep stay on disk. Switch it on in AI MCP > Modules; it gets its own **Backups** screen.
- **Downloads and restore.** Download the database or the files zip of any backup. Restore puts the database back as it was; a safety backup of the current database is made first, your current MCP connection stays connected, and a backup made on another site address is refused. Files are restored by hand from the zip.
- **6 MCP tools** (`backup_list`, `backup_create`, `backup_restore`, `backup_delete`, `backup_get_settings`, `backup_update_settings`) so an AI can back up the site before big changes. Restores need `confirm: "RESTORE"` and the "Plugins, plugin settings" permission.
- **SEO: shop pages stay out of Google by default.** Cart, checkout, my account and CartFunnel / CartFlows checkout, upsell, downsell and thank-you steps now get noindex and are left out of the sitemap. Landing and optin steps stay visible, and any page set to "Show in search results" still shows. Switch: SEO > Taxonomies & archives > Special pages, or `archives.noindex_store_pages`.
- **PHP compatibility checked for 7.4 to 8.4** across every file; runs in production on PHP 8.1.

## v1.2.4

- **CartFunnel design previews are read-only pictures**: no nested buttons, inputs or links inside the preview tiles, which also stops tiles spilling their content.

## v1.2.3

- **Checkout designs for CartFunnel.** The Store Checkout screen now has a gallery of 8 prebuilt checkout + thank-you designs: Classic, Express, Course Enrollment, Trust Builder, Two-Step, Bold Offer, Minimal and Service Booking. Pick one (tile or dropdown) and a live preview of its checkout and thank-you pages shows underneath, with a light/dark theme switch.
- **One click to use a design**: apply it to your current Store Checkout, create a new Store Checkout with it, or create it as a separate funnel. Pages are built as editable Elementor layouts (blocks without Elementor) and follow your theme colors.
- Developers: add designs with the `cartfunnel_checkout_designs` filter; REST at `ai-mcp/v1/cartfunnel-designs/{list,create,apply}`.

## v1.2.2

- **CartFunnel blends into any theme.** Checkout, thank-you, optin, offer and order bump styles no longer use fixed white cards or gray text. Surfaces, borders and muted text are mixed from the theme's own text color, so they read right on light, dark and colored sites. Inputs, notices and the place-order button keep the theme's styling.
- **Brand color is optional.** Leave CartFunnel's color at its default and pages take the theme's colors. Set a color (globally or per step) and buttons, links and highlights use it, with black or white button text picked for contrast.

## v1.2.1

- **New admin design.** Every AI MCP screen gets a rebuilt stylesheet: grouped sidebar next to the content, cleaner header, cards, stats, activity feed with inline status icons, modules, settings and AI Agent. It loads from a new file with a cache-busting version, so an old cached stylesheet can no longer break the layout.
- **CartFunnel steps show your site header and footer by default** (Elementor "Full width" template). Existing steps on the old blank canvas are switched once; you can still pick Canvas per step.
- **Polished checkout**: card layout, sticky order summary, cleaner fields, coupon bar, payment method cards, bigger place-order button and a secure-checkout bar (filter: cartfunnel_checkout_trust).
- **Polished thank-you page**: order confirmation banner with the order number and receipt email, plus card-style order overview, items and addresses.

## v1.2.0

- **New module: CartFunnel.** Sales funnels for WooCommerce with the same building blocks as CartFlows: landing, optin, checkout, upsell, downsell and thank-you steps. Switch it on in AI MCP > Modules; it gets its own CartFunnel menu (Dashboard, Funnels, Store Checkout, Settings).
- **Checkout steps**: their own products and prices, order bumps (four positions, discounts, images), product options (pick one or many, change quantities), checkout field editor, four layouts (two column, one column, two step, modern), colors, button text, coupon and order notes switches.
- **Upsells and downsells** after the order. Bank transfer, cheque and cash on delivery orders get the offer added in one click; card orders get a separate offer order paid on the WooCommerce pay page.
- **Store Checkout**: send the WooCommerce checkout page and every cart to a funnel.
- **A/B split tests** with traffic split, sticky visitors and "declare winner".
- **Analytics**: visits, unique visitors, conversions, revenue, order bumps and offers per step and per day, plus a store-wide dashboard. Optin leads with CSV export and webhooks (Zapier, Make, n8n).
- **Templates**: six starter funnels. With Elementor every step opens as a ready Elementor layout.
- **Import from CartFlows**: funnels, step pages, Elementor layouts, products, order bumps and offers. CartFlows widgets become CartFunnel shortcodes. Plus JSON export and import between sites.
- **25 MCP tools (cf_...)** so an AI can build, tune and report on every funnel.

## v1.1.0

- **Modules** and the **SEO module**: titles, descriptions, schema, sitemaps, redirects, 404 monitor, analysis and 17 MCP tools.

## v1.0.6

- **Security fix**: MCP and AI Agent tool results now mask API keys, tokens, passwords and other secrets (by setting name and by known key formats), and a masked value can never be written back as a setting. If you used 1.0.5 or older with an MCP app, rotate your AI provider keys.

## v1.0.5

- **Auto-updates from GitHub are back**: AI MCP is distributed from GitHub and webmosh.com, so new releases show up on the Plugins page and install automatically again. Every update zip is checked against GitHub's SHA-256 checksum and only ever comes from this repo.
- **Self-update tools are back**: MCP apps and the AI Agent can check for and install AI MCP updates (this plugin only).

## v1.0.4

- **Fixed**: switching WooCommerce features on or off failed on WooCommerce 11 (it called a method WooCommerce made private).

## v1.0.3

- **Safer output**: every admin screen and the chatbot container are escaped with wp_kses().
- **Cleaner IP allow list checks** and other code fixes. Requires WordPress 6.2+.

## v1.0.2

- **Auto-updates from GitHub**: AI MCP now updates like any wordpress.org plugin. New releases show up on the Plugins page and in Dashboard > Updates, and auto-updates are switched on by default (you can turn them off on the Plugins page).
- **Verified downloads**: every update zip is checked against GitHub's SHA-256 checksum before it installs, and it only ever comes from this repo.
- **Self-update tools**: MCP apps and the AI Agent can check for and install AI MCP updates (this plugin only).

## v1.0.1

- **Elementor MCP switch**: the AI can now turn Elementor MCP on or off. It's a site setting, not an Elementor experiment, so it was missing from the features list before.
- **WooCommerce features**: new tools to list and switch WooCommerce features, including MCP integration.

## v1.0.0 (first release)

### Install
Download the latest **ai-mcp-x.x.x.zip** from the Releases page, then in WordPress go to **Plugins > Add New > Upload Plugin**, pick the zip and activate. Don't use GitHub's green "Download ZIP" button, it names the folder wrong.

### Features
- **AI Agent**: chat with your site in wp-admin. The AI posts, edits pages and Elementor, manages orders, refunds, stock, products, coupons, customers, users, comments, plugins and settings. Optional "ask before making changes" mode.
- **MCP server** with its own menu tab: connect Claude, ChatGPT, Cursor or ClickUp. 50+ tools, live "connected" status in the MCP tab and the header.
- **Providers**: OpenAI, Anthropic (Claude), Google Gemini, OpenRouter and Others (any OpenAI-compatible API).
- **Chatbots, knowledge base, playground, content and image generator, AI forms, editor and WooCommerce assistant.**
- **AI features stay locked** until an AI provider is connected.
- **Activity log** on Home: every change made by MCP or the AI agent.
- **Security**: hashed access tokens, brute-force lockout, IP allow list, read-only switch, per-area permissions, prompt-injection guard, hard blocks on admin-level actions, "Disconnect everything" button.
- **WEBMOSH branding** and color theme.

### Requirements
WordPress 6.2+, PHP 7.4+. WooCommerce and Elementor are optional.
