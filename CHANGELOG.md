# AI MCP by WEBMOSH: Changelog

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
WordPress 6.0+, PHP 7.4+. WooCommerce and Elementor are optional.
