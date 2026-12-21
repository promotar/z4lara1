<?php

namespace Modules\Library\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Library\Support\Settings;
use Symfony\Component\HttpFoundation\Response;

final class LibraryKey
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->enabled()) {
            return response()->json(['ok' => false, 'message' => __('library::api.api_disabled')], 503);
        }

        $key = $request->header('X-Library-Key');
        if (! is_string($key) || trim($key) === '') {
            return response()->json(['ok' => false, 'message' => __('library::api.unauthorized')], 401);
        }

        if (! $this->settings->verifyKey($key)) {
            return response()->json(['ok' => false, 'message' => __('library::api.invalid_key')], 401);
        }

        return $next($request);
    }
}
