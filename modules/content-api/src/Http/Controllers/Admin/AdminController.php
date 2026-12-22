<?php

namespace Modules\ContentApi\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use InvalidArgumentException;
use Modules\ContentApi\Resources\ResourceRegistry;
use Modules\ContentApi\Support\Settings;
use Modules\ContentApi\Support\TokenService;

final class AdminController extends Controller
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ResourceRegistry $resources,
        private readonly TokenService $tokens,
    ) {
    }

    public function index(): View
    {
        $tokens = array_map(function (object $token): array {
            $scopes = json_decode((string) ($token->scopes ?? '[]'), true);
            $expired = $token->expires_at !== null && now()->greaterThan($token->expires_at);
            $status = $token->revoked_at !== null ? 'revoked' : ($expired ? 'expired' : 'active');

            return [
                'id' => (int) $token->id,
                'name' => (string) $token->name,
                'prefix' => (string) $token->token_prefix,
                'scopes' => is_array($scopes) ? $scopes : [],
                'status' => $status,
                'last_used_at' => $token->last_used_at,
                'expires_at' => $token->expires_at,
                'revoked_at' => $token->revoked_at,
                'created_at' => $token->created_at,
            ];
        }, $this->tokens->all());

        $logs = [];
        if (Schema::hasTable('content_api_audit_logs')) {
            $logs = DB::table('content_api_audit_logs')->orderByDesc('id')->limit(30)->get()->all();
        }

        $resources = [];
        foreach ($this->resources->all() as $key => $resource) {
            $resources[$key] = [
                'key' => $key,
                'label' => $resource->label(),
                'description' => $resource->description(),
                'enabled' => $resource->enabled(),
                'scopes' => $this->resources->scopesFor($resource),
            ];
        }

        try {
            $baseUrl = rtrim((string) route('api.content-api.meta', [], true), '/');
        } catch (\Throwable) {
            $baseUrl = rtrim((string) url('/api/v1/content'), '/');
        }

        return view('content-api::admin.index', [
            'settings' => $this->settings->current(),
            'resources' => $resources,
            'allowedScopes' => $this->resources->allowedScopes(),
            'tokens' => $tokens,
            'logs' => $logs,
            'baseUrl' => $baseUrl,
            'newToken' => session('new_token'),
            'newTokenName' => session('new_token_name'),
            'postExtensions' => array_merge(
                array_keys((array) config('content-api.uploads.images', [])),
                array_keys((array) config('content-api.uploads.documents', [])),
            ),
            'productExtensions' => array_keys((array) config('content-api.uploads.product_images', [])),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'api_enabled' => ['nullable', 'boolean'],
            'audit_enabled' => ['nullable', 'boolean'],
            'max_upload_kb' => ['required', 'integer', 'min:128', 'max:51200'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:1', 'max:6000'],
        ]);

        $resourceToggles = [];
        foreach (array_keys($this->resources->all()) as $key) {
            $resourceToggles[$key] = $request->boolean('resources.'.$key);
        }

        $this->settings->update([
            'api_enabled' => $request->boolean('api_enabled'),
            'audit_enabled' => $request->boolean('audit_enabled'),
            'max_upload_kb' => (int) $data['max_upload_kb'],
            'rate_limit_per_minute' => (int) $data['rate_limit_per_minute'],
            'resources' => $resourceToggles,
        ], $request->user()?->id);

        return back()->with('status', __('content-api::admin.settings_saved'));
    }

    public function storeToken(Request $request): RedirectResponse
    {
        $allowed = array_merge(['*'], $this->resources->allowedScopes());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['required', 'string', 'in:'.implode(',', $allowed)],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        try {
            $created = $this->tokens->create(
                (string) $data['name'],
                array_values($data['scopes']),
                ! empty($data['expires_in_days']) ? (int) $data['expires_in_days'] : null,
                $request->user()?->id,
            );
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['name' => $exception->getMessage()])->withInput();
        }

        return back()
            ->with('status', __('content-api::admin.token_created'))
            ->with('new_token', $created['token'])
            ->with('new_token_name', (string) $created['record']->name);
    }

    public function revokeToken(int $token): RedirectResponse
    {
        if (! $this->tokens->revoke($token)) {
            return back()->with('error', __('content-api::admin.token_not_found'));
        }

        return back()->with('status', __('content-api::admin.token_revoked'));
    }

    public function destroyToken(int $token): RedirectResponse
    {
        if (! $this->tokens->delete($token)) {
            return back()->with('error', __('content-api::admin.token_not_found'));
        }

        return back()->with('status', __('content-api::admin.token_deleted'));
    }
}
