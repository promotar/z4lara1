# Visitor Analytics plugin

Version: 1.4.2

Visitor Analytics is a standalone, first-party z4lava plugin that records public page views and presents a responsive admin dashboard. It does not modify core files, pages, themes or other plugins, and it loads no external tracking scripts.

## What is tracked

Every public `GET` HTML page returning HTTP 200 is tracked automatically, including:

- Products (all Store product routes and original `/shop/...` URLs)
- Articles/posts, blog pages, categories and tags
- Store categories, brands and shop pages
- Home page, platform pages, and any future public page added by another plugin
- Landing/referrer pages, UTM-tagged campaigns

Non-page requests are excluded automatically: admin panel, APIs, account/profile pages, auth pages, cart/checkout, feeds, sitemaps, assets, quick-view fragments, writer/seller dashboards, bots and AJAX/JSON requests. The exclusion list is in `config/analytics.php` (`exclude_paths`) and can be adjusted without core edits.

## Metrics and dimensions

- **Total page views**
- **Unique visitors** (random first-party visitor cookie, stored only as SHA-256 hash)
- **New vs returning visitors**: first-time visitors vs visitors who had visited before; new/returning sessions and page views are also separated. A lightweight `analytics_visitors` table stores first/last seen and visit counts per hashed visitor.
- **Visits/sessions** (Laravel session identifier hash)
- **Traffic channels**: Direct, Organic search, Referral/campaigns
  - Search engines are classified from the external referrer host or UTM tags.
  - Internal navigation inherits the landing visit channel and is not counted as referral.
  - Direct visits have no external referrer/UTM source.
- **Top pages** by path, title and page type
- **Top referrers** (external websites and campaigns) and **search engines**
- **Countries, regions and cities** when geo data is available
- **Devices, browsers and operating systems**
- **Recent visits** timeline (last 30 rows for the selected filter)
- **CSV export** of the filtered visit records (without raw IPs or personal data)
- **Interactive curved traffic chart at the top of the dashboard** with one colored curved line per selected metric (page views, visitors, sessions, new/returning visitors, direct/organic/referral visits) and instant metric toggles.
- **Custom date range up to 2 years** and selectable chart interval: hourly (up to 90-day ranges), daily, weekly or monthly grouping.
- **Google Business Profile publishing** in a separate admin page:
  - OAuth 2.0 connection to Google using the client ID/secret configured in the admin page (the redirect URI is generated dynamically from the current site URL).
  - Encrypted storage of client secret, access token and refresh token in `analytics_gbp_settings`; automatic token refresh.
  - Load Google Business accounts and locations into selectors, or paste account/location IDs manually.
  - Manual **Publish to Google Business** button for every published blog post and store product. The post is created as a standard Google local post (`STANDARD`) with the content title/excerpt, a `LEARN_MORE` action pointing to the canonical public URL and the featured/cover image when available. The summary is plain text trimmed to Google's 1500-character limit.
  - Optional **Auto-publish new articles** option: when a new blog article is first published (created as published or draft/scheduled changed to published), it is published automatically once after the admin response finishes. Editing an already-published article does not publish it again.
  - Idempotency check prevents duplicate automatic publications; manual publish can intentionally publish again.
  - Publication log in `analytics_gbp_publications` with published/failed status, trigger (manual/automatic), Google post name and error message. Failures never block blog publishing.
  - Disconnect clears stored tokens and selected location while keeping the client credentials.
  - Dedicated setup guide page at `{BASE_URL}/admin/plugins/analytics/google-business/guide` (linked from the Google Business page) with detailed Arabic/English steps, a copy button for the dynamic OAuth Redirect URI, Google Cloud console links, troubleshooting table and screenshots taken from the plugin pages. Screenshots live inside the plugin at `resources/assets/images/gbp-guide/`, use generic demo data only (Demo Business, Demo Showroom, example.com URLs and demo content) with no real business information, and are served through the authenticated plugin route `admin.plugins.analytics.gbp.guide.image`.

## Google Business Profile setup

1. In Google Cloud, enable the Google Business Profile APIs (My Business Account Management API, My Business Business Information API and the local posts API used by Google Business Profile) and request access to the Business Profile APIs if your project requires it.
2. Create an OAuth 2.0 Web application client and open `{BASE_URL}/admin/plugins/analytics/google-business`.
3. Copy the **OAuth Redirect URI** shown on the page into the Google OAuth client's authorized redirect URIs.
4. Save the Client ID and Client Secret, click **Connect Google account**, approve access, then click **Load accounts** and **Load locations** (or type the IDs manually) and save.
5. Enable **Enable Google Business publishing** and **Auto-publish new articles** as needed.

Google API endpoints live in `config/analytics.php` (`gbp` section), and tokens/secrets are encrypted with the application key. No customer domain, port or IP is hard-coded; the OAuth redirect URI and all public content links are generated from the current application URL.

## Geo detection (country/region)

The plugin supports three optional layers, all dynamic and configurable in the admin page:

1. **Edge/CDN headers** (enabled by default): Cloudflare (`CF-IPCountry`, `CF-Region`, `CF-Region-Code`), CloudFront (`CloudFront-Viewer-Country*`), Vercel (`X-Vercel-IP-Country*`), Google App Engine (`X-AppEngine-Country*`), and generic proxy headers (`X-Geo-Country`, `X-Geo-Region`, `X-Geo-City`). No lookup request is made when these headers exist.
2. **Optional local MaxMind GeoLite2/GeoIP2 `.mmdb`** path when the `GeoIp2\Database\Reader` PHP class is available (for example after installing `geoip2/geoip2`). Path is configured in settings.
3. **Optional HTTP geolocation endpoint template** you configure, containing `{ip}`. The URL is stored in the plugin settings and is never hard-coded. Results are cached per hashed IP in `analytics_geo_cache`; failures are negative-cached briefly so page speed is not affected.

Local/private IP addresses are never sent to any lookup service.

## Privacy

- No raw IP address is stored: only an HMAC-SHA-256 hash using the application key.
- Visitor identifier is a random UUID cookie (`z4_analytics_vid`, HttpOnly, SameSite=Lax, Secure on HTTPS) stored only as a SHA-256 hash.
- Query strings are not stored; only UTM campaign fields (`utm_source`, `utm_medium`, `utm_campaign`) are extracted.
- No external JavaScript, pixel or third-party request is loaded.
- Optional Do Not Track / Global Privacy Control support in settings.
- Staff/admin users are never tracked.

## Admin page

- URL: `{BASE_URL}/admin/plugins/analytics` (dynamic from the current site URL)
- Google Business page: `{BASE_URL}/admin/plugins/analytics/google-business`
- Google Business setup guide: `{BASE_URL}/admin/plugins/analytics/google-business/guide`
- Permission: `analytics.manage`
- Features: period filter (7/30/90/365 days or custom dates), page-type filter, channel breakdown, daily trend, top pages, referrers, search engines, countries/regions, devices, recent visits, CSV export, tracking/geo settings.

## Settings

- Google Business Profile: enabled, auto-publish new articles, OAuth client ID/secret, account/location, connection/disconnection and language code derived from the site default locale.

- Enable/disable tracking
- Track signed-in customers/members (never staff/admin)
- Exclude bots/crawlers
- Respect DNT/GPC
- Country/region detection on/off
- Trust CDN/proxy geo headers
- Optional geo endpoint template (`{ip}` placeholder)
- Geo lookup timeout
- Optional local `.mmdb` path
- Retention period in days (`0` = forever) with daily `analytics:prune` schedule and manual command
- Default dashboard period

## Multi-server / multi-domain / multi-client

- No IP address, domain, port, site URL or customer name is hard-coded in code, assets or docs.
- Every tracking request uses the current request host/path/scheme; every admin link and export URL is generated from the current application URL/routes.
- Works on any domain, subdomain, port or server without configuration changes.
- Tables are created inside the current installation database; each client/installation has its own isolated data.

## Installation and uninstallation

- Install/activate the unified `seo` plugin from the z4lava plugin manager (Analytics is integrated into it).
- Deactivation keeps collected statistics (`data_policy.keep_data_on_deactivate = true`).
- Uninstall drops only plugin-owned tables: `analytics_gbp_publications`, `analytics_gbp_settings`, `analytics_pageviews`, `analytics_settings`, `analytics_geo_cache`, `analytics_visitors`.
- No storage files or core files are owned by this plugin.

## Extension

See [EXTENDING.md](EXTENDING.md).
