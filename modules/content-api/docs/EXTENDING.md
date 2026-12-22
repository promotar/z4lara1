# Extending Content API

Content API is designed so future resources (for example pages, LMS courses, exhibitions) can be added without touching core files or the existing controllers. The built-in resources are posts, products, categories and brands.

## 1. Resource contract

Create a class extending `Modules\ContentApi\Resources\AbstractContentApiResource` (or implement `ContentApiResource`). Implement the methods you support:

```php
<?php

namespace Modules\MyPlugin\Api;

use Illuminate\Http\Request;
use Modules\ContentApi\Resources\AbstractContentApiResource;
use Modules\ContentApi\Support\ApiResult;

final class PagesResource extends AbstractContentApiResource
{
    public function key(): string { return 'pages'; }
    public function label(): string { return 'Pages'; }
    public function description(): string { return 'Site pages'; }

    public function index(Request $request): ApiResult
    {
        return ApiResult::ok([/* payload list */], ['pagination' => [/* ... */]]);
    }

    public function show(Request $request, string $id): ApiResult
    {
        return ApiResult::ok([/* payload */]);
    }

    // store(), update(), destroy(), restore(), export(), uploadMedia(), deleteMedia()
}
```

Rules:

- `key()` must match `^[a-z0-9]+(?:-[a-z0-9]+)*$`.
- Return `ApiResult` for JSON or `Symfony\Component\HttpFoundation\Response` for streams/exports.
- Throw `Modules\ContentApi\Support\ApiException` for expected errors, or let validation exceptions bubble; the central controller maps them consistently.
- Read the token from `$request->attributes->get('content_api_token')` only if you need attribution.
- Never return secrets, filesystem paths, or unsanitized HTML.

## 2. Register the resource

From another plugin's service provider `boot()` (after Content API is active) or from a dedicated extension provider:

```php
use Modules\ContentApi\Resources\ResourceRegistry;

$registry = app(ResourceRegistry::class);
$registry->register(app(\Modules\MyPlugin\Api\PagesResource::class));
```

The generic routes under `/api/v1/content/{resource}` become available automatically, and the token admin form and `allowedScopes()` automatically include `<key>:read`, `<key>:write`, `<key>:media` (or the actions returned by `actions()`). The resource toggle appears automatically on the Content API settings page; the discovery endpoint lists it.

## 3. Optional hooks / customization

- Override `actions()` to expose a different set of scopes.
- Override `enabled()` or extend `Settings` if you need custom toggles.
- Add custom routes only through a plugin `routes/api.php` declared in that plugin's `module.json`; do not edit core routes.
- Update `docs/openapi.json` and `docs/API.md` for new endpoints so external clients can discover them.

## 4. Best practices for new resources

1. Reuse existing module services for writes (domain invariants, authorization, events).
2. Validate all input with Laravel Validator and return `422 validation_failed` with field details.
3. Use `ContentSanitizer::plain()` / `ContentSanitizer::html()` for user-provided text.
4. Use `UploadGuard` for any upload; never accept arbitrary MIME types or extensions.
5. Paginate lists; stream exports; cap `per_page` at 100.
6. Add a new token scope for every write/media action.
7. Keep API tokens hashed, scoped and revocable; never store plaintext tokens.
