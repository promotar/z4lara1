<?php

namespace Modules\Seo\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Seo\Services\UnifiedHeadManager;
use Symfony\Component\HttpFoundation\Response;

final class UnifiedHeadMiddleware
{
    public function __construct(private readonly UnifiedHeadManager $head)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->head->apply($request, $response);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $response;
    }
}
