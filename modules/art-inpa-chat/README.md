# Art INPA Chat 1.0.5

Standalone plugin for Core >=3.4.3 <4.0.0. Install and activate through the platform plugin manager. No core, AI server, model, or workflow changes are included.

## Configuration

Open **Art INPA Chat** from the registered administration menu (permission `art-inpa-chat.manage`). The plugin starts disabled. Enter the `X-Art-INPA-Token` secret, the webhook URL of your own automation endpoint, select the default plan and enable the widget. The secret is encrypted with the platform encryption key, never exposed to the browser or included in this package.

A saved webhook secret is indicated by a fixed masked placeholder. Leave the field empty to retain it, enter a new secret to replace it, or use the explicit delete checkbox to remove it. The placeholder is never submitted as a secret.

The standard frontend asset registry loads the floating widget. No page-builder page or core template edit is needed. Avoid running a previous chat widget simultaneously.

## Guests

- Three questions per anonymous browser identity per calendar day. A signed/encrypted HttpOnly cookie identifies the visitor; clearing cookies creates a new anonymous identity, not a verified person.
- Upstream `user_id`: `guest-YYYYMMDD-UUID`; `role`: `guest`; initial upstream title starts with `زائر — `. These identifiers are intended for the owner's daily n8n/PostgreSQL cleanup.
- The default cutoff is midnight in `Asia/Amman`, configurable in plugin settings. Login starts a separate `user-ID` identity and a new conversation; guest ownership is never reassigned.
- No guest conversation/profile/usage rows are written to the platform database. Guest state and pending requests are encrypted in private temporary file storage and become inaccessible at the cutoff.
- `art-inpa-chat:prune` removes expired local cache files. It is registered hourly with Laravel's existing scheduler; the host must already run its normal scheduler. This plugin does not configure cron or delete anything in PostgreSQL. The provided upstream contract has no deletion endpoint.

## Local plans and agents

- The initial editable default plan allows 30 questions/day and 20,000 / 100,000 / 300,000 input tokens per day/week/month. Weekly/monthly question counts are initially unlimited. Plan activation and every limit are configurable.
- A blank quota means unlimited; zero blocks that resource. Daily, weekly and monthly limits apply simultaneously. Reset timezone, hour, weekday and monthly day (1–28) are configurable per plan. Calendar windows reset automatically without a counter-reset job. Changing plans does not clear usage already recorded for the user.
- Every registered user uses the default plan unless assigned another one. Plans and role rules are enforced locally on the server.
- General is enabled for everyone within these quotas. Other specified agents are placeholders only and return `agent_not_ready`; they do not send requests upstream. Role selections determine visibility AND backend authorization. `*` means everyone, `@guest` only guests, and no selection hides the agent. Content Writer and Admin Supervisor default to admin/super-admin only.

## Token accounting

`cl100k_base` is the fixed, local package metering standard, implemented with the bundled BPE vocabulary. No external token service or AI call is needed. It is not a claim about the Gemma tokenizer or provider inference usage. A question with more than 5,000 local tokens is rejected before sending or reserving usage; the existing webhook's separate 30,000-character validation is also respected. Quotas bill the new question plus the separately tokenized current custom instructions (maximum 250 Unicode characters). Generated answers, workflow-created summaries/history/system prompts and retries are not charged.

The vocabulary SHA-256 is `223921b76ee99bde995b7ff738513eef100fb51d18c93597a113bcffe865b2a7`. Its license is in `resources/tokenizer/LICENSE`; reference: https://github.com/openai/tiktoken/blob/main/tiktoken_ext/openai_public.py .

## Request and history behavior

The backend sends only the supplied chat/history operations and the server-owned identity/agent. Conversation metadata is stored locally for registered users; full messages remain upstream. Renaming is local only, as specified by the workflow contract. File uploads, conversation deletion and inference cancellation are not exposed because they are absent from that contract.

Private transient storage caches pending payloads and replies for up to 24 hours (guests only until midnight), allowing safe retry across reloads. No question or answer text is stored in the platform DB. Browser localStorage contains UI preferences and the active conversation identifier only. A per-identity sessionStorage outbox temporarily retains drafts, waiting questions and the pending request for up to 24 hours in that tab; login or guest identity changes never transfer this queue.

The composer clears immediately when a question joins the queue and remains editable while waiting. Questions are sent sequentially, with input-token validation before each dispatch and existing server-side quota enforcement unchanged. An unresolved request blocks later questions until its answer arrives or is recovered from history. Retries reuse the same request ID. Definitively rejected questions require explicit removal before continuing; unsent questions can be removed from the queue. Closing the widget or switching conversations does not discard an in-flight reply. After a reload, pending questions are reconciled with server state/history before the queue can continue. The widget uses the visual viewport for mobile keyboard sizing without changing platform styles or page scrolling.

Temporary storage uses owner-only directories (0700) and encrypted owner-only files (0600). On access, the plugin repairs directory modes only inside its own storage subtree, without deleting conversations or clearing quotas. It never changes the platform storage parent's permissions. If a previous version made that parent inaccessible, an administrator must restore its deployment-defined permissions; the plugin reports unavailable temporary storage instead of bypassing it.

An actor lock serializes requests across tabs; quota reservations are transactional. Retries reuse the exact payload and request ID, with an increasing retry delay and five-attempt maximum. HTTP timeouts/5xx retain their reservation because upstream execution may already have completed. A successful history response can reconcile such requests; definite 400/403 rejections release their reservation. Existing reservations are not silently cleared on cache loss. For an old unresolved request whose reply is no longer within page 1, load older history pages to reconcile it before sending another question in that conversation.

The synchronous HTTP timeout is configurable from 30 to 600 seconds (default 180). Existing PHP/proxy timeouts must support the required waiting period; the plugin does not alter them. All PHP workers must share the same private local storage path for inter-worker locks. Multiple independent application hosts need that same shared storage before enabling this file-backed configuration.

Chat errors return safe JSON with a retry delay and server timestamp. Transport diagnostics distinguish timeout, DNS, connection and TLS failures. No global exception handler is replaced. The widget reads `Retry-After`, hides retry controls until the countdown finishes and replaces exhausted retries with history checking. Before a manual retry it looks for the existing answer; after an uncertain failure it makes one delayed history check, without automatically resending a question. The original request ID and queue ordering are preserved.

Rate limits use independent plugin/operation prefixes (global 120, messages/create 20, history 30 and legacy token endpoint 60 per minute). The widget no longer calls the token endpoint during typing or before sending; server-side token validation still runs before quota reservation and the webhook call. The permanent token-limit label and billing explanation have been removed from the widget.

## Error diagnostics

The existing protected administration settings page shows the last 100 error lines. The file is `art-inpa-chat/diagnostics/errors.jsonl` under the private local disk root, not under public media or general Laravel logs. Writes are locked, retained to exactly the most recent 100 lines, and owner-only (0600 files, 0700 directories). Only safe error codes, validated request/chat UUIDs, durations, status codes and retry metadata are recorded. No success traffic, message/answer text, webhook URL, token, headers or raw exception messages are stored. No external server changes are required. This does not remove pre-existing core logs or change other plugins' logging.

Uninstall uses platform-owned table/storage declarations; it does not delete upstream conversations. Database usage metadata and conversation titles are retained locally until explicit platform uninstall/user deletion. No API secrets, tests, reports, logs, or external deployment scripts are bundled.
