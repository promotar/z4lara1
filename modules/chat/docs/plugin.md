# Chat plugin

A floating, professional chat widget for the public site. Visitors only enter a
name; the conversation lives in their session (no database history). Replies
come from any OpenAI-compatible API that you configure in the admin.

- Slug: `chat`
- Provider: `Modules\Chat\ChatServiceProvider`
- Namespace: `Modules\Chat`
- Platform: `>=3.4.4 <4.0.0`

## Install

1. Upload the ZIP from **Admin → Plugins & Extensions** and install/activate it.
2. Grant `chat.manage` to the staff role that should manage the widget.
3. Open **Admin → Content → Chat** and fill in the API settings.

## Settings (one page)

- **Widget**: enable, chat name, welcome message, input placeholder, accent
  color, button position (right/left).
- **API (OpenAI-compatible)**: Base URL, API key, model, reasoning effort.
- **Tokens and limits**: max tokens per reply, token limit per session,
  temperature, memory messages, max message characters, messages per minute.
- **System prompt**: optional; the default persona is provided by the plugin.

The API key is stored encrypted with the platform `APP_KEY` and is never sent to
the browser.

## How it works

```
Visitor opens the widget
  → GET /chat/bootstrap (name, welcome, colors, CSRF, session history)
  → visitor enters a name (once per session)
  → POST /chat/message {message, name}
  → server builds system prompt + session history
  → POST {base_url}/chat/completions
  → reply + token usage
  → messages kept in the session only
```

- The base URL may be `https://host/v1` or `https://host`; the plugin appends
  `/v1/chat/completions` when needed.
- `reasoning_effort: none` is recommended for reasoning models (for example
  `z4flash`) so the answer text is always returned.
- The session token limit stops the chat when reached; reloading starts a new
  counting cycle for the same session.

## Sources (answer from sources only)

Admin → Chat → **Manage sources** lets you add two kinds of sources:

- **Text** — paste the text you want the assistant to use.
- **Link** — the plugin fetches the page, extracts its readable text and indexes it.

Each source is split into ~1,200-character chunks. If an embedding model is
configured (`ollama/bge-m3` by default) the chunks are embedded for semantic
search; otherwise the plugin falls back to normalized keyword search (Arabic
aware).

When **Answer from sources only** is enabled:

1. The question is matched against the enabled sources.
2. The best chunks are sent to the model with a strict prompt.
3. The model must answer only from those chunks and cite the source name.
4. If nothing matches, the reply is: «لا توجد معلومات كافية في المصادر المضافة.»
5. The reply lists the used sources under it (links open in a new tab).

Settings: embedding model, `top_k`, minimum similarity, and the sources-only
toggle.

## Tool calling (agent mode)

When sources mode is enabled and **Model decides to search** is on (default):

1. The user question is sent to the model with a `search_sources` tool.
2. The model decides whether to call the tool and with which query.
3. The plugin runs the search, returns the matching passages as tool output.
4. The model reads the results and writes the final answer (with source names).
5. If the search returns nothing, the prompt tells the model to say that the
   information is not available in the added sources.

The **Agent prompt** field in the admin controls this behaviour; leave it empty
to use the built-in prompt (shown under the field). **Max tool iterations**
(default 3) caps the loop. If the configured model does not support native tool
calls, the plugin automatically falls back to the retrieval mode (inject the
best passages into the prompt).

## Site content sync (blog, courses, pages)

Admin → Chat → **Sync content now** harvests public site content into automatic
sources and indexes it in the chat vector store:

- **Blog**: published public posts (base language) plus their translations.
- **Courses**: published course landing pages (description, outcomes,
  requirements, audience, FAQs, lesson titles) and public/free-preview lessons.
  Enrolled-only lesson content is intentionally not indexed, so guests cannot
  read paid content through the chat.
- **Site pages**: published `platform_pages` of type `page` plus their
  translations (about, contact, policies...).

Each record becomes an automatic source (`origin`: blog/lms/page) with a checksum;
re-syncing skips unchanged records, updates changed ones and disables sources for
removed/unpublished content.

### Vector store

- Embeddings use a separate embedding provider/key/model (defaults:
  `https://your-ai-gateway.example.com/v1`, `ollama/bge-m3`) so the chat model can stay
  different.
- When a **vector bridge** URL is configured (pgvector bridge), chunks are
  upserted into the `chat` collection and searched semantically. If the bridge
  or embeddings are unavailable, the plugin falls back to local keyword search.
- The Library keeps its own `library` collection; the chat never mixes with it.

Command:

```
php artisan chat:sync-content --only=all
php artisan chat:sync-content --only=pages
```

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/chat/bootstrap` | Widget configuration and session history |
| POST | `/chat/message` | Send a message and get a reply |

Both are public (guests), rate limited per session, and never expose the API
key.

## Data

- No conversations are stored in the database.
- Only the settings row `chat_settings` is persisted.
- Deactivating the plugin keeps the settings. Uninstall keeps them too; an
  explicit purge drops the table.

## Troubleshooting

- **Empty replies** → set reasoning effort to `none` (reasoning models spend all
  tokens on hidden reasoning otherwise).
- **401/403** → check the API key and that the model is allowed for that key.
- **Truncated replies** → increase *max tokens per reply*.
