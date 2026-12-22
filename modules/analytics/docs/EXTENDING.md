# Extending Visitor Analytics

The tracker is route-agnostic: any new public HTML page added by any plugin is recorded automatically without editing Analytics or core code. The page is stored with its raw path, route name, extracted title and a generic page type (`page` by default). No core route registration is required.

## Hooks

The manifest registers one action hook:

- `analytics.recorded` — fires after each page view is stored, receiving the stored row array (path, page_type, channel, utm fields, geo fields, device fields, hashes; never a raw IP or visitor cookie).

You can listen from another plugin's `hooks.php` or service provider using the platform `HookManager`:

```php
app(\App\Platform\Core\Hooks\HookManager::class)->addAction('analytics.recorded', function (array $row): void {
    // Custom integration, e.g. push high-value events elsewhere.
});
```

## Custom page types

`Modules\Analytics\Services\PageClassifier` detects built-in types (`home`, `product`, `category`, `brand`, `post`, `page`, `blog`, `store`). Unknown public routes fall back to `page`. To add rich classification for a new module, bind a subclass in your own plugin's service provider:

```php
$this->app->singleton(\Modules\Analytics\Services\PageClassifier::class, \Modules\MyPlugin\Analytics\MyPageClassifier::class);
```

If your module depends on Analytics, declare `analytics` as a dependency so the binding is only active when Analytics is active.

## Geo resolvers

`GeoResolver` tries CDN/proxy headers, then an optional local MMDB reader, then an optional configured endpoint. To use a different source, replace the binding for `Modules\Analytics\Services\GeoResolver` with your own implementation exposing `resolve(?string $ip, Request $request): array` returning `country_code`, `country_name`, `region`, `city`, and `source`.

Never store raw IP addresses in custom extensions; keep the hashed-IP privacy model.

## Excluding or including paths

Edit `config/analytics.php` in the plugin (or override `analytics.exclude_paths` from a service provider) to adjust which non-page paths are ignored. Public content pages should normally remain tracked automatically. Assets, admin, APIs, auth, checkout, feeds and member dashboards are excluded by default.

## Retention and cleanup

- Schedule runs `analytics:prune` daily at 03:15.
- Manual run: `php artisan analytics:prune`
- Override days for one run: `php artisan analytics:prune --days=90`
- Setting `retention_days = 0` disables deletion.

## Dynamic URLs and installations

Never hard-code a customer domain, IP or port in extension code. Use Laravel's `route()`, `url()`, or the current request host, and keep all plugin-relative assets/views self-contained so the plugin works on every installation and domain.
