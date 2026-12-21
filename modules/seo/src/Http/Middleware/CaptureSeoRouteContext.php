<?php

namespace Modules\Seo\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Captures the original matched route context before controllers and page
 * builder menus run.
 *
 * Core menu visibility checks call RouteCollection::match() for menu links,
 * which binds another route to the shared Route object and overwrites its
 * parameters. Capturing here lets the SEO head writer restore the real page
 * context before resolving metadata from the content ID.
 */
final class CaptureSeoRouteContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($route !== null) {
            $request->attributes->set('seo_route_name', $route->getName());
            $request->attributes->set('seo_route_parameters', $route->parameters());
        }

        return $next($request);
    }
}
