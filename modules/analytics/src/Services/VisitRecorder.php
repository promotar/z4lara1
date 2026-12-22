<?php

namespace Modules\Analytics\Services;

use App\Platform\Core\Hooks\HookManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Analytics\Support\Settings;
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
            'visitor_hash' => hash('sha256', $visitorId),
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
