<?php

namespace Modules\Seo\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Seo\Services\SitemapInvalidator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Any successful admin mutation may change public content. The middleware is
 * plugin-agnostic: new plugins under admin routes invalidate the sitemap
 * automatically without being listed anywhere in the SEO plugin.
 */
final class SeoInvalidationMiddleware
{
    public function __construct(private readonly SitemapInvalidator $invalidator)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $routeName = (string) ($request->route()?->getName() ?? '');
        $path = trim($request->path(), '/');

        $isSeoAdmin = str_starts_with($routeName, 'admin.plugins.seo.')
            || $path === 'admin/plugins/seo'
            || str_starts_with($path, 'admin/plugins/seo/')
            || str_contains($path, '/admin/plugins/seo/');

        $isAdminMutation = str_starts_with($routeName, 'admin.')
            || $path === 'admin'
            || str_starts_with($path, 'admin/')
            || str_contains($path, '/admin/');

        if ($isAdminMutation && ! $isSeoAdmin) {
            $this->invalidator->markDirty();
        }

        return $response;
    }
}
