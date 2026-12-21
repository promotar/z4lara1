# Art Assistant (مساعد الفنان)

`art-assistant` is a chat workspace for approved artists. It turns a phone photo
of an artwork into a complete, professionally written exhibition submission
that waits for the admin review.

- Slug: `art-assistant`
- Provider: `Modules\ArtAssistant\ArtAssistantServiceProvider`
- Chat route: `/assistant`
- Admin route: `/admin/plugins/art-assistant`

## Who can use it

Only approved artist accounts (the Exhibitions artist identity). Future artists
get access automatically once their application is approved. Admins manage the
settings from the admin page; the chat itself is not a staff tool.

## The flow

1. **Start** — a chat session is created and an Exhibitions **draft** is opened
   immediately (`exhibition_artworks.state = draft`).
2. **Upload** — the artist uploads a JPEG/PNG/WebP photo (max 20 MB).
3. **Analyse** — the vision model returns the artwork bounds, style, medium,
   palette, a professional description, keywords, a price hint and quality
   notes.
4. **Crop** — the suggested crop removes the background while preserving the
   artwork aspect ratio. The artist can adjust the percentages and must confirm
   the final measurements.
5. **Interview** — one question at a time, in simple Arabic, with the AI
   pre-filling most fields. Voice dictation is available for weak spellers.
6. **Draft saving** — every step is written to the Exhibitions draft, so the
   artist can leave and resume.
7. **Review** — a completeness check lists missing required fields.
8. **Submit** — the artwork, its front image and the English translation are
   saved, then the artwork is submitted for approval
   (`state = submitted`). It stays pending until an admin approves it.

## Settings

Admin → Art Assistant:

- Enable/disable.
- AI base URL, model, vision model, API key (encrypted at rest).
- Temperature and max tokens.
- Max upload size, display and thumbnail sizes.
- Test connection.

Configure the provider base URL and API key in the plugin settings (for
example, `https://your-ai-gateway.example.com/v1`) with the appropriate model
names for text and vision.

## Integration

The assistant never writes artwork tables directly. It uses the canonical
Exhibitions services:

- `ArtworkService::save()` and `submit()`
- `ArtworkMediaService::upload()` (cropped front image + derivatives)
- `exhibition_artwork_translations` for the English copy

Approval and publication stay in the existing Exhibitions review and
publication flow. When the artwork is approved it is published and the store
product is created by the existing publication service.

## Data

- `art_assistant_settings` — provider and image limits.
- `art_assistant_sessions` — artist, artwork, image paths, crop box, analysis,
  answers, step, state.
- `art_assistant_messages` — the chat transcript.

Images live in `storage/app/private/art-assistant/{user}/{session}/` and are
served only to the session owner.

## Safety

- Artist-only middleware (approved identity).
- Session ownership on every route and image request.
- Image MIME/size/dimension validation.
- Sanitised JSON from the model; failures never publish an artwork.
- The API key is encrypted with the application key.

## Commands

None. All work happens through the chat and the existing Exhibitions services.
