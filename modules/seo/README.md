# SEO & Visitor Analytics — z4lava plugin

One standalone plugin (`modules/seo`, slug `seo`) combining the former **SEO** and **Visitor Analytics** plugins. All functions, pages, settings, tables and permissions are preserved inside this single plugin and remain dynamic for any domain, server, port or client.

## Admin navigation

One sidebar menu (**SEO & Analytics**) with three submenus: **SEO**, **Analytics**, **Google Business**.

## Admin pages

- **SEO Center**: `{BASE_URL}/admin/plugins/seo` — one tabbed professional panel for all SEO features:
  - Overview (indexable content, active redirects, open issues, sitemap status, quick access)
  - General settings (website info, titles/indexing, social sharing, organization, search verification, import/export)
  - Modules (per-module and per-language SEO templates)
  - Sitemap (settings, generation, validation, chunks)
  - Schema Templates (CRUD + JSON-LD preview)
  - Redirects (301/302/410 rules, toggle/edit/delete)
  - Header Snippets (raw head code with dynamic page targeting)
  - SEO Audit (run, filter, resolve issues, recent runs)
- **Visitor Analytics**: `{BASE_URL}/admin/plugins/analytics` — first-party traffic dashboard, chart, channels, geo, devices, CSV export and tracking settings.
- **Google Business**: `{BASE_URL}/admin/plugins/analytics/google-business` — OAuth connection, multi-location linking, manual publish for posts/products, automatic new-article publishing and publication log.
- **Google Business setup guide**: `{BASE_URL}/admin/plugins/analytics/google-business/guide` — bilingual step-by-step guide with demo-data screenshots taken from the plugin pages.
- Legacy SEO page URLs (`/settings`, `/modules`, `/sitemap`, `/redirects`, `/audit`, `/schemas`, `/header-snippets`) redirect to the matching SEO Center tab.

## Permissions

- SEO: `seo.view`, `seo.settings`, `seo.sitemap`, `seo.redirects`, `seo.audit`
- Analytics: `analytics.manage` plus existing `route.admin.plugins.analytics.*` route permissions

## Google Business multi-location publishing

- Link multiple locations (from the same Google Business account or any loaded account) via the locations picker or manual account/location IDs.
- Enable, disable or remove linked locations at any time; only **active linked locations** receive posts.
- Manual publish sends one local post per active location with title, summary, cover image and a Learn more link, then logs a separate row per location.
- Auto-publish of new articles sends to every active linked location once when the article is first published; editing an already-published article does not republish automatically.
- Partial failures are recorded per location without blocking the successful locations or blog saving.

## Data tables

- SEO tables: `seo_*`
- Analytics tables: `analytics_pageviews`, `analytics_visitors`, `analytics_settings`, `analytics_geo_cache`, `analytics_gbp_settings`, `analytics_gbp_locations`, `analytics_gbp_publications`

## Installation

1. Copy only the `seo` folder into `modules/`.
2. Install/activate from the plugin manager (or upgrade the existing `seo` plugin; remove any old separate `analytics` plugin record/folder when migrating from the split plugins).
3. Existing `seo_*` and `analytics_*` tables/settings are reused; migrations are idempotent and include analytics tables for fresh installs.

## Docs

See [`docs/plugin.md`](docs/plugin.md).
