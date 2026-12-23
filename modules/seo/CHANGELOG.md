# SEO Changelog

## 3.0.3 - 2026-12-22

- Visitor Analytics: moved the date/period filter bar to the top of the page before the chart and all readings.
- Date filter now auto-submits when changing period/interval/page type/dates (choosing a preset clears custom dates), applies to the chart and all period-based readings, and preserves selected chart metrics.

## 3.0.2 - 2026-12-22

- Cleaned unnecessary explanatory copy from SEO Center (header subtitle, card descriptions, field help texts and module field help notes) while keeping all fields, actions and data unchanged.

## 3.0.1 - 2026-12-22

- Simplified sidebar navigation to one menu (SEO & Analytics) with three submenus: SEO, Analytics, Google Business.
- Removed cross-page shortcut buttons from page headers, overview quick-access buttons, analytics-to-Google-Business button, and extra guide buttons; pages remain unchanged and are reached from the sidebar. SEO tabs remain as-is.

## 3.0.0 - 2026-12-22

- Merged SEO and Visitor Analytics into one plugin (`seo`, provider `Modules\Seo\SeoServiceProvider`) preserving `/admin/plugins/seo/*` and `/admin/plugins/analytics/*` URLs, route names, permissions, data tables and settings.
- Rebuilt SEO admin as a single tabbed **SEO Center** panel (Overview, General, Modules, Sitemap, Schemas, Redirects, Header Snippets, Audit); old index URLs redirect to the matching tab.
- Fixed Schema Template edit route to accept PATCH (HTTP 405 before), wired JSON settings export/import, exposed Google/Bing verification meta fields and applied `description_template` to effective meta descriptions and previews.
- Added multi-location Google Business publishing: linked locations table, picker/link/manual add, active/inactive/remove controls, per-location publication log, partial-failure handling and auto-publish to all active linked locations.
- Updated Google Business setup guide text and demo screenshots for multi-location flow.

## 2.5.0 - 2026-12-22

- Added Header Snippets management under SEO with multiple snippets, enable/disable, ordering, raw `<head>` output and dynamic page targeting (all pages, content records, named routes/page types and URL paths).
- Added dynamic target search across active SEO content providers and public routes; no hard-coded page list.
- New plugin-owned table `seo_header_snippets` and admin menu item.

## 2.2.1 - 2026-11-18

- Added taxonomy sitemaps: blog categories (`category-sitemap.xml`), blog tags (`post_tag-sitemap.xml`), store categories (`product_category-sitemap.xml`) and brands (`product_brand-sitemap.xml`).
- Sitemap files now use standard Yoast-style names: `post-sitemap.xml`, `page-sitemap.xml`, `artwork-sitemap.xml`, `course-sitemap.xml`, `product-sitemap.xml`, `other-sitemap.xml`.
## 2.2.0 - 2026-11-18

- Sitemap index now exposes one sitemap per content type (`/sitemap-page.xml`, `/sitemap-blog_post.xml`, `/sitemap-lms_course.xml`, `/sitemap-store_product.xml`, `/sitemap-exhibition_artwork.xml`, `/sitemap-other.xml`).
- Chunks store their content type + page index so each section is paginated independently.
- New migration adds `content_type` and `page_index` to `seo_sitemap_chunks`.
## 2.1.2 - 2026-11-18

- Declare `seo_audit_runs` in `uninstall.tables` so the package passes plugin ownership validation.

## 2.1.1 - 2026-11-15

- Audit runs execute immediately from the admin panel (no queue worker required) and results appear without waiting.
- Every audit run is stored in `seo_audit_runs` (URLs, records, errors, warnings, duration, status) and the audit screen lists the last five runs.
- Each run records the exact checked URLs with their HTTP status, expandable under the run row.
- Sitemap generation keeps only the most recent runs (`seo.sitemap.keep_runs`, default 20) and deletes chunks of pruned runs.
- Sitemap chunk numbering starts at 1 (`/sitemap/1.xml`) and the hint text explains it.
- Sitemap `lastmod` values are normalised to W3C Datetime (ISO 8601).
- Arabic and English UI strings for the audit log.
