<?php

namespace Modules\Seo\Analytics\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Modules\Seo\Analytics\Services\PageClassifier;
use Modules\Seo\Analytics\Support\Settings;
use Symfony\Component\HttpFoundation\Response;

final class AnalyticsAdminController extends Controller
{
    public function __construct(
        private readonly Settings $settings,
        private readonly PageClassifier $pages,
    ) {
    }

    public function index(Request $request): View
    {
        $settings = $this->settings->current();
        $filters = $this->resolveFilters($request, $settings);
        $from = $filters['from'];
        $to = $filters['to'];
        $type = $filters['type'];

        $scoped = function () use ($from, $to, $type) {
            $query = DB::table('analytics_pageviews')->whereBetween('date', [$from, $to]);
            if ($type !== null) {
                $query->where('page_type', $type);
            }

            return $query;
        };

        $summaryRow = $scoped()
            ->selectRaw('COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors, COUNT(DISTINCT session_hash) as sessions')
            ->first();

        $todayRow = DB::table('analytics_pageviews')
            ->where('date', now()->toDateString())
            ->selectRaw('COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors')
            ->first();

        $newVisitors = 0;
        $returningVisitors = 0;
        $newSessions = 0;
        $returningSessions = 0;
        $newPageviews = 0;
        $returningPageviews = 0;

        try {
            if (Schema::hasTable('analytics_visitors')) {
                $periodStart = Carbon::parse($from)->startOfDay();
                $periodEnd = Carbon::parse($to)->endOfDay();

                // Returning = a visitor who had visited before this period or
                // returned in a later session inside the period. New = a
                // first-time visitor in this period with no returning session
                // in the period. The two sets are disjoint and sum to unique
                // visitors.
                $returningRow = $scoped()
                    ->where(function ($query) use ($periodStart): void {
                        $query->where('analytics_pageviews.visitor_type', 'returning')
                            ->orWhereExists(function ($sub) use ($periodStart): void {
                                $sub->selectRaw('1')
                                    ->from('analytics_visitors as av')
                                    ->whereColumn('av.visitor_hash', 'analytics_pageviews.visitor_hash')
                                    ->where('av.first_seen_at', '<', $periodStart);
                            });
                    })
                    ->selectRaw('COUNT(DISTINCT analytics_pageviews.visitor_hash) as c')
                    ->first();
                $newRow = $scoped()
                    ->whereExists(function ($query) use ($periodStart, $periodEnd): void {
                        $query->selectRaw('1')
                            ->from('analytics_visitors as av')
                            ->whereColumn('av.visitor_hash', 'analytics_pageviews.visitor_hash')
                            ->whereBetween('av.first_seen_at', [$periodStart, $periodEnd]);
                    })
                    ->whereNotExists(function ($query) use ($from, $to, $type): void {
                        $query->selectRaw('1')
                            ->from('analytics_pageviews as returning_view')
                            ->whereColumn('returning_view.visitor_hash', 'analytics_pageviews.visitor_hash')
                            ->whereBetween('returning_view.date', [$from, $to])
                            ->where('returning_view.visitor_type', 'returning');
                        if ($type !== null) {
                            $query->where('returning_view.page_type', $type);
                        }
                    })
                    ->selectRaw('COUNT(DISTINCT analytics_pageviews.visitor_hash) as c')
                    ->first();
                $newVisitors = (int) ($newRow->c ?? 0);
                $returningVisitors = (int) ($returningRow->c ?? 0);
            }
            if (Schema::hasColumn('analytics_pageviews', 'visitor_type')) {
                $newSessionRow = $scoped()
                    ->where('visitor_type', 'new')
                    ->selectRaw('COUNT(DISTINCT session_hash) as c')
                    ->first();
                $returningSessionRow = $scoped()
                    ->where('visitor_type', 'returning')
                    ->selectRaw('COUNT(DISTINCT session_hash) as c')
                    ->first();
                $newSessions = (int) ($newSessionRow->c ?? 0);
                $returningSessions = (int) ($returningSessionRow->c ?? 0);
                $newPageviewRow = $scoped()->where('visitor_type', 'new')->selectRaw('COUNT(*) as c')->first();
                $returningPageviewRow = $scoped()->where('visitor_type', 'returning')->selectRaw('COUNT(*) as c')->first();
                $newPageviews = (int) ($newPageviewRow->c ?? 0);
                $returningPageviews = (int) ($returningPageviewRow->c ?? 0);
            }
        } catch (\Throwable) {
            // Keep dashboard available even if the new migration has not run yet.
        }

        $summary = [
            'pageviews' => (int) ($summaryRow->pageviews ?? 0),
            'visitors' => (int) ($summaryRow->visitors ?? 0),
            'sessions' => (int) ($summaryRow->sessions ?? 0),
            'today_pageviews' => (int) ($todayRow->pageviews ?? 0),
            'today_visitors' => (int) ($todayRow->visitors ?? 0),
            'new_visitors' => $newVisitors,
            'returning_visitors' => $returningVisitors,
            'new_sessions' => $newSessions,
            'returning_sessions' => $returningSessions,
            'new_pageviews' => $newPageviews,
            'returning_pageviews' => $returningPageviews,
            'new_rate' => $summaryRow && (int) $summaryRow->visitors > 0 ? round(($newVisitors / (int) $summaryRow->visitors) * 100, 1) : 0.0,
            'returning_rate' => $summaryRow && (int) $summaryRow->visitors > 0 ? round(($returningVisitors / (int) $summaryRow->visitors) * 100, 1) : 0.0,
        ];

        $channelRows = $scoped()
            ->selectRaw('channel, COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors, COUNT(DISTINCT session_hash) as sessions')
            ->groupBy('channel')
            ->get()
            ->keyBy('channel');

        $channels = [];
        foreach (['direct', 'organic', 'referral'] as $channel) {
            $row = $channelRows->get($channel);
            $views = (int) ($row->pageviews ?? 0);
            $channels[$channel] = [
                'pageviews' => $views,
                'visitors' => (int) ($row->visitors ?? 0),
                'sessions' => (int) ($row->sessions ?? 0),
                'share' => $summary['pageviews'] > 0 ? round(($views / $summary['pageviews']) * 100, 1) : 0.0,
            ];
        }

        $hasVisitorType = Schema::hasColumn('analytics_pageviews', 'visitor_type');
        $newVisitorExpr = $hasVisitorType
            ? "COUNT(DISTINCT CASE WHEN visitor_type = 'new' THEN visitor_hash END)"
            : '0';
        $returningVisitorExpr = $hasVisitorType
            ? "COUNT(DISTINCT CASE WHEN visitor_type = 'returning' THEN visitor_hash END)"
            : '0';

        $interval = $filters['interval'];
        $bucketExpr = match ($interval) {
            'hour' => "DATE_FORMAT(visited_at, '%Y-%m-%d %H:00:00')",
            'week' => "DATE_FORMAT(DATE_SUB(date, INTERVAL WEEKDAY(date) DAY), '%Y-%m-%d')",
            'month' => "DATE_FORMAT(date, '%Y-%m-01')",
            default => 'date',
        };

        $bucketRows = $scoped()
            ->selectRaw(
                $bucketExpr.' as bucket, COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors, COUNT(DISTINCT session_hash) as sessions, '
                .$newVisitorExpr.' as new_visitors, '
                .$returningVisitorExpr.' as returning_visitors, '
                ."COUNT(DISTINCT CASE WHEN channel = 'direct' THEN session_hash END) as direct, "
                ."COUNT(DISTINCT CASE WHEN channel = 'organic' THEN session_hash END) as organic, "
                ."COUNT(DISTINCT CASE WHEN channel = 'referral' THEN session_hash END) as referral"
            )
            ->groupByRaw($bucketExpr)
            ->orderBy('bucket')
            ->get()
            ->keyBy(fn ($row): string => (string) $row->bucket);

        $daily = [];
        $emptyMetricPoint = [
            'pageviews' => 0, 'visitors' => 0, 'sessions' => 0,
            'new_visitors' => 0, 'returning_visitors' => 0,
            'direct' => 0, 'organic' => 0, 'referral' => 0,
        ];
        $makePoint = static function (string $key, string $label) use ($bucketRows, $emptyMetricPoint): array {
            $row = $bucketRows->get($key);

            return array_merge([
                'date' => $key,
                'label' => $label,
            ], $emptyMetricPoint, [
                'pageviews' => (int) ($row->pageviews ?? 0),
                'visitors' => (int) ($row->visitors ?? 0),
                'sessions' => (int) ($row->sessions ?? 0),
                'new_visitors' => (int) ($row->new_visitors ?? 0),
                'returning_visitors' => (int) ($row->returning_visitors ?? 0),
                'direct' => (int) ($row->direct ?? 0),
                'organic' => (int) ($row->organic ?? 0),
                'referral' => (int) ($row->referral ?? 0),
            ]);
        };

        if ($interval === 'hour') {
            $cursor = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->endOfDay();
            while ($cursor->lessThanOrEqualTo($end)) {
                $key = $cursor->format('Y-m-d H:00:00');
                $label = Carbon::parse($from)->equalTo(Carbon::parse($to))
                    ? $cursor->translatedFormat('H:00')
                    : $cursor->translatedFormat('M j H:00');
                $daily[] = $makePoint($key, $label);
                $cursor->addHour();
            }
        } elseif ($interval === 'week') {
            $cursor = Carbon::parse($from)->startOfWeek(Carbon::MONDAY);
            $end = Carbon::parse($to)->startOfWeek(Carbon::MONDAY);
            while ($cursor->lessThanOrEqualTo($end)) {
                $key = $cursor->toDateString();
                $daily[] = $makePoint($key, $cursor->translatedFormat('M j'));
                $cursor->addWeek();
            }
        } elseif ($interval === 'month') {
            $cursor = Carbon::parse($from)->startOfMonth();
            $end = Carbon::parse($to)->startOfMonth();
            while ($cursor->lessThanOrEqualTo($end)) {
                $key = $cursor->toDateString();
                $daily[] = $makePoint($key, $cursor->translatedFormat('M Y'));
                $cursor->addMonth();
            }
        } else {
            $cursor = Carbon::parse($from)->startOfDay();
            $end = Carbon::parse($to)->startOfDay();
            while ($cursor->lessThanOrEqualTo($end)) {
                $key = $cursor->toDateString();
                $daily[] = $makePoint($key, $cursor->translatedFormat('M j'));
                $cursor->addDay();
            }
        }

        $topPages = $scoped()
            ->selectRaw('path_hash, MAX(path) as path, MAX(page_type) as page_type, MAX(title) as title, COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors')
            ->groupBy('path_hash')
            ->orderByDesc('pageviews')
            ->limit(20)
            ->get();

        $topReferrers = $scoped()
            ->whereNotNull('referrer_host')
            ->whereIn('referrer_type', ['external', 'search', 'campaign'])
            ->selectRaw('referrer_host, COUNT(*) as pageviews, COUNT(DISTINCT session_hash) as sessions')
            ->groupBy('referrer_host')
            ->orderByDesc('pageviews')
            ->limit(15)
            ->get();

        $searchEngines = $scoped()
            ->whereNotNull('search_engine')
            ->selectRaw('search_engine, COUNT(*) as pageviews, COUNT(DISTINCT session_hash) as sessions')
            ->groupBy('search_engine')
            ->orderByDesc('pageviews')
            ->limit(10)
            ->get();

        $countries = $scoped()
            ->selectRaw('country_code, MAX(country_name) as country_name, COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors')
            ->groupBy('country_code')
            ->orderByDesc('pageviews')
            ->limit(20)
            ->get();

        $regions = $scoped()
            ->whereNotNull('region')
            ->where('region', '!=', '')
            ->selectRaw('region, MAX(country_code) as country_code, COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors')
            ->groupBy('region')
            ->orderByDesc('pageviews')
            ->limit(15)
            ->get();

        $devices = $scoped()
            ->selectRaw('device_type, COUNT(*) as pageviews, COUNT(DISTINCT visitor_hash) as visitors')
            ->groupBy('device_type')
            ->orderByDesc('pageviews')
            ->get();

        $recent = $scoped()
            ->orderByDesc('visited_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $availableTypes = array_values(array_unique(array_merge(
            $this->pages->availableTypes(),
            [$type !== null ? $type : 'page'],
            DB::table('analytics_pageviews')->distinct()->pluck('page_type')->filter()->map(static fn ($v): string => (string) $v)->all(),
        )));

        return view('analytics::admin.index', [
            'settings' => $settings,
            'filters' => $filters,
            'summary' => $summary,
            'channels' => $channels,
            'chartData' => $daily,
            'chartMetrics' => $this->chartMetrics(),
            'selectedMetrics' => $filters['metrics'],
            'topPages' => $topPages,
            'topReferrers' => $topReferrers,
            'searchEngines' => $searchEngines,
            'countries' => $countries,
            'regions' => $regions,
            'devices' => $devices,
            'recent' => $recent,
            'availableTypes' => $availableTypes,
            'exportUrl' => route('admin.plugins.analytics.export', array_filter([
                'from' => $from,
                'to' => $to,
                'type' => $type,
            ], static fn ($value): bool => $value !== null && $value !== '')),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tracking_enabled' => ['nullable', 'boolean'],
            'track_authenticated' => ['nullable', 'boolean'],
            'exclude_bots' => ['nullable', 'boolean'],
            'respect_dnt' => ['nullable', 'boolean'],
            'geo_enabled' => ['nullable', 'boolean'],
            'edge_headers_enabled' => ['nullable', 'boolean'],
            'geo_timeout_ms' => ['required', 'integer', 'min:200', 'max:5000'],
            'retention_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'dashboard_days' => ['required', 'integer', 'in:7,30,90,365,730'],
            'geo_endpoint' => ['nullable', 'string', 'max:500'],
            'geo_mmdb_path' => ['nullable', 'string', 'max:500'],
        ]);

        $endpoint = trim((string) ($data['geo_endpoint'] ?? ''));
        if ($endpoint !== '') {
            if (preg_match('#^https?://#i', $endpoint) !== 1 || ! str_contains($endpoint, '{ip}')) {
                return back()->withErrors([
                    'geo_endpoint' => __('analytics::admin.geo_endpoint_invalid'),
                ])->withInput();
            }
            if (preg_match('/\s/', $endpoint) === 1) {
                return back()->withErrors([
                    'geo_endpoint' => __('analytics::admin.geo_endpoint_invalid'),
                ])->withInput();
            }
        }

        $before = $this->settings->current();
        $newEndpoint = $endpoint === '' ? null : $endpoint;
        $newMmdb = trim((string) ($data['geo_mmdb_path'] ?? '')) ?: null;

        $this->settings->update([
            'tracking_enabled' => $request->boolean('tracking_enabled'),
            'track_authenticated' => $request->boolean('track_authenticated'),
            'exclude_bots' => $request->boolean('exclude_bots'),
            'respect_dnt' => $request->boolean('respect_dnt'),
            'geo_enabled' => $request->boolean('geo_enabled'),
            'edge_headers_enabled' => $request->boolean('edge_headers_enabled'),
            'geo_timeout_ms' => (int) $data['geo_timeout_ms'],
            'retention_days' => (int) $data['retention_days'],
            'dashboard_days' => (int) $data['dashboard_days'],
            'geo_endpoint' => $newEndpoint,
            'geo_mmdb_path' => $newMmdb,
        ], $request->user()?->id);

        if (($before['geo_endpoint'] ?? null) !== $newEndpoint || ($before['geo_mmdb_path'] ?? null) !== $newMmdb) {
            try {
                DB::table('analytics_geo_cache')->delete();
            } catch (\Throwable) {
            }
        }

        return back()->with('status', __('analytics::admin.settings_saved'));
    }

    public function export(Request $request): Response
    {
        $filters = $this->resolveFilters($request, $this->settings->current());
        $from = $filters['from'];
        $to = $filters['to'];
        $type = $filters['type'];
        $filename = 'analytics-visits-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($from, $to, $type): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'date', 'time', 'path', 'title', 'page_type', 'route_name', 'host',
                'channel', 'visitor_type', 'referrer_type', 'referrer_host', 'search_engine',
                'utm_source', 'utm_medium', 'utm_campaign',
                'country_code', 'country_name', 'region', 'city', 'geo_source',
                'device_type', 'browser', 'os', 'status_code', 'response_time_ms',
            ]);

            $query = DB::table('analytics_pageviews')
                ->whereBetween('date', [$from, $to])
                ->orderBy('date')
                ->orderBy('id');
            if ($type !== null) {
                $query->where('page_type', $type);
            }

            foreach ($query->cursor() as $row) {
                fputcsv($out, [
                    $row->date,
                    $row->visited_at,
                    $row->path,
                    $row->title,
                    $row->page_type,
                    $row->route_name,
                    $row->host,
                    $row->channel,
                    $row->visitor_type,
                    $row->referrer_type,
                    $row->referrer_host,
                    $row->search_engine,
                    $row->utm_source,
                    $row->utm_medium,
                    $row->utm_campaign,
                    $row->country_code,
                    $row->country_name,
                    $row->region,
                    $row->city,
                    $row->geo_source,
                    $row->device_type,
                    $row->browser,
                    $row->os,
                    $row->status_code,
                    $row->response_time_ms,
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array<string, array{label:string,color:string}> */
    private function chartMetrics(): array
    {
        return [
            'pageviews' => ['label' => __('analytics::admin.metric_pageviews'), 'color' => '#4285F4'],
            'visitors' => ['label' => __('analytics::admin.metric_visitors'), 'color' => '#00A886'],
            'sessions' => ['label' => __('analytics::admin.metric_sessions'), 'color' => '#F9AB00'],
            'new_visitors' => ['label' => __('analytics::admin.metric_new_visitors'), 'color' => '#A142F4'],
            'returning_visitors' => ['label' => __('analytics::admin.metric_returning_visitors'), 'color' => '#E8710A'],
            'direct' => ['label' => __('analytics::admin.metric_direct'), 'color' => '#5F6368'],
            'organic' => ['label' => __('analytics::admin.metric_organic'), 'color' => '#188038'],
            'referral' => ['label' => __('analytics::admin.metric_referral'), 'color' => '#D93025'],
        ];
    }

    /** @param array<string, mixed> $settings @return array{days:int,from:string,to:string,type:?string,custom:bool,metrics:list<string>,interval:string,warnings:list<string>} */
    private function resolveFilters(Request $request, array $settings): array
    {
        $allowedDays = [7, 30, 90, 365, 730];
        $allowedIntervals = ['hour', 'day', 'week', 'month'];
        $defaultDays = (int) ($settings['dashboard_days'] ?? 30);
        if (! in_array($defaultDays, $allowedDays, true)) {
            $defaultDays = 30;
        }
        $requestedDays = (int) $request->query('days', $defaultDays);
        $days = in_array($requestedDays, $allowedDays, true) ? $requestedDays : $defaultDays;

        $fromInput = trim((string) $request->query('from', ''));
        $toInput = trim((string) $request->query('to', ''));
        $custom = false;
        $warnings = [];
        $from = now()->subDays($days - 1)->toDateString();
        $to = now()->toDateString();

        if ($fromInput !== '' || $toInput !== '') {
            $fromDate = $this->parseDate($fromInput);
            $toDate = $this->parseDate($toInput);
            if ($fromDate !== null || $toDate !== null) {
                $fromDate ??= $toDate->copy()->subDays($days - 1);
                $toDate ??= now();
                if ($fromDate->greaterThan($toDate)) {
                    [$fromDate, $toDate] = [$toDate, $fromDate];
                }
                $now = now();
                if ($toDate->greaterThan($now)) {
                    $toDate = $now->copy();
                    $warnings[] = __('analytics::admin.future_date_clamped');
                }
                $twoYearsAgo = $toDate->copy()->subYears(2);
                if ($fromDate->lessThan($twoYearsAgo)) {
                    $fromDate = $twoYearsAgo;
                    $warnings[] = __('analytics::admin.range_max_two_years');
                }
                $from = $fromDate->toDateString();
                $to = $toDate->toDateString();
                $custom = true;
            }
        }

        $typeInput = trim((string) $request->query('type', ''));
        $type = $typeInput !== '' && preg_match('/^[a-z0-9_-]{1,40}$/', $typeInput) === 1 ? $typeInput : null;

        $metricKeys = array_keys($this->chartMetrics());
        $metricsInput = $request->query('metrics', []);
        if (is_string($metricsInput)) {
            $metricsInput = explode(',', $metricsInput);
        }
        if (! is_array($metricsInput)) {
            $metricsInput = [];
        }
        $selectedMetrics = array_values(array_intersect($metricKeys, array_map(
            static fn (mixed $value): string => trim((string) $value),
            $metricsInput,
        )));
        if ($selectedMetrics === []) {
            $selectedMetrics = ['pageviews', 'visitors', 'sessions'];
        }

        $intervalInput = strtolower(trim((string) $request->query('interval', 'day')));
        $interval = in_array($intervalInput, $allowedIntervals, true) ? $intervalInput : 'day';

        if ($interval === 'hour') {
            $rangeDays = Carbon::parse($from)->diffInDays(Carbon::parse($to));
            if ($rangeDays > 90) {
                $interval = 'day';
                $warnings[] = __('analytics::admin.hour_range_max_90');
            }
        }

        return [
            'days' => $days,
            'from' => $from,
            'to' => $to,
            'type' => $type,
            'custom' => $custom,
            'metrics' => $selectedMetrics,
            'interval' => $interval,
            'warnings' => $warnings,
        ];
    }

    private function parseDate(string $value): ?Carbon
    {
        if ($value === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('Y-m-d', $value);
            if ($date === false || $date->toDateString() !== $value) {
                return null;
            }

            return $date->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
