# Visitor Analytics plugin

Version: 1.3.1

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
- Permission: `analytics.manage`
- Features: period filter (7/30/90/365 days or custom dates), page-type filter, channel breakdown, daily trend, top pages, referrers, search engines, countries/regions, devices, recent visits, CSV export, tracking/geo settings.

## Settings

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

- Install/activate from the z4lava plugin manager after copying only `modules/analytics`.
- Deactivation keeps collected statistics (`data_policy.keep_data_on_deactivate = true`).
- Uninstall drops only plugin-owned tables: `analytics_pageviews`, `analytics_settings`, `analytics_geo_cache`, `analytics_visitors`.
- No storage files or core files are owned by this plugin.

## Extension

See [EXTENDING.md](EXTENDING.md).
