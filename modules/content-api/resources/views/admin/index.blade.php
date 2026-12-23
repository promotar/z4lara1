<x-app-layout>
    <div class="capi-admin">
        <header class="capi-head">
            <div>
                <span class="capi-eyebrow">Content API v{{ config('content-api.version', '1.0.0') }}</span>
                <h1>{{ __('content-api::admin.title') }}</h1>
                <p>{{ __('content-api::admin.subtitle') }}</p>
            </div>
            <span class="capi-badge {{ ! empty($settings['api_enabled']) ? 'is-on' : 'is-off' }}">
                {{ ! empty($settings['api_enabled']) ? __('content-api::admin.status_enabled') : __('content-api::admin.status_disabled') }}
            </span>
        </header>

        @if (session('status'))
            <div class="capi-notice is-success">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="capi-notice is-error">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="capi-notice is-error">{{ $errors->first() }}</div>
        @endif

        @if ($newToken)
            <section class="capi-token-reveal">
                <strong>{{ __('content-api::admin.token_once') }} — {{ $newTokenName }}</strong>
                <code>{{ $newToken }}</code>
                <span class="capi-muted">{{ __('content-api::admin.token_created') }}</span>
            </section>
        @endif

        <div class="capi-grid">
            <section class="capi-card">
                <h2>{{ __('content-api::admin.settings') }}</h2>
                <form method="POST" action="{{ route('admin.plugins.content-api.settings.update') }}" class="capi-stack">
                    @csrf
                    <input type="hidden" name="api_enabled" value="0">
                    <label class="capi-check">
                        <input type="checkbox" name="api_enabled" value="1" @checked(! empty($settings['api_enabled']))>
                        <span>{{ __('content-api::admin.enable_api') }}<small>{{ __('content-api::admin.enable_api_hint') }}</small></span>
                    </label>
                    <input type="hidden" name="audit_enabled" value="0">
                    <label class="capi-check">
                        <input type="checkbox" name="audit_enabled" value="1" @checked(! empty($settings['audit_enabled']))>
                        <span>{{ __('content-api::admin.audit_enabled') }}<small>{{ __('content-api::admin.audit_enabled_hint') }}</small></span>
                    </label>

                    <div class="capi-grid">
                        <label class="capi-field">
                            <span>{{ __('content-api::admin.max_upload_kb') }}</span>
                            <input type="number" name="max_upload_kb" min="128" max="51200" value="{{ (int) ($settings['max_upload_kb'] ?? 10240) }}" required>
                            <small>{{ __('content-api::admin.max_upload_hint') }}</small>
                        </label>
                        <label class="capi-field">
                            <span>{{ __('content-api::admin.rate_limit') }}</span>
                            <input type="number" name="rate_limit_per_minute" min="1" max="6000" value="{{ (int) ($settings['rate_limit_per_minute'] ?? 120) }}" required>
                            <small>{{ __('content-api::admin.rate_limit_hint') }}</small>
                        </label>
                    </div>

                    <div>
                        <h3>{{ __('content-api::admin.resources') }}</h3>
                        <p>{{ __('content-api::admin.resource_toggle_hint') }}</p>
                        @if ($resources === [])
                            <p class="capi-muted">{{ __('content-api::admin.no_resources') }}</p>
                        @else
                            <div class="capi-grid">
                                @foreach ($resources as $key => $resource)
                                    <label class="capi-check">
                                        <input type="checkbox" name="resources[{{ $key }}]" value="1" @checked(! empty($resource['enabled']))>
                                        <span>
                                            {{ $key === 'posts' ? __('content-api::admin.resource_posts') : ($key === 'products' ? __('content-api::admin.resource_products') : ($key === 'categories' ? __('content-api::admin.resource_categories') : ($key === 'brands' ? __('content-api::admin.resource_brands') : $resource['label']))) }}
                                            <small>{{ match ($key) { 'posts' => __('content-api::admin.resource_posts_desc'), 'products' => __('content-api::admin.resource_products_desc'), 'categories' => __('content-api::admin.resource_categories_desc'), 'brands' => __('content-api::admin.resource_brands_desc'), default => $resource['description'] } }}</small>
                                            <small>
                                                @foreach ($resource['scopes'] as $scope)
                                                    <span class="capi-chip">{{ $scope }}</span>
                                                @endforeach
                                            </small>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="capi-actions">
                        <button type="submit" class="capi-btn">{{ __('content-api::admin.save_settings') }}</button>
                    </div>
                </form>
            </section>

            <section class="capi-card">
                <h2>{{ __('content-api::admin.api_access') }}</h2>
                <p class="capi-muted">{{ __('content-api::admin.dynamic_urls_hint') }}</p>
                <div class="capi-stack">
                    <div>
                        <h3>{{ __('content-api::admin.base_url') }}</h3>
                        <code class="capi-code">{{ $baseUrl }}</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.auth_header') }}</h3>
                        <code class="capi-code">Authorization: Bearer &lt;token&gt;</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.openapi_url') }}</h3>
                        <code class="capi-code">{{ $baseUrl }}/openapi.json</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.allowed_uploads') }}</h3>
                        <p>{{ __('content-api::admin.post_uploads') }}</p>
                        <p>{{ __('content-api::admin.product_uploads') }}</p>
                    </div>
                </div>
            </section>
        </div>

        <section class="capi-card">
            <h2>{{ __('content-api::admin.tokens') }}</h2>
            <p>{{ __('content-api::admin.tokens_hint') }}</p>

            <form method="POST" action="{{ route('admin.plugins.content-api.tokens.store') }}" class="capi-stack">
                @csrf
                <div class="capi-grid">
                    <label class="capi-field">
                        <span>{{ __('content-api::admin.token_name') }}</span>
                        <input type="text" name="name" maxlength="120" value="{{ old('name') }}" required placeholder="n8n / WordPress sync / Zapier">
                    </label>
                    <label class="capi-field">
                        <span>{{ __('content-api::admin.expires_in_days') }}</span>
                        <input type="number" name="expires_in_days" min="1" max="3650" value="{{ old('expires_in_days') }}" placeholder="365">
                        <small>{{ __('content-api::admin.expires_hint') }}</small>
                    </label>
                </div>
                <div>
                    <h3>{{ __('content-api::admin.scopes') }}</h3>
                    <small class="capi-muted">{{ __('content-api::admin.scopes_hint') }}</small>
                    <div class="capi-grid" style="margin-top:9px">
                        <label class="capi-check">
                            <input type="checkbox" name="scopes[]" value="*">
                            <span>{{ __('content-api::admin.wildcard_scope') }}</span>
                        </label>
                        @foreach ($allowedScopes as $scope)
                            <label class="capi-check">
                                <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, old('scopes', []), true))>
                                <span><code>{{ $scope }}</code></span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="capi-actions">
                    <button type="submit" class="capi-btn">{{ __('content-api::admin.create_token_button') }}</button>
                </div>
            </form>

            <div class="capi-table-wrap" style="margin-top:16px">
                @if ($tokens === [])
                    <p>{{ __('content-api::admin.no_tokens') }}</p>
                @else
                    <table class="capi-table">
                        <thead>
                            <tr>
                                <th>{{ __('content-api::admin.token_name') }}</th>
                                <th>{{ __('content-api::admin.token_prefix') }}</th>
                                <th>{{ __('content-api::admin.scopes') }}</th>
                                <th>{{ __('content-api::admin.token_status') }}</th>
                                <th>{{ __('content-api::admin.last_used') }}</th>
                                <th>{{ __('content-api::admin.expires_at') }}</th>
                                <th>{{ __('content-api::admin.created_at') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tokens as $token)
                                <tr>
                                    <td><strong>{{ $token['name'] }}</strong></td>
                                    <td><code>{{ $token['prefix'] }}…</code></td>
                                    <td>
                                        @foreach ($token['scopes'] as $scope)
                                            <span class="capi-chip">{{ $scope }}</span>
                                        @endforeach
                                    </td>
                                    <td>
                                        <span class="capi-chip is-{{ $token['status'] }}">
                                            {{ $token['status'] === 'active' ? __('content-api::admin.active') : ($token['status'] === 'revoked' ? __('content-api::admin.revoked') : __('content-api::admin.expired')) }}
                                        </span>
                                    </td>
                                    <td>{{ $token['last_used_at'] ?? __('content-api::admin.never') }}</td>
                                    <td>{{ $token['expires_at'] ?? __('content-api::admin.never') }}</td>
                                    <td>{{ $token['created_at'] }}</td>
                                    <td>
                                        <div class="capi-inline">
                                            @if ($token['status'] === 'active')
                                                <form method="POST" action="{{ route('admin.plugins.content-api.tokens.revoke', $token['id']) }}">
                                                    @csrf
                                                    <button type="submit" class="capi-btn capi-btn--ghost capi-btn--small">{{ __('content-api::admin.revoke') }}</button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('admin.plugins.content-api.tokens.destroy', $token['id']) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="capi-btn capi-btn--danger capi-btn--small">{{ __('content-api::admin.delete') }}</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>

        <div class="capi-grid">
            <section class="capi-card">
                <h2>{{ __('content-api::admin.docs_title') }}</h2>
                <p>{{ __('content-api::admin.docs_hint') }}</p>
                <div class="capi-stack">
                    <div>
                        <h3>{{ __('content-api::admin.quick_get_posts') }}</h3>
                        <code class="capi-code">curl -H "Authorization: Bearer $TOKEN" {{ $baseUrl }}/posts</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.quick_create_post') }}</h3>
                        <code class="capi-code">curl -X POST {{ $baseUrl }}/posts \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"title":"New article","content":"&lt;p&gt;Hello&lt;/p&gt;","status":"draft"}'</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.quick_get_products') }}</h3>
                        <code class="capi-code">curl -H "Authorization: Bearer $TOKEN" "{{ $baseUrl }}/products?per_page=20"</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.quick_export_products') }}</h3>
                        <code class="capi-code">curl -H "Authorization: Bearer $TOKEN" "{{ $baseUrl }}/products/export?format=json"</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.quick_get_categories') }}</h3>
                        <code class="capi-code">curl -H "Authorization: Bearer $TOKEN" "{{ $baseUrl }}/categories?per_page=20"</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.quick_create_category') }}</h3>
                        <code class="capi-code">curl -X POST "{{ $baseUrl }}/categories" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F "name=New Category" -F "slug=new-category" -F "image=@category.webp"</code>
                    </div>
                    <div>
                        <h3>{{ __('content-api::admin.quick_create_brand') }}</h3>
                        <code class="capi-code">curl -X POST "{{ $baseUrl }}/brands" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F "name=New Brand" -F "slug=new-brand" -F "logo=@logo.png"</code>
                    </div>
                </div>
            </section>

            <section class="capi-card">
                <h2>{{ __('content-api::admin.security_title') }}</h2>
                <p>{{ __('content-api::admin.security_hint') }}</p>
                <h3>{{ __('content-api::admin.allowed_uploads') }}</h3>
                <p>{{ __('content-api::admin.post_uploads') }}</p>
                <p>{{ __('content-api::admin.product_uploads') }}</p>
                <p class="capi-muted">
                    {{ __('content-api::admin.post_uploads') }} /
                    {{ __('content-api::admin.product_uploads') }}
                </p>
            </section>
        </div>

        <section class="capi-card">
            <h2>{{ __('content-api::admin.activity') }}</h2>
            <p>{{ __('content-api::admin.activity_hint') }}</p>
            <div class="capi-table-wrap capi-scroll">
                @if ($logs === [])
                    <p>{{ __('content-api::admin.no_activity') }}</p>
                @else
                    <table class="capi-table">
                        <thead>
                            <tr>
                                <th>{{ __('content-api::admin.created_at') }}</th>
                                <th>{{ __('content-api::admin.token') }}</th>
                                <th>{{ __('content-api::admin.method') }}</th>
                                <th>{{ __('content-api::admin.request') }}</th>
                                <th>{{ __('content-api::admin.status_code') }}</th>
                                <th>{{ __('content-api::admin.ip') }}</th>
                                <th>{{ __('content-api::admin.duration') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr>
                                    <td>{{ $log->created_at }}</td>
                                    <td>{{ $log->token_name ?? '—' }}</td>
                                    <td><code>{{ $log->method }}</code></td>
                                    <td><code>{{ $log->path }}</code></td>
                                    <td>{{ $log->status_code }}</td>
                                    <td>{{ $log->ip_address ?? '—' }}</td>
                                    <td>{{ $log->duration_ms }} ms</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>
    </div>
</x-app-layout>
