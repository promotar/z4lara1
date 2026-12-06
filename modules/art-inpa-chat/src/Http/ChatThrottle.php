<?php

namespace Modules\ArtInpaChat\Http;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Modules\ArtInpaChat\ChatError;
use Modules\ArtInpaChat\ErrorTrace;

/** Keep Laravel's limiter, but return the plugin's retry contract regardless of middleware sorting. */
final class ChatThrottle
{
    public function handle(Request $request, \Closure $next, string $attempts, string $minutes, string $prefix): mixed
    {
        try {
            return app(ThrottleRequests::class)->handle($request, $next, $attempts, $minutes, $prefix);
        } catch (ThrottleRequestsException $error) {
            $wait = max(1, (int) ($error->getHeaders()['Retry-After'] ?? 60));
            ErrorTrace::record('rate_limited', [
                'http_status' => 429, 'retry_after' => $wait,
                'request_id' => $request->input('request_id'), 'chat_id' => $request->input('chat_id'),
            ]);
            return (new ChatError('rate_limited', 'طلبات كثيرة خلال وقت قصير. انتظر انتهاء العدّاد.', 429, true, $wait))->render($request);
        }
    }
}
