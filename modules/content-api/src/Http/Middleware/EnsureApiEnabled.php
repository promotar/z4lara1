<?php

namespace Modules\ContentApi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\ContentApi\Support\Settings;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureApiEnabled
{
    public function __construct(private Settings $settings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::ulid();
        $request->attributes->set('content_api_request_id', $requestId);
        $request->attributes->set('content_api_started_at', microtime(true));

        if (! $this->settings->enabled()) {
            return response()->json([
                'error' => [
                    'code' => 'api_disabled',
                    'message' => 'The Content API is currently disabled by the site administrator.',
                    'details' => new \stdClass(),
                ],
                'meta' => ['request_id' => $requestId],
            ], 503, [
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
                'X-Request-Id' => $requestId,
            ]);
        }

        $response = $next($request);
        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
