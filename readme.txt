=== AI MCP ===
Contributors: samayun1
Tags: ai, chatbot, mcp, ai agent, content generator
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chatbots, content and image generation, AI forms, a knowledge base, an AI agent for wp-admin and an MCP server for your site.

== Description ==

AI MCP brings AI into WordPress and lets AI apps work on your site safely.

* **Chatbots**: unlimited bots, each with its own model, instructions, colors, start message and context size. Embed with [ai_mcp_chatbot id="default"] or show one as a site-wide popup.
* **Knowledge base (embeddings)**: sync your posts, pages and products, or add custom facts. Chatbots answer from your own content. Vectors are stored in your own database.
* **Providers**: OpenAI, Anthropic (Claude), Google Gemini, OpenRouter, and Others: any OpenAI-compatible API, such as DeepSeek, Groq, Mistral, xAI, Together, Perplexity, Qwen or a local Ollama / LM Studio server. Keys can also be set in wp-config.php: MOSHAI_OPENAI_KEY, MOSHAI_ANTHROPIC_KEY, MOSHAI_GOOGLE_KEY, MOSHAI_OPENROUTER_KEY.
* **Playground**: test any model, system prompt, temperature and max tokens.
* **Content generator**: full articles (title, excerpt, HTML body) saved as drafts.
* **Image generator**: images straight into the Media Library, with alt text filled in.
* **AI forms**: build forms with fields and a prompt template, embed with [ai_mcp_form id="..."].
* **Editor and WooCommerce assistant**: titles, excerpts, meta descriptions, tags, full content and product descriptions, plus custom requests. Works in the block editor and the classic editor.
* **Meta descriptions**: a field on every post and page, printed in the head (skipped when an SEO plugin is active).
* **Discussions**: chatbot conversations saved and browsable in wp-admin.
* **Usage and limits**: tokens by day, model and feature. Daily limits per visitor and per user, a burst limit, and optional OpenAI moderation.
* **MCP server**: connect Claude, ChatGPT, Cursor, ClickUp or any MCP client. 50+ tools for posts, pages, Elementor, WooCommerce orders, stock and products, users, comments, plugins and settings.
* **AI Agent**: chat with your site in wp-admin and let the connected AI do the work, with an optional "ask before making changes" mode.
* **CartFunnel module**: sales funnels for WooCommerce. Landing, optin, checkout, upsell, downsell and thank-you steps, order bumps, product options, checkout field editor, Store Checkout, A/B split tests, analytics, leads and import from CartFlows.
* **Audit log and security**: every AI change is logged. Hashed access tokens, brute-force lockout, IP allow list, read-only switch, per-area permissions, and hard blocks on admin-level actions (creating administrators, changing the site URL or admin email, creating login credentials, switching AI MCP off).
* **Automatic updates**: new versions come straight from the official GitHub releases through the normal WordPress updater, checksum-verified.

Nothing calls an AI service until you add an API key or connect an MCP client yourself.

= Developer hooks =

Filters: moshai_models, moshai_query_args, moshai_query_result, moshai_show_popup, moshai_editor_post_types, moshai_mcp_tools, moshai_mcp_call.
JavaScript: window.MoshAI.boot() re-scans the page for chatbots and forms.

== External services ==

AI MCP connects to the third-party services below. It only contacts an AI service after you add an API key (or endpoint) for it, and only the provider you choose for a feature is used.

= OpenAI =
Used for chat, content, images, embeddings (knowledge base) and optional moderation when OpenAI is selected or the moderation option is on. Sent: the prompt or chat messages, the system instructions, and for the knowledge base the text of the content being indexed. Sent each time a feature runs.
Terms: https://openai.com/policies/terms-of-use/ Privacy: https://openai.com/policies/privacy-policy/

= Anthropic (Claude) =
Used for chat, content and the AI Agent when Anthropic is selected. Sent: the prompt or chat messages and the system instructions, each time a feature runs.
Terms: https://www.anthropic.com/legal/consumer-terms Privacy: https://www.anthropic.com/legal/privacy

= Google Gemini =
Used for chat, content, images and embeddings when Google is selected. Sent: the prompt or chat messages, the system instructions, and content text for the knowledge base, each time a feature runs.
Terms: https://ai.google.dev/gemini-api/terms Privacy: https://policies.google.com/privacy

= OpenRouter =
Used for chat, content and the AI Agent when OpenRouter is selected. Sent: the prompt or chat messages and the system instructions, each time a feature runs.
Terms: https://openrouter.ai/terms Privacy: https://openrouter.ai/privacy

= Other OpenAI-compatible APIs =
When you choose "Others", requests go to the endpoint URL you enter (for example DeepSeek, Groq, Mistral, xAI, Together, Perplexity, Alibaba Qwen, or your own Ollama or LM Studio server). The same data as above is sent. Their terms and privacy policies are those of the provider you choose.

= Model lists =
When you open Settings with a key saved, AI MCP asks that provider for its list of available models. Only your API key is sent.

= GitHub (updates) =
To check for updates, AI MCP asks the GitHub API for the latest release of github.com/samayunme/AI-MCP, about every few hours and when you click "Check again" in Dashboard > Updates. Sent: a standard request with the plugin version in the user agent; no site data. Updates download from the same repository.
Terms: https://docs.github.com/site-policy/github-terms/github-terms-of-service Privacy: https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement

= Optin webhooks (CartFunnel) =
Only when you enter a webhook URL on a CartFunnel optin step: each signup (email, name, phone, funnel and step name, site URL, date) is sent to that URL. The terms of the service you choose apply.

= MCP clients =
The MCP server does not contact anything. Apps you connect (such as Claude, ChatGPT, Cursor or ClickUp) send requests to your site with an access token you create, and receive the data their tools ask for. Each app's own terms and privacy policy apply.

== Installation ==

1. Download ai-mcp-x.x.x.zip from https://github.com/samayunme/AI-MCP/releases, upload it in Plugins > Add New > Upload Plugin, and activate.
2. AI MCP > Settings: connect an AI by pasting an API key, and choose the default model.
3. AI MCP > Chatbots: tune the Default bot, then add [ai_mcp_chatbot id="default"] to a page or pick it as the site popup.
4. Optional: AI MCP > MCP: turn on the MCP server, create an access token and connect your AI app.

== Frequently Asked Questions ==

= Do I need an API key? =
For chatbots, the playground, content, images, forms, the knowledge base and the AI Agent, yes: connect OpenAI, Claude, Gemini, OpenRouter or another OpenAI-compatible API. The MCP server works without a key, because the connected app brings its own AI.

= Where is my data stored? =
Settings, chatbot conversations, usage logs, the activity log and knowledge base vectors are stored in your WordPress database. Text is only sent to the AI provider you configure, when a feature runs.

= Can an AI app take over my site? =
No. MCP is off until you turn it on and create a token. You choose which areas AI may change, or make it read-only. Creating or editing administrators, creating login credentials, changing the site URL or admin email and switching AI MCP off are always blocked, and every change is logged.

= How do updates work? =
AI MCP updates from its official GitHub releases through the normal WordPress updater, and auto-updates are switched on once by default (turn them off on the Plugins page). Every update file is checked against GitHub's SHA-256 checksum before it installs.

= Does it remove its data when deleted? =
Only if you turn on "Delete all AI MCP data when the plugin is deleted" in Settings.

== Changelog ==

= 1.3.1 =
* New: upload a backup in AI MCP > Backups. Takes a .sql or .sql.gz database dump (from AI MCP, phpMyAdmin or another backup plugin), a zip holding a .sql, or a files zip.
* New: Scan the backup folder. Files too big to upload can be copied in by FTP and turned into backups. MCP tool backup_scan does the same for an AI.
* Database restore now reads standard mysqldump and phpMyAdmin exports (multi-line statements, no DROP TABLE), keeps this site's address and refuses dumps with a different table prefix.

= 1.3.0 =
* New: Backups module. Database and file backups stored in a private, web-blocked folder: one click, daily or weekly schedule, keep the newest N, downloads and database restore with an automatic safety copy first.
* New: 6 MCP tools (backup_list, backup_create, backup_restore, backup_delete, backup_get_settings, backup_update_settings) so an AI can back up the site before big changes. Restores need confirm "RESTORE".
* SEO: cart, checkout, my account and funnel checkout, upsell, downsell and thank-you steps are now noindex and left out of the sitemap by default. Landing and optin steps stay visible. Switch: SEO > Taxonomies & archives > Special pages.
* Checked for PHP 7.4 to 8.4 compatibility; runs on PHP 8.1 in production.

= 1.2.4 =
* CartFunnel design previews are read-only pictures (no clickable buttons, inputs or links inside), which also fixes tiles spilling their content.

= 1.2.3 =
* New: CartFunnel checkout design gallery. 8 prebuilt checkout and thank-you designs with a live preview and a light/dark switch. Apply one to Store Checkout, create a new Store Checkout or a separate funnel with it.

= 1.2.2 =
* CartFunnel pages take the theme's colors: surfaces, borders and muted text are mixed from the theme text color, so they read right on light, dark and colored sites. Brand color is optional, with contrast-safe button text.

= 1.2.1 =
* New admin design for every AI MCP screen, loaded from a new cache-busted stylesheet.
* CartFunnel steps show the site header and footer by default (Elementor "Full width").
* Polished CartFunnel checkout and thank-you pages.

= 1.2.0 =
* New: CartFunnel module. Sales funnels for WooCommerce with landing, optin, checkout, upsell, downsell and thank-you steps, its own CartFunnel menu and a CartFlows-style funnel editor.
* New: checkout steps with their own products and prices, order bumps, product options, checkout field editor, four layouts and Store Checkout.
* New: upsells and downsells after the order, A/B split tests, analytics per step, optin leads with CSV export and webhooks.
* New: six starter funnels (Elementor-ready), JSON export and import, and import from CartFlows.
* New: 25 MCP tools so an AI can build and tune funnels.

= 1.1.0 =
* New: Modules. Feature packs live in their own folder and switch on or off in AI MCP > Modules. Off modules load no code.
* New: SEO module. Title and description templates with variables, per-page SEO fields, Google preview, keyphrase and readability analysis with scores, Open Graph and X cards, JSON-LD schema graph (Organization or Person, WebSite, WebPage, Article, BreadcrumbList), XML sitemaps, breadcrumbs, redirect manager with automatic slug redirects, 404 monitor, robots.txt rules, llms.txt, site verification, head cleanup, RSS links, bulk editor, site audit and import from Yoast or Rank Math.
* New: 17 MCP tools so an AI can audit and optimize the whole site's SEO and change any SEO setting.
* New: dashboard redesign with a grouped sidebar.

= 1.0.6 =
* Security: MCP and AI Agent tool results mask API keys, tokens and passwords, and masked values can never be written back as a setting.

= 1.0.5 =
* Automatic updates from the official GitHub releases are back, checksum-verified.

= 1.0.4 =
* Fixed: switching WooCommerce features on or off failed on WooCommerce 11.

= 1.0.3 =
* All admin output is escaped late with wp_kses().
* Cleaner IP allow list checks.

= 1.0.2 =
* Automatic updates from GitHub releases, checksum-verified, plus self-update tools for MCP apps and the AI Agent.

= 1.0.1 =
* AI can now turn Elementor MCP on or off (it is a site setting, not an experiment, so it was missing from the Elementor features list).
* New tools: wc_list_features and wc_set_feature for WooCommerce features such as MCP integration.

= 1.0.0 =
* First public release.
