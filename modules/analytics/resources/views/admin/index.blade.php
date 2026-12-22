<x-app-layout>
    @php
        $typeLabel = static function (string $type): string {
            $key = 'analytics::admin.page_type_'.$type;
            $label = __($key);
            return $label === $key ? ucfirst($type) : $label;
        };
        $geoSourceLabel = static function (?string $source): string {
            if ($source === null || $source === '') {
                return '';
            }
            $key = 'analytics::admin.geo_source_'.$source;
            $label = __($key);
            return $label === $key ? $source : $label;
        };
        $channelLabel = static fn (string $channel): string => (string) __('analytics::admin.channel_'.$channel);
    @endphp

    <div class="ana-admin">
        <header class="ana-head">
            <div>
                <span class="ana-eyebrow">Visitor Analytics v{{ config('analytics.version', '1.0.0') }}</span>
                <h1>{{ __('analytics::admin.title') }}</h1>
                <p>{{ __('analytics::admin.subtitle') }}</p>
            </div>
            <span class="ana-badge {{ ! empty($settings['tracking_enabled']) ? 'is-on' : 'is-off' }}">
                {{ ! empty($settings['tracking_enabled']) ? __('analytics::admin.status_on') : __('analytics::admin.status_off') }}
            </span>
        </header>

        @if (session('status'))
            <div class="ana-notice is-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="ana-notice is-error">{{ $errors->first() }}</div>
        @endif
        @foreach (($filters['warnings'] ?? []) as $warning)
            <div class="ana-notice is-info">{{ $warning }}</div>
        @endforeach

        <nav class="ana-nav" aria-label="{{ __('analytics::admin.title') }}">
            <a href="#overview">{{ __('analytics::admin.nav_overview') }}</a>
            <a href="#traffic-chart">{{ __('analytics::admin.nav_chart') }}</a>
            <a href="#traffic">{{ __('analytics::admin.nav_traffic') }}</a>
            <a href="#audience">{{ __('analytics::admin.nav_audience') }}</a>
            <a href="#recent">{{ __('analytics::admin.nav_recent') }}</a>
            <a href="#settings">{{ __('analytics::admin.nav_settings') }}</a>
        </nav>

        <section class="ana-card ana-chart-card" id="traffic-chart">
            <div class="ana-chart-head">
                <div>
                    <h2>{{ __('analytics::admin.chart_title') }}</h2>
                    <p>{{ __('analytics::admin.chart_hint') }}</p>
                </div>
            </div>

            <form method="GET" action="{{ route('admin.plugins.analytics.index') }}" class="ana-metric-form" data-ana-metric-form>
                <input type="hidden" name="days" value="{{ $filters['days'] }}">
                <input type="hidden" name="interval" value="{{ $filters['interval'] }}">
                @if ($filters['custom'])
                    <input type="hidden" name="from" value="{{ $filters['from'] }}">
                    <input type="hidden" name="to" value="{{ $filters['to'] }}">
                @endif
                @if ($filters['type'])
                    <input type="hidden" name="type" value="{{ $filters['type'] }}">
                @endif
                <div class="ana-metric-toggles">
                    @foreach ($chartMetrics as $metricKey => $metric)
                        <label class="ana-metric-toggle" style="--metric-color: {{ $metric['color'] }}">
                            <input type="checkbox" name="metrics[]" value="{{ $metricKey }}" @checked(in_array($metricKey, $selectedMetrics, true)) data-ana-metric>
                            <span class="ana-metric-dot" aria-hidden="true"></span>
                            <span class="ana-metric-name">{{ $metric['label'] }}</span>
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="ana-btn ana-btn--ghost ana-btn--small ana-metric-apply">{{ __('analytics::admin.apply_metrics') }}</button>
            </form>

            <div class="ana-chart-wrap" data-ana-chart>
                <svg class="ana-chart-svg" viewBox="0 0 960 340" role="img" aria-label="{{ __('analytics::admin.chart_title') }}"></svg>
                <div class="ana-chart-tooltip" data-ana-chart-tooltip hidden></div>
                <noscript><p class="ana-empty">{{ __('analytics::admin.no_js_chart') }}</p></noscript>
            </div>
            <script type="application/json" id="ana-chart-config">{!! json_encode([
                'title' => __('analytics::admin.chart_title'),
                'data' => $chartData,
                'metrics' => $chartMetrics,
                'selected' => $selectedMetrics,
                'noData' => __('analytics::admin.no_data'),
                'noMetrics' => __('analytics::admin.no_metrics_selected'),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
        </section>


        <section id="overview" class="ana-card ana-filter-card">
            <form method="GET" action="{{ route('admin.plugins.analytics.index') }}" class="ana-filter-form">
                <label class="ana-field">
                    <span>{{ __('analytics::admin.filter_period') }}</span>
                    <select name="days">
                        @foreach ([7, 30, 90, 365, 730] as $dayOption)
                            <option value="{{ $dayOption }}" @selected((int) $filters['days'] === $dayOption && ! $filters['custom'])>{{ __('analytics::admin.days_'.$dayOption) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="ana-field">
                    <span>{{ __('analytics::admin.from_date') }}</span>
                    <input type="date" name="from" max="{{ now()->toDateString() }}" value="{{ $filters['custom'] ? $filters['from'] : '' }}">
                    <small>{{ __('analytics::admin.date_range_hint') }}</small>
                </label>
                <label class="ana-field">
                    <span>{{ __('analytics::admin.to_date') }}</span>
                    <input type="date" name="to" max="{{ now()->toDateString() }}" value="{{ $filters['custom'] ? $filters['to'] : '' }}">
                </label>
                <label class="ana-field">
                    <span>{{ __('analytics::admin.interval') }}</span>
                    <select name="interval">
                        @foreach (['hour', 'day', 'week', 'month'] as $intervalOption)
                            <option value="{{ $intervalOption }}" @selected($filters['interval'] === $intervalOption)>{{ __('analytics::admin.interval_'.$intervalOption) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="ana-field">
                    <span>{{ __('analytics::admin.page_type') }}</span>
                    <select name="type">
                        <option value="">{{ __('analytics::admin.all_types') }}</option>
                        @foreach ($availableTypes as $availableType)
                            <option value="{{ $availableType }}" @selected($filters['type'] === $availableType)>{{ $typeLabel((string) $availableType) }}</option>
                        @endforeach
                    </select>
                </label>
                @foreach ($selectedMetrics as $metricKey)
                    <input type="hidden" name="metrics[]" value="{{ $metricKey }}">
                @endforeach
                <div class="ana-filter-actions">
                    <button type="submit" class="ana-btn">{{ __('analytics::admin.apply_filter') }}</button>
                    <a href="{{ route('admin.plugins.analytics.index', ['days' => $filters['days']]) }}" class="ana-btn ana-btn--ghost">{{ __('analytics::admin.reset_filter') }}</a>
                    <a href="{{ $exportUrl }}" class="ana-btn ana-btn--ghost">{{ __('analytics::admin.export_csv') }}</a>
                </div>
            </form>
            <p class="ana-muted ana-period">{{ __('analytics::admin.showing_period', ['from' => $filters['from'], 'to' => $filters['to']]) }} · {{ __('analytics::admin.interval_'.$filters['interval']) }}</p>
        </section>

        <div class="ana-stats">
            <div class="ana-stat">
                <span>{{ __('analytics::admin.summary_views') }}</span>
                <strong>{{ number_format($summary['pageviews']) }}</strong>
            </div>
            <div class="ana-stat">
                <span>{{ __('analytics::admin.summary_visitors') }}</span>
                <strong>{{ number_format($summary['visitors']) }}</strong>
            </div>
            <div class="ana-stat">
                <span>{{ __('analytics::admin.summary_new_visitors') }}</span>
                <strong>{{ number_format($summary['new_visitors']) }}</strong>
                <small class="ana-sub">{{ number_format((float) $summary['new_rate'], 1) }}%</small>
            </div>
            <div class="ana-stat">
                <span>{{ __('analytics::admin.summary_returning_visitors') }}</span>
                <strong>{{ number_format($summary['returning_visitors']) }}</strong>
                <small class="ana-sub">{{ number_format((float) $summary['returning_rate'], 1) }}%</small>
            </div>
            <div class="ana-stat">
                <span>{{ __('analytics::admin.summary_sessions') }}</span>
                <strong>{{ number_format($summary['sessions']) }}</strong>
            </div>
            <div class="ana-stat">
                <span>{{ __('analytics::admin.summary_today_views') }}</span>
                <strong>{{ number_format($summary['today_pageviews']) }}</strong>
            </div>
            <div class="ana-stat">
                <span>{{ __('analytics::admin.summary_today_visitors') }}</span>
                <strong>{{ number_format($summary['today_visitors']) }}</strong>
            </div>
        </div>

        @if ($summary['pageviews'] === 0)
            <div class="ana-notice is-info">{{ __('analytics::admin.no_data') }}</div>
        @endif

        <section class="ana-card">
            <h2>{{ __('analytics::admin.channels_title') }}</h2>
            <p>{{ __('analytics::admin.channels_hint') }}</p>
            <div class="ana-channels">
                @foreach (['direct', 'organic', 'referral'] as $channelKey)
                    @php $channel = $channels[$channelKey]; @endphp
                    <div class="ana-channel ana-channel--{{ $channelKey }}">
                        <div class="ana-channel-head">
                            <strong>{{ $channelLabel($channelKey) }}</strong>
                            <span>{{ number_format((float) $channel['share'], 1) }}%</span>
                        </div>
                        <div class="ana-channel-bar"><i style="width: {{ max(0, min(100, (float) $channel['share'])) }}%"></i></div>
                        <dl class="ana-channel-stats">
                            <div><dt>{{ __('analytics::admin.channel_views') }}</dt><dd>{{ number_format($channel['pageviews']) }}</dd></div>
                            <div><dt>{{ __('analytics::admin.channel_visitors') }}</dt><dd>{{ number_format($channel['visitors']) }}</dd></div>
                            <div><dt>{{ __('analytics::admin.channel_sessions') }}</dt><dd>{{ number_format($channel['sessions']) }}</dd></div>
                        </dl>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="ana-card">
            <h2>{{ __('analytics::admin.visitor_breakdown_title') }}</h2>
            <p>{{ __('analytics::admin.visitor_breakdown_hint') }}</p>
            <div class="ana-channels">
                <div class="ana-channel ana-channel--new">
                    <div class="ana-channel-head">
                        <strong>{{ __('analytics::admin.visitor_new') }}</strong>
                        <span>{{ number_format((float) $summary['new_rate'], 1) }}%</span>
                    </div>
                    <div class="ana-channel-bar"><i style="width: {{ max(0, min(100, (float) $summary['new_rate'])) }}%"></i></div>
                    <dl class="ana-channel-stats">
                        <div><dt>{{ __('analytics::admin.col_visitors') }}</dt><dd>{{ number_format($summary['new_visitors']) }}</dd></div>
                        <div><dt>{{ __('analytics::admin.col_sessions') }}</dt><dd>{{ number_format($summary['new_sessions']) }}</dd></div>
                        <div><dt>{{ __('analytics::admin.col_pageviews') }}</dt><dd>{{ number_format($summary['new_pageviews']) }}</dd></div>
                    </dl>
                </div>
                <div class="ana-channel ana-channel--returning">
                    <div class="ana-channel-head">
                        <strong>{{ __('analytics::admin.visitor_returning') }}</strong>
                        <span>{{ number_format((float) $summary['returning_rate'], 1) }}%</span>
                    </div>
                    <div class="ana-channel-bar"><i style="width: {{ max(0, min(100, (float) $summary['returning_rate'])) }}%"></i></div>
                    <dl class="ana-channel-stats">
                        <div><dt>{{ __('analytics::admin.col_visitors') }}</dt><dd>{{ number_format($summary['returning_visitors']) }}</dd></div>
                        <div><dt>{{ __('analytics::admin.col_sessions') }}</dt><dd>{{ number_format($summary['returning_sessions']) }}</dd></div>
                        <div><dt>{{ __('analytics::admin.col_pageviews') }}</dt><dd>{{ number_format($summary['returning_pageviews']) }}</dd></div>
                    </dl>
                </div>
            </div>
        </section>

        <div class="ana-grid" id="traffic">
            <section class="ana-card">
                <h2>{{ __('analytics::admin.top_pages_title') }}</h2>
                <p>{{ __('analytics::admin.top_pages_hint') }}</p>
                @if ($topPages->isEmpty())
                    <p class="ana-empty">{{ __('analytics::admin.no_data') }}</p>
                @else
                    <div class="ana-table-wrap">
                        <table class="ana-table">
                            <thead>
                                <tr>
                                    <th>{{ __('analytics::admin.page_path') }}</th>
                                    <th>{{ __('analytics::admin.page_type_col') }}</th>
                                    <th>{{ __('analytics::admin.views') }}</th>
                                    <th>{{ __('analytics::admin.visitors') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($topPages as $page)
                                    <tr>
                                        <td>
                                            <code class="ana-path">{{ $page->path }}</code>
                                            @if ($page->title)
                                                <small class="ana-sub">{{ $page->title }}</small>
                                            @endif
                                        </td>
                                        <td><span class="ana-chip">{{ $typeLabel((string) ($page->page_type ?? 'other')) }}</span></td>
                                        <td>{{ number_format((int) $page->pageviews) }}</td>
                                        <td>{{ number_format((int) $page->visitors) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="ana-grid" id="audience">
            <section class="ana-card">
                <h2>{{ __('analytics::admin.referrers_title') }}</h2>
                <p>{{ __('analytics::admin.referrers_hint') }}</p>
                @if ($topReferrers->isEmpty())
                    <p class="ana-empty">{{ __('analytics::admin.no_referrers') }}</p>
                @else
                    <div class="ana-table-wrap">
                        <table class="ana-table">
                            <thead>
                                <tr>
                                    <th>{{ __('analytics::admin.referrer_domain') }}</th>
                                    <th>{{ __('analytics::admin.views') }}</th>
                                    <th>{{ __('analytics::admin.sessions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($topReferrers as $referrer)
                                    <tr>
                                        <td dir="ltr" class="ana-ltr">{{ $referrer->referrer_host }}</td>
                                        <td>{{ number_format((int) $referrer->pageviews) }}</td>
                                        <td>{{ number_format((int) $referrer->sessions) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($searchEngines->isNotEmpty())
                    <h3 class="ana-subtitle">{{ __('analytics::admin.search_engines_title') }}</h3>
                    <div class="ana-table-wrap">
                        <table class="ana-table">
                            <thead>
                                <tr>
                                    <th>{{ __('analytics::admin.engine') }}</th>
                                    <th>{{ __('analytics::admin.views') }}</th>
                                    <th>{{ __('analytics::admin.sessions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($searchEngines as $engine)
                                    <tr>
                                        <td>{{ $engine->search_engine }}</td>
                                        <td>{{ number_format((int) $engine->pageviews) }}</td>
                                        <td>{{ number_format((int) $engine->sessions) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ana-card">
                <h2>{{ __('analytics::admin.countries_title') }}</h2>
                <p>{{ __('analytics::admin.countries_hint') }}</p>
                @php
                    $hasGeo = collect($countries)->contains(fn ($row) => $row->country_code !== null || $row->country_name !== null);
                @endphp
                @if (! $hasGeo)
                    <p class="ana-empty">{{ __('analytics::admin.no_geo') }}</p>
                @else
                    <div class="ana-table-wrap">
                        <table class="ana-table">
                            <thead>
                                <tr>
                                    <th>{{ __('analytics::admin.country') }}</th>
                                    <th>{{ __('analytics::admin.views') }}</th>
                                    <th>{{ __('analytics::admin.visitors') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($countries as $country)
                                    @if ($country->country_code !== null || $country->country_name !== null)
                                        <tr>
                                            <td>
                                                {{ $country->country_name ?: $country->country_code }}
                                                @if ($country->country_code && $country->country_name && $country->country_code !== $country->country_name)
                                                    <small class="ana-sub">{{ $country->country_code }}</small>
                                                @endif
                                            </td>
                                            <td>{{ number_format((int) $country->pageviews) }}</td>
                                            <td>{{ number_format((int) $country->visitors) }}</td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($regions->isNotEmpty())
                    <h3 class="ana-subtitle">{{ __('analytics::admin.regions_title') }}</h3>
                    <div class="ana-table-wrap">
                        <table class="ana-table">
                            <thead>
                                <tr>
                                    <th>{{ __('analytics::admin.region') }}</th>
                                    <th>{{ __('analytics::admin.views') }}</th>
                                    <th>{{ __('analytics::admin.visitors') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($regions as $region)
                                    <tr>
                                        <td>{{ $region->region }}@if ($region->country_code) <small class="ana-sub">{{ $region->country_code }}</small>@endif</td>
                                        <td>{{ number_format((int) $region->pageviews) }}</td>
                                        <td>{{ number_format((int) $region->visitors) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            <section class="ana-card">
                <h2>{{ __('analytics::admin.devices_title') }}</h2>
                @if ($devices->isEmpty())
                    <p class="ana-empty">{{ __('analytics::admin.no_data') }}</p>
                @else
                    <div class="ana-table-wrap">
                        <table class="ana-table">
                            <thead>
                                <tr>
                                    <th>{{ __('analytics::admin.device') }}</th>
                                    <th>{{ __('analytics::admin.views') }}</th>
                                    <th>{{ __('analytics::admin.visitors') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($devices as $device)
                                    <tr>
                                        <td>{{ __('analytics::admin.device_'.($device->device_type ?: 'other')) }}</td>
                                        <td>{{ number_format((int) $device->pageviews) }}</td>
                                        <td>{{ number_format((int) $device->visitors) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <section id="recent" class="ana-card">
            <h2>{{ __('analytics::admin.recent_title') }}</h2>
            <p>{{ __('analytics::admin.recent_hint') }}</p>
            @if ($recent->isEmpty())
                <p class="ana-empty">{{ __('analytics::admin.no_recent') }}</p>
            @else
                <div class="ana-table-wrap ana-table-scroll">
                    <table class="ana-table ana-table--wide">
                        <thead>
                            <tr>
                                <th>{{ __('analytics::admin.time') }}</th>
                                <th>{{ __('analytics::admin.path') }}</th>
                                <th>{{ __('analytics::admin.type') }}</th>
                                <th>{{ __('analytics::admin.channel') }}</th>
                                <th>{{ __('analytics::admin.col_visitor') }}</th>
                                <th>{{ __('analytics::admin.referrer') }}</th>
                                <th>{{ __('analytics::admin.location') }}</th>
                                <th>{{ __('analytics::admin.device_browser') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recent as $visit)
                                <tr>
                                    <td class="ana-nowrap">{{ \Carbon\Carbon::parse($visit->visited_at)->format('Y-m-d H:i') }}</td>
                                    <td>
                                        <code class="ana-path">{{ $visit->path }}</code>
                                        @if ($visit->title)
                                            <small class="ana-sub">{{ $visit->title }}</small>
                                        @endif
                                    </td>
                                    <td><span class="ana-chip">{{ $typeLabel((string) ($visit->page_type ?: 'other')) }}</span></td>
                                    <td><span class="ana-chip ana-chip--{{ $visit->channel }}">{{ $channelLabel((string) $visit->channel) }}</span></td>
                                    <td>
                                        <span class="ana-chip ana-chip--{{ ($visit->visitor_type ?? 'new') === 'returning' ? 'returning' : 'new' }}">
                                            {{ ($visit->visitor_type ?? 'new') === 'returning' ? __('analytics::admin.visitor_returning') : __('analytics::admin.visitor_new') }}
                                        </span>
                                    </td>
                                    <td>
                                        @if ($visit->referrer_host)
                                            <span dir="ltr">{{ $visit->referrer_host }}</span>
                                            @if ($visit->search_engine)
                                                <small class="ana-sub">{{ $visit->search_engine }}</small>
                                            @endif
                                        @else
                                            <span class="ana-muted">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($visit->country_name || $visit->country_code || $visit->region)
                                            {{ $visit->country_name ?: $visit->country_code }}@if ($visit->region) — {{ $visit->region }}@endif
                                            @if ($visit->geo_source)
                                                <small class="ana-sub">{{ $geoSourceLabel((string) $visit->geo_source) }}</small>
                                            @endif
                                        @else
                                            <span class="ana-muted">{{ __('analytics::admin.unknown') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        {{ __('analytics::admin.device_'.($visit->device_type ?: 'other')) }} · {{ $visit->browser }} · {{ $visit->os }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section id="settings" class="ana-card">
            <h2>{{ __('analytics::admin.settings_title') }}</h2>
            <p>{{ __('analytics::admin.settings_hint') }}</p>

            <form method="POST" action="{{ route('admin.plugins.analytics.settings.update') }}" class="ana-settings-form">
                @csrf
                <div class="ana-checks">
                    @foreach ([
                        'tracking_enabled' => ['label' => 'tracking_enabled', 'hint' => 'tracking_enabled_hint'],
                        'track_authenticated' => ['label' => 'track_authenticated', 'hint' => 'track_authenticated_hint'],
                        'exclude_bots' => ['label' => 'exclude_bots', 'hint' => 'exclude_bots_hint'],
                        'respect_dnt' => ['label' => 'respect_dnt', 'hint' => 'respect_dnt_hint'],
                        'geo_enabled' => ['label' => 'geo_enabled', 'hint' => 'geo_enabled_hint'],
                        'edge_headers_enabled' => ['label' => 'edge_headers_enabled', 'hint' => 'edge_headers_hint'],
                    ] as $settingKey => $meta)
                        <div class="ana-check">
                            <input type="hidden" name="{{ $settingKey }}" value="0">
                            <label>
                                <input type="checkbox" name="{{ $settingKey }}" value="1" @checked(! empty($settings[$settingKey]))>
                                <span>
                                    <strong>{{ __('analytics::admin.'.$meta['label']) }}</strong>
                                    <small>{{ __('analytics::admin.'.$meta['hint']) }}</small>
                                </span>
                            </label>
                        </div>
                    @endforeach
                </div>

                <div class="ana-settings-grid">
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.geo_timeout_ms') }}</span>
                        <input type="number" name="geo_timeout_ms" min="200" max="5000" value="{{ (int) $settings['geo_timeout_ms'] }}" required>
                        <small>{{ __('analytics::admin.geo_timeout_hint') }}</small>
                    </label>
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.retention_days') }}</span>
                        <input type="number" name="retention_days" min="0" max="3650" value="{{ (int) $settings['retention_days'] }}" required>
                        <small>{{ __('analytics::admin.retention_days_hint') }}</small>
                    </label>
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.dashboard_days') }}</span>
                        <select name="dashboard_days" required>
                            @foreach ([7, 30, 90, 365, 730] as $dayOption)
                                <option value="{{ $dayOption }}" @selected((int) $settings['dashboard_days'] === $dayOption)>{{ __('analytics::admin.days_'.$dayOption) }}</option>
                            @endforeach
                        </select>
                        <small>{{ __('analytics::admin.dashboard_days_hint') }}</small>
                    </label>
                    <label class="ana-field">
                        <span>{{ __('analytics::admin.geo_endpoint') }}</span>
                        <input type="text" dir="ltr" name="geo_endpoint" maxlength="500" value="{{ $settings['geo_endpoint'] ?? '' }}" placeholder="{ip}">
                        <small>{{ __('analytics::admin.geo_endpoint_hint') }}</small>
                    </label>
                    <label class="ana-field ana-field--wide">
                        <span>{{ __('analytics::admin.geo_mmdb_path') }}</span>
                        <input type="text" dir="ltr" name="geo_mmdb_path" maxlength="500" value="{{ $settings['geo_mmdb_path'] ?? '' }}">
                        <small>{{ __('analytics::admin.geo_mmdb_hint') }}</small>
                    </label>
                </div>

                <div class="ana-actions">
                    <button type="submit" class="ana-btn">{{ __('analytics::admin.save_settings') }}</button>
                </div>
            </form>

            <div class="ana-info-box">
                <h3>{{ __('analytics::admin.privacy_title') }}</h3>
                <p>{{ __('analytics::admin.privacy_hint') }}</p>
                <p class="ana-muted">{{ __('analytics::admin.prune_hint') }}</p>
            </div>
        </section>
    </div>
</x-app-layout>
