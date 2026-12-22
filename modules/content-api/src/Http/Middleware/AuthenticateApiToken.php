<?php

namespace Modules\ContentApi\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Modules\ContentApi\Support\Settings;
use Modules\ContentApi\Support\TokenService;
use Symfony\Component\HttpFoundation\Response;

final readonly class AuthenticateApiToken
{
    public function __construct(
        private TokenService $tokens,
        private Settings $settings,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) $request->attributes->get('content_api_request_id', '');
        $plain = $request->bearerToken();
        if (! is_string($plain) || trim($plain) === '') {
            $alternate = $request->header('X-API-Key');
            $plain = is_string($alternate) ? trim($alternate) : '';
        } else {
            $plain = trim($plain);
        }

        if ($plain === '') {
            return $this->error('authentication_required', 'Send an API token using the Authorization: Bearer <token> header.', 401, $requestId, [
                'WWW-Authenticate' => 'Bearer',
            ]);
        }

        $token = $this->tokens->findActive($plain);
        if ($token === null) {
            return $this->error('invalid_token', 'The API token is invalid, expired or revoked.', 401, $requestId, [
                'WWW-Authenticate' => 'Bearer error="invalid_token"',
            ]);
        }

        $limit = (int) ($this->settings->current()['rate_limit_per_minute'] ?? 120);
        $key = 'content-api:token:'.$token->id;

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $retryAfter = max(1, RateLimiter::availableIn($key));

            return $this->error('rate_limited', 'Too many API requests. Please retry later.', 429, $requestId, [
                'Retry-After' => (string) $retryAfter,
                'X-RateLimit-Limit' => (string) $limit,
                'X-RateLimit-Remaining' => '0',
            ]);
        }

        RateLimiter::hit($key, 60);
        $remaining = max(0, $limit - RateLimiter::attempts($key));

        $request->attributes->set('content_api_token', $token);
        $request->attributes->set('content_api_rate_limit', $limit);
        $request->attributes->set('content_api_rate_remaining', $remaining);

        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', (string) $remaining);

        return $response;
    }

    /** @param array<string, string> $extraHeaders */
    private function error(string $code, string $message, int $status, string $requestId, array $extraHeaders = []): Response
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => new \stdClass(),
            ],
            'meta' => ['request_id' => $requestId],
        ], $status, array_merge([
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Request-Id' => $requestId,
        ], $extraHeaders));
    }
}
