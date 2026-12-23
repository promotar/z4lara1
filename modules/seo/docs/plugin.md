# SEO & Visitor Analytics plugin

Version: 3.0.3

A single standalone z4lava plugin that combines SEO management and first-party visitor analytics (including Google Business Profile publishing). It modifies no core files and works on any domain, server, port or client.

## SEO Center

The SEO admin is consolidated into one professional tabbed page at `{BASE_URL}/admin/plugins/seo` (`admin.plugins.seo.dashboard`). Every effective setting and feature is preserved:

1. **Overview** — indexable content count, active redirects, open audit issues, sitemap status, issue summary and quick links.
2. **General** — website name, site URL, default description, default social image, title template, description template, robots disallow paths, robots behavior, canonical behavior, Open Graph/social defaults, Organization schema data, Google/Bing verification meta values, plus JSON export/import tools.
3. **Modules** — per-module, per-language templates for SEO title, meta description, focus keyword, robots, canonical, previews and image SEO fields.
4. **Sitemap** — enable/disable, max URLs, image options, attachment exclusion, per-content-type inclusion, Generate Now, Validate, chunk list and public sitemap links.
5. **Schema Templates** — CRUD for JSON-LD templates with validation/preview, priority, route/module targeting and active toggle. (Update route accepts both PUT and PATCH so the edit form works.)
6. **Redirects** — CRUD and enable/disable for 301/302/307/308/410 redirects with query handling, priority, loop/duplicate checks.
7. **Header Snippets** — multiple raw head snippets with ordering, enable/disable, all-pages or dynamic page targeting.
8. **Audit** — runs content-level checks and sitemap HTTP checks, stores runs, filters issues and resolves them.

Old standalone SEO URLs redirect to the matching tab. Create/edit form pages and content meta box/media endpoints remain available.

### Effective SEO settings audit

- Effective and kept: `site_name`, `site_url`, `default_description`, `default_og_image`, `title_template`, `description_template` (now applied to meta descriptions including previews), `robots_disallow`, `robots_behavior` (also persists `robots.index/follow`), `canonical_behavior`, `og_enabled`, `social_title`, `social_description`, `social_image`, organization name/logo/url/email/phone, plus `google_verification` and `bing_verification` (now exposed in the panel and output as meta tags).
- Legacy `title_suffix` remains only as a fallback when `title_template` is empty; sitemap `changefreq`/`priority` legacy defaults are not exposed because the sitemap renderer derives per-URL values from content entries.
- Settings export/import controller methods are now wired to routes and buttons instead of being unreachable.
- All SEO features are guarded by `seo.view`, `seo.settings`, `seo.sitemap`, `seo.redirects` and `seo.audit`.

## Visitor Analytics

- Every public HTML page is tracked; admin/API/auth/cart/bot traffic is excluded.
- Metrics: page views, unique visitors, sessions, new vs returning visitors/sessions/page views, channels (direct/organic/referral), referrers, search engines, countries/regions, devices/browsers/OS, recent visits and CSV export.
- Interactive multi-metric curved SVG traffic chart, date range up to 2 years, hourly/daily/weekly/monthly intervals.
- Settings: tracking toggle, authenticated tracking, bot exclusion, DNT, geo detection options, retention days, default period.
- Commands/schedule: `analytics:prune` daily at 03:15.

## Google Business Profile publishing

- OAuth 2.0 connection with encrypted client secret/tokens; redirect URI generated from the current site URL.
- Link **multiple locations** (`analytics_gbp_locations`). Active linked locations receive publishes; inactive locations are skipped.
- Manual publish for published blog posts and store products; auto-publish for new articles when first published (created published or changed to published); duplicate automatic publishing is prevented; edits of published articles do not republish.
- Each location receives a `STANDARD` local post containing title, plain-text summary (max 1500 chars), cover/featured image when available and a `LEARN_MORE` link to the public content URL.
- `analytics_gbp_publications` stores one row per location attempt with status, trigger, Google post name and error. Failures never block blog saving.
- Setup guide at `{BASE_URL}/admin/plugins/analytics/google-business/guide` (Arabic/English) with dynamic OAuth redirect URI copy button, Google Cloud links, troubleshooting table and four demo-data screenshots stored in `resources/assets/images/gbp-guide/`.

## Privacy

- No raw IP storage (HMAC-SHA-256 hash only), random visitor cookie stored as hash, no external tracking JavaScript.
- Google tokens and client secret are encrypted with the application key; secrets are never printed back in the admin UI.

## Uninstall

Uninstall removes only this plugin's own tables: `analytics_*` and `seo_*` tables declared in `module.json` `uninstall.tables`; no core tables are dropped.
