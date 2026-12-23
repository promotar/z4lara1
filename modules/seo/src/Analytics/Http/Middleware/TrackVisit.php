<?php

namespace Modules\Seo\Analytics\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Seo\Analytics\Services\UserAgentParser;
use Modules\Seo\Analytics\Services\VisitRecorder;
use Modules\Seo\Analytics\Support\Settings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final readonly class TrackVisit
{
    public function __construct(
        private Settings $settings,
        private UserAgentParser $agents,
        private VisitRecorder $recorder,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);
        $response = $next($request);

        try {
            if ($this->shouldTrack($request, $response)) {
                $duration = (int) round((microtime(true) - $startedAt) * 1000);
                $this->recorder->record($request, $response, $duration);
            }
        } catch (Throwable) {
            // Never disrupt the visitor experience because of analytics.
        }

        return $response;
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        $settings = $this->settings->current();
        if (! $settings['tracking_enabled']) {
            return false;
        }
        if (! $request->isMethod('GET')) {
            return false;
        }
        if ($request->expectsJson() || $request->ajax() || $request->headers->get('X-Requested-With') === 'XMLHttpRequest') {
            return false;
        }
        $purpose = strtolower((string) $request->headers->get('Purpose', ''));
        $secPurpose = strtolower((string) $request->headers->get('Sec-Purpose', ''));
        if (str_contains($purpose, 'prefetch') || str_contains($secPurpose, 'prefetch')) {
            return false;
        }
        if ((int) $response->getStatusCode() !== 200) {
            return false;
        }
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }
        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (! str_starts_with($contentType, 'text/html')) {
            return false;
        }

        $patterns = array_values(array_filter((array) config('analytics.exclude_paths', []), 'is_string'));
        if ($patterns !== [] && $request->is(...$patterns)) {
            return false;
        }

        if ($settings['respect_dnt'] && (
            $request->headers->get('DNT') === '1'
            || $request->headers->get('Sec-GPC') === '1'
        )) {
            return false;
        }

        $user = $request->user();
        if ($user !== null) {
            $isStaff = false;
            if (method_exists($user, 'hasRole')) {
                foreach (['super-admin', 'admin', 'staff', 'employee'] as $role) {
                    try {
                        if ($user->hasRole($role)) {
                            $isStaff = true;
                            break;
                        }
                    } catch (Throwable) {
                    }
                }
            }
            if ($isStaff) {
                return false;
            }
            if (! $settings['track_authenticated']) {
                return false;
            }
        }

        if ($settings['exclude_bots']) {
            $agent = $this->agents->parse($request->userAgent());
            if ($agent['is_bot']) {
                return false;
            }
        } else {
            $agent = $this->agents->parse($request->userAgent());
            if ($request->userAgent() === null || trim((string) $request->userAgent()) === '') {
                return false;
            }
        }

        return true;
    }
}
