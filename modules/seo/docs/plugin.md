# SEO Plugin

Essential SEO management for the platform.

## Sections

- Dashboard: indexable content, active redirects, open issues and sitemap status.
- Settings: website information, titles/indexing defaults, social sharing and organization information.
- Sitemap: enable/disable, URL limit, image options and per-content-type inclusion.
- Redirects: 301, 302 and 410 rules with enable/disable controls.
- SEO Audit: content records missing SEO metadata, noindex records, missing URLs, 404s and indexable content absent from the sitemap.
- Header Snippets: add multiple raw head snippets (verification meta tags, Google Tag, Meta Pixel, analytics or any custom head code), enable/disable them, order them, and target all pages by default or selected dynamic pages (content records, routes/page types and URL paths).

## Default value resolution

Each SEO value is resolved in this order:

1. The custom value on the content record.
2. The configured global default.
3. The platform/Core fallback.

Defaults are resolved at render time and are not copied into every content row.

## Core integration

- Registers the global `SeoPluginContributor` at priority `100`.
- Uses the Core `SeoData` pipeline and head renderer.
- Provides sitemap and robots providers while active.
- Registers redirect middleware globally while active.
- Inactive modules are excluded from content-type settings, audits and sitemap entries.

## Sitemap

The sitemap respects the global enabled setting, the per-content-type switches,
the current indexability policy, redirects, locale URL strategy and configured
URL limit.

## Audit

The audit is content-focused and intentionally limited to practical checks. It
does not perform keyword research, backlink analysis, rankings, AI scoring or
external SEO integrations.

## Lifecycle and data

- Deactivate keeps SEO data.
- Uninstall archives SEO data for the retention window.
- Purge permanently removes module SEO settings, metadata and redirects only
  after explicit confirmation.


## Header snippets

Header snippets are printed raw inside `<head>` on public HTML pages through the existing unified head writer. Admin and installer routes are never touched.

- Multiple snippets can be active at once; they are printed in `sort_order` then `id` order.
- Scope is either **All pages** (default) or **Selected pages only**.
- Page picker is fully dynamic and works on any site/plugin set:
  - Active SEO content providers' records (pages, posts, products, categories, brands and any future provider).
  - Named public routes/page types discovered from the current application routes (for example all product pages, all category pages, a future plugin route).
  - Public URL paths from the platform URL registry (`client_urls`) and manual path patterns such as `/shop/*`.
- Content targets match by resolved content type/id, original URL registry record or normalized request path, so imported/legacy 200 URLs and localized pages are covered.
- Codes are stored only in the site's own database and managed by users with `seo.settings`; no external service or fixed domain is embedded.
