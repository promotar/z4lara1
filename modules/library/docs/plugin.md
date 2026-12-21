# Library plugin

A self-contained bilingual archive for books (diplomas), chapters and lessons,
with paginated HTML reading, Arabic/English search and a token-protected
ingestion API. It does not modify the platform core or any other plugin.

- Slug: `library`
- Provider: `Modules\Library\LibraryServiceProvider`
- Namespace: `Modules\Library`
- Platform: `>=3.4.4 <4.0.0`

## Install

1. Upload the module ZIP from **Admin → Plugins & Extensions** and install it.
2. Activate the plugin and grant the `library.manage` permission to the staff
   role that should manage the archive.
3. Open **Admin → Content → Library** (the settings page).

## Settings (one page)

The Library page contains all settings:

- **API**: enable/disable, generate/rotate/disable the `X-Library-Key`, and
  "Require the key for reading and search" (enable when you start selling).
- **Content**: default status (draft/published/archived), auto-publish on ingest,
  words per page (default 300).
- **Display**: books per page, show summaries.
- **Search**: results per page, minimum query length, prefix and near toggles,
  near distance.
- **Maintenance**: rebuild the search index and view counts.

No code editing is required; the page uses the plugin language files only.

## Content model

```
Book (diploma) -> Chapter -> Lesson -> reader pages
```

- The book stores the base language (the site default language at creation).
- Chapters and lessons inherit the book base language.
- Each entity can have translations (`ar`, `en`) supplied through the API.
- Lesson content is HTML and is sanitized on write and on display.
- Reader pages are generated from the sanitized HTML in ~300-word pages, cut at
  block boundaries; they are stored per locale.

Content can be created/edited in the admin (base language) and in bulk through
the API (including translations). The AI model should use the API, not the
database directly.

## Install / update / uninstall and data safety

The platform runs this module's migrations on install and on every update:

- **Install**: creates the plugin tables and the default settings row.
- **Update**: only new migrations are applied. Migrations are additive (new
  tables/columns); existing content is never dropped or overwritten. The AI/API
  upserts keep ids and reader pages consistent.
- **Deactivate**: keeps all data (`data_policy.keep_data_on_deactivate = true`).
- **Uninstall/purge**: the platform drops the tables declared in
  `uninstall.tables` and removes the `library` storage path **only after an
  explicit purge**. A normal deactivate/uninstall without purge keeps the data.
- **Search index/pages** are derived data and can always be rebuilt with
  `php artisan library:reindex` (no content loss).

Declared tables:
`library_settings`, `library_books`, `library_book_translations`,
`library_chapters`, `library_chapter_translations`, `library_lessons`,
`library_lesson_translations`, `library_lesson_pages`, `library_media`,
`library_search_terms`, `library_ai_configs`, `library_ingest_settings`,
`library_ingest_jobs`, `library_chunks`, `library_lesson_meta`,
`library_course_links`.

## Transcript ingestion (webhook)

`POST /api/library/webhook/transcript` receives a transcribed video (see
[webhook.md](webhook.md)) and runs: correction → academic rewrite → analysis and
archiving (book by channel/diploma, chapter by axis) → publish → semantic index.

- Idempotent by `video.uuid` (lesson slug `v-<uuid>`).
- Processing runs in the background via `php artisan library:ingest`.
- Admin → Library → Ingestion holds the per-stage model settings (Base URL,
  API key, model, temperature, tokens, timeout), the fallback book, the publish
  status and the pgvector bridge settings.
- Because the platform PHP image has no `pdo_pgsql`, pgvector is reached through
  `tools/vector-bridge` (see its README). Chunks are always stored in MySQL, so
  content is never lost if the bridge is offline; `php artisan library:index`
  re-embeds them later.

## Languages

- UI text lives in `resources/lang/{ar,en}/{admin,front,api}.php`.
- Menu labels live in `lang/menus.json` (Arabic labels for the admin and public
  menus).
- Views use `__('library::admin.*')`, `__('library::front.*')` and
  `__('library::api.*')`; there is no hardcoded UI text in the plugin views.
- The public pages follow the platform language switcher (`PlatformLocale`);
  missing translations fall back to the book base language.
- Search supports Arabic and English normalization (diacritics, alef/ya/ta
  variants) and searches one language or both (`locale=all`).

## Search

Token-position search supports:

- `any` (any word), `all` (all words), `phrase` (consecutive words),
  `near` (within N words), `prefix` (word prefix), `exact` (exact phrase).
- Filters by book, chapter, lesson and locale.
- Fields: titles, content and image alt/caption/filename.
- Highlighted snippets and image results.

## API

See [api.md](api.md) for the ingestion and query usage.

## Commands

```
php artisan library:reindex
php artisan library:reindex --book=art-therapy

# Report titles stored as "????" because a client sent a non-UTF-8 payload
php artisan library:audit-encoding
# Repair them with an explicit title (and rebuild pages/search)
php artisan library:audit-encoding --apply --scope=chapters --title="المحتوى"

# Transcript ingestion and semantic index
php artisan library:ingest --job=<id>
php artisan library:ingest --limit=10
php artisan library:index --missing
php artisan library:rearchive
php artisan library:normalize-order
```

The ingestion API rejects titles that arrive as question marks and returns a
`422` with `text_encoding_invalid`, so a broken client encoding is reported
instead of stored.

## Hooks (for other plugins)

The plugin fires platform hooks (prefix `plugin.library.`):

- `book.updated`, `book.published`, `lesson.updated`, `search.reindexed`.
