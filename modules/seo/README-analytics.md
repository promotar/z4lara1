# Visitor Analytics — z4lava plugin

First-party visitor analytics integrated into the SEO & Visitor Analytics plugin for z4lava. Tracks every public page (products, articles, categories, brands, pages and future public pages) with direct/organic/referral channel classification, referrers, countries/regions, devices, sessions and unique visitors.

- Plugin folder: `modules/seo` (Analytics is part of the unified SEO & Visitor Analytics plugin)
- Admin dashboard: `{BASE_URL}/admin/plugins/analytics`
- Google Business Profile page: `{BASE_URL}/admin/plugins/analytics/google-business`
- Google Business step-by-step setup guide: `{BASE_URL}/admin/plugins/analytics/google-business/guide`
- Permission: `analytics.manage`
- No core modifications, no external tracking scripts, no third-party JavaScript, no raw IP storage
- Fully dynamic for any domain, server, port or client: nothing is hard-coded

## Features

- Interactive multi-metric curved traffic chart at the top of the dashboard (colored line per metric, instant selection toggles)
- Custom date range up to 2 years with hourly, daily, weekly or monthly chart grouping
- Google Business Profile publishing: connect with OAuth, pick the business account/location, publish blog posts and products manually with title, summary, image and link, or auto-publish each new article once when it is first published
- Publication log for manual and automatic posts with status and error details
- Built-in step-by-step Google Business setup guide (Arabic/English) with demo-data screenshots taken from the plugin pages and a one-click copy button for the dynamic OAuth Redirect URI

- Page views, unique visitors, sessions/visits
- New vs returning visitors (plus new/returning sessions and page views)
- Direct vs Organic search vs Referral/campaign channels
- Top pages with titles and page types
- Top referrers and search engines
- Countries, regions and cities (CDN headers, optional local `.mmdb`, optional configured lookup endpoint)
- Devices, browsers, operating systems
- Recent visits table and CSV export
- 7/30/90/365-day and custom period filters + page type filter
- Responsive RTL/LTR admin dashboard with Arabic and English translations
- Settings: enable/disable tracking, authenticated visitors, bot exclusion, DNT/GPC, geo options, retention days, default period
- Daily `analytics:prune` retention command

## Installation

1. Copy `analytics` into the installation's `modules/` directory.
2. Install and activate it from the z4lava plugin manager.
3. Open **Admin → Analytics → Visitor Analytics** (`/admin/plugins/analytics`).
4. Tracking starts automatically for public HTML pages. Adjust settings as needed.

Deactivation keeps data. Uninstall drops only the plugin's own tables (`analytics_pageviews`, `analytics_settings`, `analytics_geo_cache`, `analytics_visitors`, `analytics_gbp_settings`, `analytics_gbp_publications`).

## Privacy

The plugin stores no raw IP addresses (only an HMAC hash), no full query strings (UTM fields are extracted separately), and no personal data. Visitor identification uses a random first-party cookie stored only as a hash. Staff/admin users are skipped. See [`docs/plugin.md`](docs/plugin.md) for full details.

## Extension

See [`docs/EXTENDING.md`](docs/EXTENDING.md).
