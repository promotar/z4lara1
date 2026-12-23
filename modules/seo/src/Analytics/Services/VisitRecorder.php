<?php

namespace Modules\Seo\Analytics\Services;

use App\Platform\Core\Hooks\HookManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Seo\Analytics\Support\Settings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class VisitRecorder
{
    public function __construct(
        private readonly Settings $settings,
        private readonly SourceClassifier $sources,
        private readonly PageClassifier $pages,
        private readonly UserAgentParser $agents,
        private readonly GeoResolver $geo,
    ) {
    }

    public function record(Request $request, Response $response, int $durationMs): void
    {
        if (! Schema::hasTable('analytics_pageviews')) {
            return;
        }

        $now = now();
        $cookieConfig = (array) config('analytics.cookie', []);
        $cookieName = (string) ($cookieConfig['name'] ?? 'z4_analytics_vid');
        $cookieMinutes = (int) ($cookieConfig['minutes'] ?? 1051200);

        $visitorId = $request->cookie($cookieName);
        if (! is_string($visitorId) || preg_match('/^[a-f0-9-]{20,64}$/i', $visitorId) !== 1) {
            $visitorId = (string) Str::uuid();
            $response->headers->setCookie(cookie(
                $cookieName,
                $visitorId,
                $cookieMinutes,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'lax',
            ));
        }

        $sessionId = $request->hasSession() ? (string) $request->session()->getId() : '';
        if ($sessionId === '') {
            $sessionId = $visitorId.'|'.$now->toDateString();
        }

        $sessionChannel = null;
        if ($request->hasSession()) {
            $existingChannel = $request->session()->get('analytics.channel');
            $sessionChannel = is_string($existingChannel) ? $existingChannel : null;
        }

        $source = $this->sources->classify($request, $sessionChannel);
        if ($request->hasSession()) {
            $request->session()->put('analytics.channel', $source['channel']);
        }

        $page = $this->pages->classify($request);
        $userAgent = $request->userAgent();
        $agent = $this->agents->parse($userAgent);
        $settings = $this->settings->current();
        $geo = ($agent['is_bot'] || ! $settings['geo_enabled'])
            ? ['country_code' => null, 'country_name' => null, 'region' => null, 'city' => null, 'source' => 'skipped']
            : $this->geo->resolve($request->ip(), $request);

        $path = '/'.ltrim(rawurldecode($request->path()), '/');
        if ($path !== '/' && str_ends_with($path, '/')) {
            // Keep the stored path stable for analysis.
            $path = rtrim($path, '/') ?: '/';
        }
        $path = mb_substr($path, 0, 2048, 'UTF-8');

        $user = $request->user();
        $userId = $user !== null ? $user->getAuthIdentifier() : null;

        $visitorHash = hash('sha256', $visitorId);
        $visitorType = $this->resolveVisitorType($request, $visitorHash, $now);

        $row = [
            'public_id' => (string) Str::ulid(),
            'visited_at' => $now,
            'date' => $now->toDateString(),
            'path' => $path,
            'path_hash' => hash('sha256', $path),
            'route_name' => $request->route()?->getName() !== null
                ? mb_substr((string) $request->route()?->getName(), 0, 191)
                : null,
            'page_type' => $page['page_type'],
            'subject_id' => $page['subject_id'],
            'title' => $this->extractTitle($response),
            'host' => mb_strtolower(mb_substr((string) $request->getHost(), 0, 191)),
            'referrer_url' => $source['referrer_url'],
            'referrer_host' => $source['referrer_host'],
            'referrer_type' => $source['referrer_type'],
            'channel' => $source['channel'],
            'search_engine' => $source['search_engine'],
            'search_query' => $source['search_query'],
            'utm_source' => $source['utm_source'],
            'utm_medium' => $source['utm_medium'],
            'utm_campaign' => $source['utm_campaign'],
            'visitor_hash' => $visitorHash,
            'visitor_type' => $visitorType,
            'session_hash' => hash('sha256', $sessionId),
            'user_id' => $userId !== null ? (int) $userId : null,
            'ip_hash' => $this->hashIp($request->ip()),
            'country_code' => $geo['country_code'],
            'country_name' => $geo['country_name'],
            'region' => $geo['region'],
            'city' => $geo['city'],
            'geo_source' => $geo['source'],
            'device_type' => $agent['device_type'],
            'browser' => $agent['browser'],
            'os' => $agent['os'],
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 500) : null,
            'status_code' => $response->getStatusCode(),
            'response_time_ms' => max(0, $durationMs),
            'created_at' => $now,
        ];

        try {
            DB::table('analytics_pageviews')->insert($row);
            if (app()->bound(HookManager::class)) {
                try {
                    app(HookManager::class)->doAction('analytics.recorded', $row);
                } catch (Throwable) {
                }
            }
        } catch (Throwable) {
            // Analytics must never break or slow down a page response.
        }
    }

    /**
     * Classify the current visit/session as new or returning and maintain the
     * lightweight analytics_visitors first/last seen index.
     */
    private function resolveVisitorType(Request $request, string $visitorHash, $now): string
    {
        $hasSession = $request->hasSession();
        $sessionCounted = $hasSession && (bool) $request->session()->get('analytics.session_counted', false);
        $hasVisitors = Schema::hasTable('analytics_visitors');
        $existing = null;
        if ($hasVisitors) {
            try {
                $existing = DB::table('analytics_visitors')->where('visitor_hash', $visitorHash)->first();
            } catch (Throwable) {
                $existing = null;
            }
        }

        if (! $sessionCounted) {
            $returning = $existing !== null;
            $legacyFirstSeen = null;
            $legacyVisits = 0;
            $legacyPageviews = 0;

            if (! $returning && Schema::hasTable('analytics_pageviews')) {
                try {
                    $legacy = DB::table('analytics_pageviews')
                        ->where('visitor_hash', $visitorHash)
                        ->selectRaw('MIN(visited_at) as first_seen, COUNT(*) as total, COUNT(DISTINCT session_hash) as visits')
                        ->first();
                    if ($legacy !== null && (int) $legacy->total > 0) {
                        $returning = true;
                        $legacyFirstSeen = $legacy->first_seen;
                        $legacyVisits = (int) $legacy->visits;
                        $legacyPageviews = (int) $legacy->total;
                    }
                } catch (Throwable) {
                }
            }

            $visitorType = $returning ? 'returning' : 'new';

            if ($hasVisitors) {
                try {
                    if ($existing === null) {
                        $firstSeen = $returning && $legacyFirstSeen ? $legacyFirstSeen : $now;
                        DB::table('analytics_visitors')->insert([
                            'visitor_hash' => $visitorHash,
                            'first_seen_at' => $firstSeen,
                            'last_seen_at' => $now,
                            'visits_count' => max(1, $legacyVisits + ($returning ? 1 : 0)),
                            'pageviews_count' => $legacyPageviews + 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } else {
                        DB::table('analytics_visitors')->where('id', $existing->id)->update([
                            'visits_count' => DB::raw('visits_count + 1'),
                            'pageviews_count' => DB::raw('pageviews_count + 1'),
                            'last_seen_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                } catch (Throwable) {
                    try {
                        DB::table('analytics_visitors')->where('visitor_hash', $visitorHash)->update([
                            'pageviews_count' => DB::raw('pageviews_count + 1'),
                            'last_seen_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } catch (Throwable) {
                    }
                }
            }

            if ($hasSession) {
                $request->session()->put('analytics.visitor_type', $visitorType);
                $request->session()->put('analytics.session_counted', true);
            }

            return $visitorType;
        }

        $visitorType = $hasSession ? (string) $request->session()->get('analytics.visitor_type', '') : '';
        if (! in_array($visitorType, ['new', 'returning'], true)) {
            $visitorType = $existing !== null ? 'returning' : 'new';
        }

        if ($hasVisitors) {
            try {
                if ($existing === null) {
                    DB::table('analytics_visitors')->insert([
                        'visitor_hash' => $visitorHash,
                        'first_seen_at' => $now,
                        'last_seen_at' => $now,
                        'visits_count' => 1,
                        'pageviews_count' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('analytics_visitors')->where('id', $existing->id)->update([
                        'pageviews_count' => DB::raw('pageviews_count + 1'),
                        'last_seen_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            } catch (Throwable) {
            }
        }

        if ($hasSession) {
            $request->session()->put('analytics.visitor_type', $visitorType);
        }

        return $visitorType;
    }

    private function extractTitle(Response $response): ?string
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return null;
        }

        try {
            $content = $response->getContent();
            if (! is_string($content) || $content === '') {
                return null;
            }
            if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $content, $matches) !== 1) {
                return null;
            }
            $title = html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $title = preg_replace('/\s+/u', ' ', $title) ?? $title;
            $title = trim($title);

            return $title !== '' ? mb_substr($title, 0, 255, 'UTF-8') : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function hashIp(?string $ip): ?string
    {
        $ip = trim((string) $ip);
        if ($ip === '') {
            return null;
        }
        $key = (string) config('app.key', '');

        return $key !== '' ? hash_hmac('sha256', $ip, $key) : hash('sha256', $ip);
    }
}
