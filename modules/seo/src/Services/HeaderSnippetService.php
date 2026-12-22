<?php

namespace Modules\Seo\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Seo\Models\SeoHeaderSnippet;
use Throwable;

final class HeaderSnippetService
{
    public function __construct(
        private readonly SeoSiteResolver $sites,
        private readonly SeoContentTypeRegistry $contentTypes,
    ) {
    }

    public function renderForRequest(Request $request, ?array $resolvedContent = null): string
    {
        try {
            if (! Schema::hasTable('seo_header_snippets')) {
                return '';
            }

            $siteId = $this->sites->id();
            $snippets = SeoHeaderSnippet::query()
                ->where('site_id', $siteId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            if ($snippets->isEmpty()) {
                return '';
            }

            $resolvedComputed = $resolvedContent !== null;
            $resolved = $resolvedContent;
            $parts = [];

            foreach ($snippets as $snippet) {
                if (! $this->matches($snippet, $request, $resolved, $resolvedComputed)) {
                    continue;
                }
                $code = trim((string) $snippet->code);
                if ($code !== '') {
                    $parts[] = $code;
                }
            }

            return implode("\n", $parts);
        } catch (Throwable $exception) {
            report($exception);

            return '';
        }
    }

    private function matches(SeoHeaderSnippet $snippet, Request $request, ?array &$resolved, bool &$resolvedComputed): bool
    {
        if ((string) $snippet->show_on === 'all') {
            return true;
        }

        $targets = is_array($snippet->targets) ? $snippet->targets : [];
        if ($targets === []) {
            return false;
        }

        $routeNames = [];
        $currentRoute = $request->route()?->getName();
        if (is_string($currentRoute) && $currentRoute !== '') {
            $routeNames[] = $currentRoute;
        }
        $capturedRoute = $request->attributes->get('seo_route_name');
        if (is_string($capturedRoute) && $capturedRoute !== '') {
            $routeNames[] = $capturedRoute;
        }
        $routeNames = array_values(array_unique($routeNames));

        $currentPath = $this->normalizePath('/'.ltrim($request->path(), '/'));
        if ($request->path() === '/') {
            $currentPath = '/';
        }

        foreach ($targets as $target) {
            if (is_string($target)) {
                if (str_starts_with($target, 'route:')) {
                    $target = ['kind' => 'route', 'value' => substr($target, 6)];
                } elseif (str_starts_with($target, 'path:')) {
                    $target = ['kind' => 'path', 'value' => substr($target, 5)];
                } else {
                    continue;
                }
            }
            if (! is_array($target)) {
                continue;
            }
            $kind = (string) ($target['kind'] ?? '');

            if ($kind === 'route') {
                $value = trim((string) ($target['value'] ?? ''));
                if ($value !== '' && in_array($value, $routeNames, true)) {
                    return true;
                }
                continue;
            }

            if ($kind === 'content') {
                if (! $resolvedComputed) {
                    $resolvedComputed = true;
                    try {
                        $resolved = $this->contentTypes->resolveRequest($request);
                    } catch (Throwable) {
                        $resolved = null;
                    }
                }
                $type = trim((string) ($target['type'] ?? ''));
                $id = (int) ($target['id'] ?? 0);
                if ($type !== '' && $id > 0 && is_array($resolved)
                    && (string) ($resolved['type'] ?? '') === $type
                    && (int) ($resolved['id'] ?? 0) === $id) {
                    return true;
                }
                if ($type !== '' && $id > 0 && $this->urlRegistryMatches($request, $type, $id)) {
                    return true;
                }
                $targetPath = trim((string) ($target['path'] ?? ''));
                if ($targetPath !== '') {
                    $targetUrl = trim((string) ($target['url'] ?? ''));
                    if ($targetUrl !== '' && ! str_starts_with($targetPath, '/')) {
                        $parsed = parse_url($targetUrl, PHP_URL_PATH);
                        $targetPath = is_string($parsed) ? $parsed : $targetPath;
                    }
                    if ($this->pathMatches($currentPath, $targetPath)) {
                        return true;
                    }
                }
                continue;
            }

            if ($kind === 'path') {
                $value = trim((string) ($target['value'] ?? $target['path'] ?? ''));
                if ($value !== '' && $this->pathMatches($currentPath, $value)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function urlRegistryMatches(Request $request, string $type, int $id): bool
    {
        try {
            if (! class_exists(\App\Platform\Client\UrlRegistry::class)) {
                return false;
            }
            $registry = app(\App\Platform\Client\UrlRegistry::class);
            $path = ltrim((string) $request->path(), '/');
            $row = $registry->lookup($path, app()->getLocale());
            if ($row === null) {
                try {
                    $defaultLocale = app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
                    $row = $registry->lookup($path, $defaultLocale);
                } catch (Throwable) {
                    $row = null;
                }
            }
            if ($row === null || (int) ($row->entity_id ?? 0) !== $id) {
                return false;
            }
            $entityType = strtolower((string) ($row->entity_type ?? ''));
            $separator = strrpos($type, '_');
            $targetWord = $separator === false ? strtolower($type) : strtolower(substr($type, $separator + 1));
            if ($targetWord === '') {
                $targetWord = strtolower($type);
            }

            return $entityType !== '' && ($entityType === $targetWord
                || str_contains($entityType, $targetWord)
                || str_contains($targetWord, $entityType));
        } catch (Throwable) {
            return false;
        }
    }

    private function pathMatches(string $currentPath, string $target): bool
    {
        $target = trim($target);
        if ($target === '') {
            return false;
        }
        if (preg_match('#^https?://#i', $target) === 1) {
            $parsed = parse_url($target, PHP_URL_PATH);
            $target = is_string($parsed) ? $parsed : '';
        }
        $target = $this->normalizePath($target);
        if ($target === '') {
            return false;
        }
        if (str_contains($target, '*')) {
            return Str::is($target, $currentPath);
        }

        return $currentPath === $target;
    }

    private function normalizePath(string $path): string
    {
        $path = rawurldecode($path);
        $path = '/'.ltrim($path, '/');
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }

        return $path === '' ? '/' : $path;
    }
}
