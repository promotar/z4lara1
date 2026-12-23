# Quick Contact plugin

A standalone z4lava plugin that shows floating WhatsApp and location buttons at
the bottom of public pages. Everything lives inside this plugin folder:
routes, controllers, views, assets, translations, settings table, admin menu
and permissions. It does not modify core files and has no hard-coded domain,
port, phone number or address.

## Features

- Official WhatsApp icon and a location/map pin icon.
- Each icon appears only when its link is filled in **Admin → Content → Quick Contact**.
- Empty link hides its icon automatically.
- A simple welcome popup appears once per browser session on first visit, then
  closes automatically while the icons stay visible.
- The dock follows the chat launcher dynamically:
  - When chat is active, the buttons sit beside it on the same bottom row.
  - When chat is disabled, inactive or hidden, the buttons take its place.
- Works standalone without the Chat plugin and without modifying it.

## Admin settings

Open **Admin → Content → Quick Contact**:

- **WhatsApp link**: full `https://wa.me/...` URL, any `https://` link, or a
  phone number with country code (normalized automatically to `wa.me`).
- **Location / map link**: full Google Maps or any `https://` URL, or GPS
  coordinates such as `31.9539,35.9106` (converted to a Google Maps link).
- **Popup texts** (Arabic/English): optional; defaults are provided by the
  plugin translations.

## Plugin lifecycle

- Slug: `quick-contact`
- Provider: `Modules\QuickContact\QuickContactServiceProvider`
- Own table: `quick_contact_settings`
- Public endpoint: `GET /quick-contact/config`
- Admin: `/admin/plugins/quick-contact`
- Permission: `quick-contact.manage`

Installing, activating, deactivating or purging the plugin is handled through
the platform plugin manager using only this folder's manifest and migrations.
