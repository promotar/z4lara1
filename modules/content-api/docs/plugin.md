# Content API plugin

Version: 1.1.2

Content API is a standalone z4lava plugin that exposes a secure, token-authenticated REST API for the Blog and Store modules without changing core files, pages or existing module code.

## What it manages

- **Posts (`posts`)**: create, update, delete (trash), restore, force delete, list, search, export JSON/CSV, upload/delete media (images, PDF, TXT).
- **Products (`products`)**: create, update, archive/delete, restore, list, search, export JSON/CSV, upload/delete images for catalog products.
- **Categories (`categories`)**: create, update, list/search, archive/delete, restore Store product categories with translations, parent hierarchy, image, ordering and SEO fields.
- **Brands (`brands`)**: create, update, list/search, archive/delete, restore Store brands with logo, ordering and product associations.

## Installation and activation

1. The plugin lives in `modules/content-api` (only this folder is required).
2. It has no required plugin dependencies: `blog` and `store` are optional integrations. The plugin installs and activates standalone, and registers blog/store resources automatically when those plugins are active.
3. Install and activate it from the z4lava plugin manager (or the platform's plugin lifecycle tools).
4. Open **Admin → System → Content API** (`/admin/plugins/content-api`) to configure and enable the API.
5. The API is **disabled by default**. Enable it, then create a scoped token. The token is shown once.

## Runtime configuration

All settings are in the plugin admin page:

- Enable/disable the API globally.
- Enable/disable individual resources (posts/products).
- Upload size limit in KB (default 10240; product images also respect the Store 15 MB limit).
- Rate limit per token per minute (default 120).
- Audit logging of writes and failures.
- Token creation, scoping, expiry, revocation and deletion.

## URLs

- API base: `{BASE_URL}/api/v1/content` (dynamic from the site URL settings)
- Discovery: `GET /api/v1/content`
- OpenAPI: `GET /api/v1/content/openapi.json`
- Admin: `{BASE_URL}/admin/plugins/content-api`

All API requests require `Authorization: Bearer <token>` and an enabled API.

## Security summary

- API tokens are random 256-bit values, stored hashed with SHA-256; only a short prefix is stored for display.
- Tokens are scoped (`<resource>:read`, `<resource>:write`, `<resource>:media`, or `*`) and optionally expire.
- API routes accept only API tokens; admin cookies/sessions are not accepted for API calls.
- Uploads are limited to images, PDF and TXT for posts, and JPG/JPEG/PNG/WebP images for products. The plugin validates extension, server-detected MIME, image dimensions, PDF header, and text encoding; SVG, HTML, PHP and executable files are rejected.
- Stored post media gets randomized filenames under `storage/app/public/media/content-api/posts`; deleting media also deletes the plugin-owned file when no longer referenced.
- Product images uploaded through the API are stored by the Store media service; when removed and not referenced by another product, the plugin deletes the unreferenced binary and asset record as well.
- HTML content is sanitized with a DOM allow-list; scripts, event handlers, iframes, forms, styles and dangerous URL schemes are removed.
- Every write and every failed request is optionally audited without storing request bodies or tokens.
- The API is rate limited per token and fails closed with HTTP 503 when disabled.

## Docs

- [API reference](API.md)
- [Extending the API](EXTENDING.md)
- [OpenAPI 3.0 specification](openapi.json)
