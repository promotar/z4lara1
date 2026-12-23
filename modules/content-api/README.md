# Content API — z4lava plugin

A secure, standalone REST API plugin for publishing and managing **Blog posts**, **Store products**, **Store categories** and **Store brands** (with media, exports, tokens, scopes, rate limits and audit logging). No core files or existing pages are modified.

- Plugin folder: `modules/content-api` (only this folder is shipped).
- Admin settings: **Admin → System → Content API** (`/admin/plugins/content-api`).
- API base: `{APP_URL}/api/v1/content`.
- API is **disabled by default**; enable it and create a scoped token in the admin page.
- Supports creating and editing posts, products, categories and brands (plus archive/restore and exports for posts/products).
- Documentation: [`docs/API.md`](docs/API.md), [`docs/EXTENDING.md`](docs/EXTENDING.md), [`docs/openapi.json`](docs/openapi.json).

## Quick example

```bash
# 1) Enable the API and create a token in Admin → System → Content API.
# 2) Set BASE_URL from your site settings/domain and use the token shown once:
export BASE_URL="${BASE_URL:?Set BASE_URL to your site origin from the site settings}"
export TOKEN="z4ca_..."

curl -H "Authorization: Bearer $TOKEN" \
  "$BASE_URL/api/v1/content/posts"

curl -H "Authorization: Bearer $TOKEN" \
  "$BASE_URL/api/v1/content/products?per_page=10"
```

## Requirements

- z4lava platform `>=3.4.4 <4.0.0`
- Optional integrations: `blog` and `store` plugins. The Content API installs and activates standalone; blog and store resources are exposed automatically when their plugins are active.

## Security highlights

- SHA-256 hashed API tokens with scopes and optional expiry.
- Only allowed uploads: post media = JPG/JPEG/PNG/GIF/WebP/PDF/TXT; product images = JPG/JPEG/PNG/WebP (max 15 MB).
- Server-side MIME, extension, image, PDF and text validation; no SVG/HTML/PHP/executable uploads.
- Server-side HTML sanitization (scripts, event handlers, iframes and forms removed).
- Per-token rate limiting; global or per-resource disable switch; audit log for writes and failures.

Full details are in [`docs/API.md`](docs/API.md).
