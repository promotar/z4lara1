<x-app-layout>
    @php
        $statusLabel = static function (?string $status): string {
            $key = 'analytics::admin.gbp_status_'.($status ?: 'pending');
            $label = __($key);
            return $label === $key ? ucfirst((string) $status) : $label;
        };
        $triggerLabel = static fn (?string $trigger): string => $trigger === 'auto'
            ? __('analytics::admin.gbp_trigger_auto')
            : __('analytics::admin.gbp_trigger_manual');
        $typeLabel = static fn (string $type): string => $type === 'product'
            ? __('analytics::admin.gbp_type_products')
            : __('analytics::admin.gbp_type_posts');
    @endphp

    <div class="ana-admin gbp-admin">
        <header class="ana-head">
            <div>
                <span class="ana-eyebrow">Visitor Analytics v{{ config('analytics.version', '3.0.0') }} · Google Business</span>
                <h1>{{ __('analytics::admin.gbp_title') }}</h1>
            </div>
            <div class="gbp-head-actions">
                <span class="ana-badge {{ ! empty($settings['connected']) ? 'is-on' : 'is-off' }}">
                    {{ __('analytics::admin.gbp_connection_status') }}:
                    {{ ! empty($settings['connected']) ? __('analytics::admin.gbp_status_connected') : __('analytics::admin.gbp_status_disconnected') }}
                </span>
            </div>
        </header>

        @if (session('status'))
            <div class="ana-notice is-success">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="ana-notice is-error">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="ana-notice is-error">{{ $errors->first() }}</div>
        @endif

        <nav class="ana-nav" aria-label="{{ __('analytics::admin.gbp_title') }}">
            <a href="#connection">{{ __('analytics::admin.gbp_connection_title') }}</a>
            <a href="#locations">{{ __('analytics::admin.gbp_locations_title') }}</a>
            <a href="#manual">{{ __('analytics::admin.gbp_manual_title') }}</a>
            <a href="#publications">{{ __('analytics::admin.gbp_recent_publications') }}</a>
        </nav>

        <section id="connection" class="ana-card">
            <div class="gbp-section-head">
                <h2>{{ __('analytics::admin.gbp_connection_title') }}</h2>
                <a href="{{ route('admin.plugins.analytics.gbp.guide') }}#credentials" class="gbp-guide-inline">{{ __('analytics::admin.gbp_guide_client_help') }}</a>
            </div>

            <form method="POST" action="{{ route('admin.plugins.analytics.gbp.settings.update') }}" class="ana-settings-form">
                @csrf
                <input type="hidden" name="enabled" value="0">
                <input type="hidden" name="auto_publish_articles" value="0">

                <div class="ana-checks">
                    <div class="ana-check">
                        <label>
                            <input type="checkbox" name="enabled" value="1" @checked(! empty($settings['enabled']))>
                            <span><strong>{{ __('analytics::admin.gbp_enabled') }}</strong></span>
                        </label>
                    </div>
                    <div class="ana-check">
                        <label>
                            <input type="checkbox" name="auto_publish_articles" value="1" @checked(! empty($settings['auto_publish_articles']))>
                            <span><strong>{{ __('analytics::admin.gbp_auto_articles') }}</strong></span>
                        </label>
                    </div>
                </div>

                <div class="ana-settings-grid">
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.gbp_client_id') }}</span>
                        <input type="text" dir="ltr" name="client_id" maxlength="255" value="{{ old('client_id', $settings['client_id'] ?? '') }}" autocomplete="off">
                    </label>
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.gbp_client_secret') }}</span>
                        <input type="password" dir="ltr" name="client_secret" maxlength="500" value="" placeholder="{{ ! empty($settings['has_client_secret']) ? __('analytics::admin.gbp_secret_saved') : __('analytics::admin.gbp_secret_placeholder') }}" autocomplete="new-password">
                    </label>
                    <label class="ana-field ana-field--wide">
                        <span>{{ __('analytics::admin.gbp_redirect_uri') }}</span>
                        <input type="text" dir="ltr" readonly value="{{ $redirectUri }}">
                    </label>
                </div>

                <div class="ana-actions gbp-actions">
                    <button type="submit" class="ana-btn">{{ __('analytics::admin.gbp_save_settings') }}</button>
                    <a href="{{ route('admin.plugins.analytics.gbp.connect') }}" class="ana-btn ana-btn--ghost">
                        {{ ! empty($settings['connected']) ? __('analytics::admin.gbp_reconnect') : __('analytics::admin.gbp_connect') }}
                    </a>
                </div>
            </form>

            @if (! empty($settings['connected']))
                <form method="POST" action="{{ route('admin.plugins.analytics.gbp.disconnect') }}" class="gbp-disconnect">
                    @csrf
                    <button type="submit" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.gbp_disconnect') }}</button>
                </form>
            @endif
        </section>

        <section id="locations" class="ana-card">
            <div class="gbp-section-head">
                <div>
                    <h2>{{ __('analytics::admin.gbp_locations_title') }}</h2>
                    <p class="ana-muted gbp-section-hint">{{ __('analytics::admin.gbp_multi_sites_hint') }}</p>
                </div>
                <span class="ana-chip">{{ count($locations) }}</span>
            </div>

            <div class="gbp-picker gbp-locations-picker">
                <div class="gbp-picker-row">
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.gbp_account_name') }}</span>
                        <input type="text" dir="ltr" id="gbp-lookup-account" maxlength="191" value="{{ old('account_name', $settings['account_name'] ?? '') }}" autocomplete="off">
                    </label>
                    <button type="button" class="ana-btn ana-btn--ghost ana-btn--small" data-gbp-load-accounts
                        data-url="{{ route('admin.plugins.analytics.gbp.accounts') }}"
                        data-loading="{{ __('analytics::admin.gbp_loading') }}"
                        data-error="{{ __('analytics::admin.gbp_not_connected') }}">{{ __('analytics::admin.gbp_load_accounts') }}</button>
                </div>
                <div class="gbp-picker-row">
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.gbp_accounts_list') }}</span>
                        <select data-gbp-accounts>
                            <option value="">{{ __('analytics::admin.gbp_select_account') }}</option>
                        </select>
                    </label>
                </div>
                <div class="gbp-picker-row gbp-picker-row--actions">
                    <button type="button" class="ana-btn ana-btn--ghost ana-btn--small" data-gbp-load-locations
                        data-url="{{ route('admin.plugins.analytics.gbp.locations') }}"
                        data-loading="{{ __('analytics::admin.gbp_loading') }}"
                        data-error="{{ __('analytics::admin.gbp_account_invalid') }}">{{ __('analytics::admin.gbp_load_locations') }}</button>
                    <button type="button" class="ana-btn ana-btn--small" data-gbp-link-selected data-loading="{{ __('analytics::admin.gbp_loading') }}" data-error-empty="{{ __('analytics::admin.gbp_no_locations_selected') }}" disabled>{{ __('analytics::admin.gbp_link_selected') }}</button>
                </div>
                <div class="gbp-location-options" data-gbp-location-options hidden></div>
                <p class="ana-muted gbp-picker-status" data-gbp-status hidden></p>
                <form method="POST" action="{{ route('admin.plugins.analytics.gbp.locations.store') }}" data-gbp-locations-form class="gbp-hidden-form" hidden>
                    @csrf
                </form>
            </div>

            <form method="POST" action="{{ route('admin.plugins.analytics.gbp.locations.store') }}" class="ana-settings-form gbp-manual-location-form">
                @csrf
                <h3>{{ __('analytics::admin.gbp_manual_location_title') }}</h3>
                <div class="ana-settings-grid">
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.gbp_account_name') }}</span>
                        <input type="text" dir="ltr" name="account_name" maxlength="191" value="{{ old('account_name', $settings['account_name'] ?? '') }}" autocomplete="off">
                    </label>
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.gbp_location_name') }}</span>
                        <input type="text" dir="ltr" name="location_name" maxlength="191" value="{{ old('location_name', '') }}" autocomplete="off">
                    </label>
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.gbp_location_title') }}</span>
                        <input type="text" name="location_title" maxlength="255" value="{{ old('location_title', '') }}" autocomplete="off">
                    </label>
                </div>
                <div class="ana-actions">
                    <button type="submit" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.gbp_add_location') }}</button>
                </div>
            </form>

            <div class="gbp-linked-locations">
                <h3>{{ __('analytics::admin.gbp_locations_title') }} <span class="ana-muted">({{ count($locations) }})</span></h3>
                @if ($locations === [])
                    <p class="ana-empty">{{ __('analytics::admin.gbp_locations_empty') }}</p>
                @else
                    <div class="ana-table-wrap">
                        <table class="ana-table gbp-table gbp-table--locations">
                            <thead>
                                <tr>
                                    <th>{{ __('analytics::admin.gbp_col_location') }}</th>
                                    <th>{{ __('analytics::admin.gbp_account_name') }}</th>
                                    <th>{{ __('analytics::admin.gbp_location_name') }}</th>
                                    <th>{{ __('analytics::admin.gbp_location_status_col') }}</th>
                                    <th>{{ __('analytics::admin.gbp_col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($locations as $location)
                                    <tr>
                                        <td>
                                            <strong>{{ $location['title'] ?: $location['location_name'] }}</strong>
                                            @if ($location['address'])
                                                <small class="ana-sub">{{ $location['address'] }}</small>
                                            @endif
                                        </td>
                                        <td><code class="ana-code" dir="ltr">{{ $location['account_name'] }}</code></td>
                                        <td><code class="ana-code" dir="ltr">{{ $location['location_name'] }}</code></td>
                                        <td>
                                            <span class="ana-chip gbp-location-status {{ $location['is_active'] ? 'is-active' : 'is-inactive' }}">
                                                {{ $location['is_active'] ? __('analytics::admin.gbp_location_active') : __('analytics::admin.gbp_location_inactive') }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="gbp-location-actions">
                                                <form method="POST" action="{{ route('admin.plugins.analytics.gbp.locations.toggle', ['location' => $location['id']]) }}">
                                                    @csrf
                                                    <button type="submit" class="ana-btn ana-btn--ghost ana-btn--small">
                                                        {{ $location['is_active'] ? __('analytics::admin.gbp_deactivate') : __('analytics::admin.gbp_activate') }}
                                                    </button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.plugins.analytics.gbp.locations.destroy', ['location' => $location['id']]) }}" onsubmit="return confirm(@js(__('analytics::admin.gbp_remove_location_confirm')))">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ana-btn ana-btn--ghost ana-btn--small gbp-remove-btn">{{ __('analytics::admin.gbp_remove_location') }}</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        <section id="manual" class="ana-card">
            <div class="gbp-section-head">
                <h2>{{ __('analytics::admin.gbp_manual_title') }}</h2>
                <div class="gbp-tabs">
                    <a href="{{ route('admin.plugins.analytics.gbp.index', ['content_type' => 'post']) }}" class="{{ $contentType === 'post' ? 'is-active' : '' }}">{{ __('analytics::admin.gbp_type_posts') }}</a>
                    <a href="{{ route('admin.plugins.analytics.gbp.index', ['content_type' => 'product']) }}" class="{{ $contentType === 'product' ? 'is-active' : '' }}">{{ __('analytics::admin.gbp_type_products') }}</a>
                </div>
            </div>

            <form method="GET" action="{{ route('admin.plugins.analytics.gbp.index') }}" class="ana-filter-form gbp-search-form">
                <input type="hidden" name="content_type" value="{{ $contentType }}">
                <label class="ana-field">
                    <span>{{ __('analytics::admin.gbp_search') }}</span>
                    <input type="text" name="search" maxlength="200" value="{{ $search }}" placeholder="{{ __('analytics::admin.gbp_search_placeholder') }}">
                </label>
                <div class="ana-filter-actions">
                    <button type="submit" class="ana-btn ana-btn--small">{{ __('analytics::admin.gbp_filter') }}</button>
                    <a href="{{ route('admin.plugins.analytics.gbp.index', ['content_type' => $contentType]) }}" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.gbp_reset') }}</a>
                </div>
            </form>

            @if ($rows->isEmpty())
                <p class="ana-empty">{{ __('analytics::admin.gbp_no_content') }}</p>
            @else
                <div class="ana-table-wrap">
                    <table class="ana-table gbp-table gbp-table--publish">
                        <thead>
                            <tr>
                                <th>{{ __('analytics::admin.gbp_col_title') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_type') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_date') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_status') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php
                                    $last = $row->last_publication ?? null;
                                    $published = $last && $last->status === 'published';
                                    $rowDate = $row->published_at ?: $row->updated_at;
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $row->title }}</strong>
                                        @if (! empty($row->slug))
                                            <small class="ana-sub" dir="ltr">{{ $row->slug }}</small>
                                        @endif
                                    </td>
                                    <td><span class="ana-chip">{{ $typeLabel($contentType) }}</span></td>
                                    <td class="ana-nowrap">{{ $rowDate ? \Carbon\Carbon::parse($rowDate)->format('Y-m-d') : '—' }}</td>
                                    <td>
                                        @if ($last)
                                            <span class="ana-chip gbp-status gbp-status--{{ $last->status }}">{{ $statusLabel($last->status) }}</span>
                                            <small class="ana-sub">{{ $triggerLabel($last->trigger_type ?? 'manual') }} · {{ $last->created_at ? \Carbon\Carbon::parse($last->created_at)->format('Y-m-d H:i') : '' }}</small>
                                            @if (! empty($last->location_title) || ! empty($last->location_name))
                                                <small class="ana-sub">{{ $last->location_title ?: $last->location_name }}</small>
                                            @endif
                                            @if (($row->publication_count ?? 0) > 1)
                                                <small class="ana-muted">{{ __('analytics::admin.gbp_publications_count', ['count' => $row->publication_count]) }}</small>
                                            @endif
                                            @if ($last->status === 'failed' && $last->error)
                                                <small class="ana-sub gbp-error">{{ \Illuminate\Support\Str::limit((string) $last->error, 140) }}</small>
                                            @endif
                                        @else
                                            <span class="ana-muted">{{ __('analytics::admin.gbp_never_published') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('admin.plugins.analytics.gbp.publish') }}" class="gbp-publish-form" data-gbp-publish-form>
                                            @csrf
                                            <input type="hidden" name="content_type" value="{{ $contentType }}">
                                            <input type="hidden" name="content_id" value="{{ $row->id }}">
                                            <button type="submit" class="ana-btn ana-btn--small" data-gbp-publish-btn data-loading="{{ __('analytics::admin.gbp_publishing') }}">
                                                {{ $published ? __('analytics::admin.gbp_republish') : __('analytics::admin.gbp_publish') }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($rows->hasPages())
                    <div class="gbp-pagination">
                        @if ($rows->onFirstPage())
                            <span class="ana-btn ana-btn--ghost ana-btn--small is-disabled">{{ __('analytics::admin.gbp_prev') }}</span>
                        @else
                            <a href="{{ $rows->previousPageUrl() }}" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.gbp_prev') }}</a>
                        @endif
                        <span class="ana-muted">{{ __('analytics::admin.gbp_page_info', ['current' => $rows->currentPage(), 'last' => $rows->lastPage(), 'total' => $rows->total()]) }}</span>
                        @if ($rows->hasMorePages())
                            <a href="{{ $rows->nextPageUrl() }}" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.gbp_next') }}</a>
                        @else
                            <span class="ana-btn ana-btn--ghost ana-btn--small is-disabled">{{ __('analytics::admin.gbp_next') }}</span>
                        @endif
                    </div>
                @endif
            @endif
        </section>

        <section id="publications" class="ana-card">
            <h2>{{ __('analytics::admin.gbp_recent_publications') }}</h2>
            @if ($recentPublications->isEmpty())
                <p class="ana-empty">{{ __('analytics::admin.gbp_no_publications') }}</p>
            @else
                <div class="ana-table-wrap">
                    <table class="ana-table gbp-table gbp-table--publications">
                        <thead>
                            <tr>
                                <th>{{ __('analytics::admin.gbp_col_published_at') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_type') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_location') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_title') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_trigger') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_status') }}</th>
                                <th>{{ __('analytics::admin.gbp_col_error') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentPublications as $publication)
                                <tr>
                                    <td class="ana-nowrap">{{ $publication->created_at ? \Carbon\Carbon::parse($publication->created_at)->format('Y-m-d H:i') : '—' }}</td>
                                    <td><span class="ana-chip">{{ $typeLabel((string) $publication->content_type) }}</span></td>
                                    <td>
                                        @if (! empty($publication->location_title) || ! empty($publication->location_name))
                                            <strong>{{ $publication->location_title ?: $publication->location_name }}</strong>
                                            @if (! empty($publication->location_name))
                                                <small class="ana-sub" dir="ltr">{{ $publication->location_name }}</small>
                                            @endif
                                        @else
                                            <span class="ana-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <strong>{{ $publication->title }}</strong>
                                        @if (! empty($publication->url) && preg_match('#^https?://#i', (string) $publication->url) === 1)
                                            <small class="ana-sub" dir="ltr"><a href="{{ $publication->url }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit((string) $publication->url, 70) }}</a></small>
                                        @endif
                                        @if (! empty($publication->google_post_name))
                                            <small class="ana-sub" dir="ltr">{{ $publication->google_post_name }}</small>
                                        @endif
                                    </td>
                                    <td><span class="ana-chip">{{ $triggerLabel((string) ($publication->trigger_type ?? 'manual')) }}</span></td>
                                    <td><span class="ana-chip gbp-status gbp-status--{{ $publication->status }}">{{ $statusLabel((string) $publication->status) }}</span></td>
                                    <td>
                                        @if (! empty($publication->error))
                                            <small class="gbp-error">{{ \Illuminate\Support\Str::limit((string) $publication->error, 180) }}</small>
                                        @else
                                            <span class="ana-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
