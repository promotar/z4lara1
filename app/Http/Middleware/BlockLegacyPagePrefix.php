<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Page Builder pages are exposed at root paths only.
 * Legacy /pages/{slug} and /page/{slug} public prefixes return 404 and are
 * never redirected (no SEO redirects).
 */
final class BlockLegacyPagePrefix
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = '/'.ltrim($request->path(), '/');

        if (preg_match('#^/(?:pages|page)(?:/|$)#i', $path) === 1) {
            abort(404);
        }

        // Duplicate plugin category URLs are not exposed; categories resolve at /category/{slug}/.
        if (preg_match('#^/blog/category/([^/]+)/?$#', $path, $catMatches) === 1) {
            $catSlug = rawurldecode($catMatches[1]);
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('blog_categories')
                    && \Illuminate\Support\Facades\DB::table('blog_categories')->where('slug', $catSlug)->exists()) {
                    abort(404);
                }
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
                throw $exception;
            } catch (\Throwable) {
            }
        }

        // Imported legacy articles are served only on their original archive URLs.
        // The plugin /blog/{slug} duplicate is not exposed publicly (no redirects).
        if (preg_match('#^/blog/([^/]+)/?$#', $path, $matches) === 1) {
            $slug = rawurldecode($matches[1]);
            if (! in_array(strtolower($slug), ['category', 'tag', 'search', 'categories', 'assets', 'writer'], true)) {
                try {
                    if (\Illuminate\Support\Facades\Schema::hasTable('blog_posts') && \Illuminate\Support\Facades\Schema::hasTable('client_urls')) {
                        $postId = \Illuminate\Support\Facades\DB::table('blog_posts')->where('slug', $slug)->value('id');
                        if ($postId && \Illuminate\Support\Facades\DB::table('client_urls')
                            ->where('entity_type', 'post')->where('entity_id', $postId)->exists()) {
                            abort(404);
                        }
                    }
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
                    throw $exception;
                } catch (\Throwable) {
                }
            }
        }

        return $next($request);
    }
}
