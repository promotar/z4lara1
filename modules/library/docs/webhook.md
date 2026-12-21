# Library ingest webhook

The Library plugin receives transcribed lessons over HTTP, corrects and rewrites
them, archives them under the right book/chapter, publishes them and builds the
semantic index.

## Endpoint

```
POST https://<site>/api/library/webhook/transcript
X-Library-Key: <library key>
Content-Type: application/json
Accept: application/json
```

Idempotency key: `video.uuid` → lesson `slug = v-<uuid>`. Re-posting the same
video updates the lesson instead of duplicating it.

## Payload

```json
{
  "event": "video.transcribed",
  "video": {
    "uuid": "05814adc-bedc-4ce4-9b1f-469dc8883844",
    "name": "عنوان الفيديو / الدرس",
    "url": "https://tube.example.com/w/05814adc-...",
    "duration": 9008,
    "language": "ar",
    "privacy": 1,
    "channel": { "id": 12, "name": "دبلوم العلاج بالفن - 2" },
    "account": { "id": 3, "name": "platform" }
  },
  "transcription": {
    "model": "whisper-large-v3-turbo",
    "language": "ar",
    "segments": 412,
    "chunks": 37,
    "audio_source": "opus"
  },
  "files": {
    "opus":   { "path": "...", "url": "https://tube.example.com/static/web-videos/<uuid>.opus", "size": 71605494 },
    "vtt":    { "path": "...", "url": "https://.../file.vtt", "size": 123456 },
    "txt":    { "path": "...", "url": "https://.../file.txt", "size": 234567 },
    "source": { "path": "...", "url": "https://.../file-1080.mp4", "size": 809884091 },
    "caption": {
      "url": "https://tube.example.com/w/<uuid>",
      "m3u8": "https://.../master.m3u8",
      "api": "https://tube.example.com/api/v1/videos/<uuid>"
    }
  },
  "meta": { "job_id": "n8n-123" }
}
```

Transcript source priority: `text.full_text` (inline) → `files.txt.url` →
`files.vtt.url` (VTT/SRT are parsed). Only hosts listed in the Ingestion
settings are fetched.

## Response

```json
{
  "ok": true,
  "job_id": "ing_20261213_120000_ab12cd34",
  "status": "queued",
  "dedupe": false,
  "status_url": "https://<site>/api/library/webhook/jobs/ing_20261213_120000_ab12cd34"
}
```

- `202` accepted/queued, `401` bad key, `422` invalid payload, `503` ingestion disabled.
- `GET /api/library/webhook/jobs/{job_id}` → status, stage, error, `lesson_url`.
- `POST /api/library/webhook/jobs/{job_id}/retry` → re-queue.

## Pipeline

1. Read and normalise the transcript (txt/VTT).
2. **Correction** — spelling, grammar, morphology, names, punctuation.
3. **Rewrite** — academic Arabic HTML (`h2/h3/p/ul/li`), title and summary.
4. **Analysis and archiving** — book by channel/diploma, chapter by axis,
   lesson title, plus audience/level/topics/concepts/outcomes/questions.
5. **Publish** — status from settings (`draft` or `published`), reader pages
   and search index are regenerated.
6. **Index** — chunks in `library_chunks` and 1024-dim vectors in pgvector
   through the vector bridge.

Long transcripts are chunked automatically before each model stage.

## Commands

```
php artisan library:ingest --job=<id>
php artisan library:ingest --limit=10
php artisan library:index --book=art-therapy-1
php artisan library:index --missing
php artisan library:rearchive
php artisan library:rearchive --book=art-therapy-1
php artisan library:normalize-order
```

## Settings

Admin → Library → Ingestion:

- enable/disable, publish status, fallback book, auto-create book/chapter.
- allowed transcript hosts.
- vector bridge URL/token, collection, embedding model and dimensions.
- per-stage provider: Base URL, API key, model, temperature, max tokens, timeout.

The platform image has no `pdo_pgsql`; run `tools/vector-bridge` to connect the
plugin to pgvector over HTTP.
