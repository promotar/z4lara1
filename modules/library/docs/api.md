# Library API

Base URL: `https://<your-site>/api/library`

The ingestion endpoints require the `X-Library-Key` header. Read and search
endpoints are public unless "Require the key for reading and search" is enabled
in the Library settings.

Send `Content-Type: application/json` and `Accept: application/json` for JSON
endpoints. Image endpoints use `multipart/form-data`.

**Encoding:** the request body must be UTF-8. Arabic text sent from a terminal
whose encoding is not UTF-8 (for example an inline `curl -d "..."` in a Windows
console) arrives as question marks (`????`). The API rejects such titles with a
`422` and the message `text_encoding_invalid` instead of storing broken text.
Send the payload from a UTF-8 file (`-d @payload.json`) when it contains Arabic.

---

## Content model

```
Book -> Chapter -> Lesson -> reader pages (generated from the HTML)
```

- The **book** carries the base language. The base language is the site default
  language at creation time (Arabic on the z4lava site).
- Each entity may include a `translations` object keyed by locale (`ar`, `en`).
- Lesson content is HTML. Only safe tags are stored; scripts, styles, iframes,
  forms and unsafe URLs are removed automatically.
- Reader pages are generated automatically (~300 words per page by default).

Available locales are the platform languages (currently `ar` and `en`).

---

## Ingestion

### Bulk import (recommended)

`POST /api/library/import`

```bash
curl -X POST "https://<your-site>/api/library/import" \
  -H "X-Library-Key: <key>" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{
    "book": {
      "slug": "art-therapy",
      "title": "دبلوم العلاج بالفن",
      "summary": "ملخص الكتاب",
      "locale": "ar",
      "status": "published",
      "sort_order": 1,
      "translations": {
        "en": {
          "title": "Art Therapy Diploma",
          "summary": "Book summary",
          "slug": "art-therapy-en"
        }
      }
    },
    "chapters": [
      {
        "slug": "introduction",
        "title": "مقدمة",
        "status": "published",
        "sort_order": 1,
        "translations": {
          "en": { "title": "Introduction" }
        },
        "lessons": [
          {
            "slug": "what-is-art-therapy",
            "title": "ما هو العلاج بالفن؟",
            "summary": "ملخص الدرس",
            "content_html": "<h2>ما هو العلاج بالفن؟</h2><p>...</p>",
            "status": "published",
            "sort_order": 1,
            "translations": {
              "en": {
                "title": "What is art therapy?",
                "summary": "Lesson summary",
                "content_html": "<h2>What is art therapy?</h2><p>...</p>"
              }
            }
          }
        ]
      }
    ]
  }'
```

Response:

```json
{ "ok": true, "message": "Import completed.", "chapters": 1, "lessons": 1 }
```

The import is idempotent by `slug` (and `translations.<locale>`); re-posting the
same payload updates the existing records and regenerates reader pages/search.

### Upsert one book

`POST /api/library/books` — same `book` object as above.

### Upsert one chapter

`POST /api/library/books/{book_slug}/chapters` — a single chapter object.

### Upsert one lesson

`POST /api/library/chapters/{chapter_public_id}/lessons` — a single lesson object.
`{chapter_public_id}` is the chapter `public_id` returned by the read endpoints.

### Upload a book cover

`POST /api/library/books/{book_slug}/cover` (multipart)

```bash
curl -X POST "https://<your-site>/api/library/books/art-therapy/cover" \
  -H "X-Library-Key: <key>" -H "Accept: application/json" \
  -F "file=@cover.jpg" -F "alt=Art Therapy cover"
```

### Upload lesson images

`POST /api/library/lessons/{lesson_public_id}/images` (multipart)

```bash
curl -X POST "https://<your-site>/api/library/lessons/<lesson_public_id>/images" \
  -H "X-Library-Key: <key>" -H "Accept: application/json" \
  -F "images[]=@figure-1.jpg" \
  -F "images[]=@figure-2.png" \
  -F "alt[0]=Figure 1" \
  -F "caption[0]=First figure"
```

The response contains the public URL of each image. Embed that URL in
`content_html` (`<img src="..." alt="...">`).

---

## Reading and search

### List books

`GET /api/library/books?locale=ar&page=1&limit=20`

### Get a book with chapters

`GET /api/library/books/{book_slug}?locale=ar`

### Get a chapter with lessons

`GET /api/library/books/{book_slug}/chapters/{chapter_slug}?locale=ar`

### Get a lesson with reader pages

`GET /api/library/lessons/{lesson_public_id}?locale=ar`

`{lesson_public_id}` is returned by the book/chapter endpoints.

### Search

`GET /api/library/search`

| Parameter | Values | Default |
|---|---|---|
| `q` | query text | required |
| `mode` | `any`, `all`, `phrase`, `near`, `prefix`, `exact` | `any` |
| `fields[]` | `title`, `content`, `image` (repeatable) | `title`, `content` |
| `locale` | `ar`, `en`, `all` | site language |
| `book` | book slug | — |
| `chapter` | chapter slug | — |
| `lesson` | lesson slug | — |
| `limit` | 1–100 | settings (20) |
| `page` | ≥ 1 | 1 |

Match modes:

| Mode | Meaning |
|---|---|
| `any` | match any word |
| `all` | match all words |
| `phrase` | the words appear consecutively |
| `near` | the words appear within the configured distance |
| `prefix` | match a word prefix |
| `exact` | exact consecutive phrase |

Example:

```bash
curl "https://<your-site>/api/library/search?q=العلاج بالفن&mode=phrase&fields[]=title&fields[]=content&locale=all&limit=20&page=1" \
  -H "Accept: application/json"
```

Response:

```json
{
  "ok": true,
  "query": "العلاج بالفن",
  "mode": "phrase",
  "tokens": ["العلاج", "بالفن"],
  "page": 1,
  "per_page": 20,
  "lesson_total": 3,
  "image_total": 1,
  "lessons": [
    {
      "type": "lesson",
      "score": 13,
      "locale": "ar",
      "book": { "slug": "art-therapy", "title": "دبلوم العلاج بالفن" },
      "chapter": { "slug": "introduction", "title": "مقدمة" },
      "lesson": { "slug": "what-is-art-therapy", "title": "ما هو العلاج بالفن؟" },
      "title": "ما هو العلاج بالفن؟",
      "summary": "ملخص الدرس",
      "snippet": "...<mark>العلاج</mark> <mark>بالفن</mark>...",
      "updated_at": "2026-12-13 10:00:00",
      "url": "https://<your-site>/library/art-therapy/introduction/what-is-art-therapy"
    }
  ],
  "images": [
    {
      "type": "image",
      "media_id": 12,
      "alt": "Figure 1",
      "caption": "First figure",
      "url": "https://<your-site>/library/media/books/2026/12/....jpg",
      "lesson_id": 5,
      "locale": "ar",
      "snippet": "...<mark>العلاج</mark>..."
    }
  ]
}
```

---

## Errors

| Status | Meaning |
|---|---|
| 401 | missing/invalid `X-Library-Key` (writes) or reading requires a key |
| 404 | resource not found |
| 422 | invalid payload or query too short |
| 503 | the Library API is disabled |

Error body: `{ "ok": false, "message": "..." }`.
