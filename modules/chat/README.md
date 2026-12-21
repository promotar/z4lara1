# Chat

A floating chat widget for the public site with a guest name-only session and an
OpenAI-compatible backend.

- Professional widget: launcher, header, bubbles, typing indicator, mobile layout.
- Guest session: name only, temporary memory inside the session, no database history.
- Configurable: chat name, welcome, colors, position.
- OpenAI-compatible API: Base URL, key (encrypted), model, reasoning effort.
- Limits: max tokens per reply, token limit per session, messages per minute.
- Sources: add texts or links; the chat can answer strictly from them, with
  semantic (embedding) search and a keyword fallback, and lists the sources used.
- Content sync: pulls public blog posts, course pages and site pages into
  automatic sources and indexes them in pgvector (collection `chat`).

Slug: `chat`
Provider: `Modules\Chat\ChatServiceProvider`

Documentation: `docs/plugin.md`.
