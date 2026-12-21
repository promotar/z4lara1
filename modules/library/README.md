# Library

A self-contained bilingual archive for books (diplomas), chapters and lessons.

- Public archive with covers, table of contents and a paginated HTML reader.
- Arabic and English content with the platform translation pattern.
- Token-protected ingestion API and public read/search API.
- Full-text search (any/all/phrase/near/prefix/exact) over titles, content and images.
- One settings page: API key, reading mode, pagination, search options, reindex.
- Transcript webhook: correction, academic rewrite, archiving by diploma/channel,
  publishing and semantic indexing (pgvector via `tools/vector-bridge`).
- Per-stage model settings (Base URL, key, model, temperature, tokens, timeout).

Slug: `library`
Provider: `Modules\Library\LibraryServiceProvider`

Documentation:
- `docs/plugin.md` — install, settings, data lifecycle and languages.
- `docs/api.md` — ingestion and query API usage.
- `docs/webhook.md` — transcript webhook, pipeline and archiving metadata.
- `tools/vector-bridge/README.md` — pgvector bridge setup.
