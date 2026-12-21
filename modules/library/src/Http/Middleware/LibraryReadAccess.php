<?php

namespace Modules\Library\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Library\Support\Settings;
use Symfony\Component\HttpFoundation\Response;

final class LibraryReadAccess
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->requireKeyForRead()) {
            return $next($request);
        }

        if ($request->user() !== null) {
            return $next($request);
        }

        $key = $request->header('X-Library-Key');
        if (is_string($key) && $this->settings->verifyKey($key)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['ok' => false, 'message' => __('library::api.forbidden_read')], 401);
        }

        abort(403, __('library::api.forbidden_read'));
    }
}
