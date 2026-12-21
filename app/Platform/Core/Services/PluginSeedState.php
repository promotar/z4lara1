<?php

namespace App\Platform\Core\Services;

use App\Platform\Core\Models\MenuItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Durable ledger for pages and menu links that a plugin seeded once.
 *
 * It prevents plugin activation/update from recreating pages or menu items an
 * administrator explicitly deleted, and lets menu reconciliation detect that
 * an item already exists elsewhere instead of creating a duplicate or moving
 * an existing item.
 */
final class PluginSeedState
{
    private const REGISTRY_TYPE = 'seed_state';

    private const GLOBAL_SLUG = '__platform__';

    public function wasPageSeeded(string $pluginSlug, string $key): bool
    {
        $state = $this->read($pluginSlug);

        return isset($state['pages'][$key]) && ! empty($state['pages'][$key]['seeded_at']);
    }

    public function isPageDeleted(string $pluginSlug, string $key, ?string $slug = null, ?string $category = null): bool
    {
        $state = $this->read($pluginSlug);

        if (! empty($state['pages'][$key]['deleted_at'])) {
            return true;
        }

        $global = $this->read(self::GLOBAL_SLUG)['pages'] ?? [];

        if ($slug !== null && $slug !== '' && ! empty($global['slug:'.$slug]['deleted_at'])) {
            return true;
        }

        if ($category !== null && $category !== '' && ! empty($global['category:'.$category]['deleted_at'])) {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function markPageSeeded(string $pluginSlug, string $key, array $meta = []): void
    {
        try {
            $state = $this->read($pluginSlug);
            $existing = $state['pages'][$key] ?? [];

            if (! empty($existing['deleted_at'])) {
                return;
            }

            $state['pages'][$key] = array_filter(array_merge($existing, $meta, [
                'seeded_at' => $existing['seeded_at'] ?? now()->toIso8601String(),
            ]), static fn (mixed $value): bool => $value !== null && $value !== '');

            $this->write($pluginSlug, $state);
        } catch (Throwable) {
            // Seeding state is best-effort and must never block installation.
        }
    }

    public function markPageDeletedByPage(int $pageId, ?string $slug = null, ?string $category = null): void
    {
        try {
            $this->markGlobalPageDeleted($slug, $category, $pageId);

            foreach ($this->allPluginEntries() as $pluginSlug => $state) {
                if ($pluginSlug === self::GLOBAL_SLUG) {
                    continue;
                }

                $changed = false;

                foreach (($state['pages'] ?? []) as $key => $page) {
                    if (! is_array($page)) {
                        continue;
                    }

                    $matchesId = (int) ($page['page_id'] ?? 0) === $pageId;
                    $matchesSlug = $slug !== null && $slug !== '' && (string) ($page['slug'] ?? '') === $slug;
                    $matchesCategory = $category !== null && $category !== '' && (string) ($page['category'] ?? '') === $category;

                    if ($matchesId || $matchesSlug || $matchesCategory) {
                        $state['pages'][$key]['deleted_at'] = $state['pages'][$key]['deleted_at'] ?? now()->toIso8601String();
                        $changed = true;
                    }
                }

                if ($changed) {
                    $this->write($pluginSlug, $state);
                }
            }
        } catch (Throwable) {
            // Deletion tombstones are best-effort.
        }
    }

    public function isMenuItemDeleted(?string $pluginSlug, ?string $routeName, ?string $url = null, ?array $routeParams = null): bool
    {
        if ($pluginSlug === null || trim($pluginSlug) === '') {
            return false;
        }

        $state = $this->read($pluginSlug);

        foreach (($state['menu_items'] ?? []) as $deleted) {
            if (! is_array($deleted) || empty($deleted['deleted_at'])) {
                continue;
            }

            if ($this->menuIdentityMatches($deleted, $routeName, $url, $routeParams)) {
                return true;
            }
        }

        return false;
    }

    public function markMenuItemDeletedFromItem(MenuItem $item): void
    {
        $pluginSlug = null;

        if ($item->plugin_id !== null) {
            try {
                $pluginSlug = DB::table('plugins')->where('id', $item->plugin_id)->value('slug');
            } catch (Throwable) {
                $pluginSlug = null;
            }
        }

        $this->markMenuItemDeleted(
            is_string($pluginSlug) && $pluginSlug !== '' ? $pluginSlug : null,
            $item->route_name,
            $item->url,
            is_array($item->route_params) ? $item->route_params : null,
        );
    }

    public function markMenuItemDeleted(?string $pluginSlug, ?string $routeName, ?string $url = null, ?array $routeParams = null): void
    {
        try {
            $slugs = $pluginSlug !== null && trim($pluginSlug) !== ''
                ? [$pluginSlug]
                : $this->pluginSlugsForRoute($routeName, $url, $routeParams);

            foreach ($slugs as $slug) {
                $state = $this->read($slug);
                $identity = $this->menuIdentity($routeName, $url, $routeParams);
                $state['menu_items'][$identity] = [
                    'deleted_at' => now()->toIso8601String(),
                    'route_name' => $routeName,
                    'url' => $url,
                    'route_params' => $routeParams,
                ];
                $this->write($slug, $state);
            }
        } catch (Throwable) {
            // Deletion tombstones are best-effort.
        }
    }

    public function forgetPlugin(string $pluginSlug): void
    {
        try {
            if (! Schema::hasTable('platform_plugin_registry_entries')) {
                return;
            }

            DB::table('platform_plugin_registry_entries')
                ->where('registry_type', self::REGISTRY_TYPE)
                ->where('plugin_slug', $pluginSlug)
                ->delete();
        } catch (Throwable) {
            // Best effort.
        }
    }

    private function markGlobalPageDeleted(?string $slug, ?string $category, int $pageId): void
    {
        $state = $this->read(self::GLOBAL_SLUG);
        $now = now()->toIso8601String();

        if ($slug !== null && trim($slug) !== '') {
            $state['pages']['slug:'.$slug] = [
                'page_id' => $pageId,
                'slug' => $slug,
                'category' => $category,
                'deleted_at' => $now,
            ];
        }

        if ($category !== null && trim($category) !== '') {
            $state['pages']['category:'.$category] = [
                'page_id' => $pageId,
                'slug' => $slug,
                'category' => $category,
                'deleted_at' => $now,
            ];
        }

        if (($slug !== null && trim($slug) !== '') || ($category !== null && trim($category) !== '')) {
            $this->write(self::GLOBAL_SLUG, $state);
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function allPluginEntries(): array
    {
        if (! Schema::hasTable('platform_plugin_registry_entries')) {
            return [];
        }

        $entries = [];

        foreach (DB::table('platform_plugin_registry_entries')->where('registry_type', self::REGISTRY_TYPE)->get(['plugin_slug', 'payload']) as $row) {
            $payload = json_decode((string) $row->payload, true);
            $entries[(string) $row->plugin_slug] = $this->normalizePayload(is_array($payload) ? $payload : []);
        }

        return $entries;
    }

    /**
     * @return array{pages: array<string, array<string, mixed>>, menu_items: array<string, array<string, mixed>>}
     */
    private function read(string $pluginSlug): array
    {
        try {
            if (! Schema::hasTable('platform_plugin_registry_entries')) {
                return $this->emptyPayload();
            }

            $payload = DB::table('platform_plugin_registry_entries')
                ->where('registry_type', self::REGISTRY_TYPE)
                ->where('plugin_slug', $pluginSlug)
                ->value('payload');

            $decoded = is_string($payload) ? json_decode($payload, true) : null;

            return $this->normalizePayload(is_array($decoded) ? $decoded : []);
        } catch (Throwable) {
            return $this->emptyPayload();
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function write(string $pluginSlug, array $payload): void
    {
        if (! Schema::hasTable('platform_plugin_registry_entries')) {
            return;
        }

        DB::table('platform_plugin_registry_entries')->updateOrInsert(
            ['registry_type' => self::REGISTRY_TYPE, 'plugin_slug' => $pluginSlug],
            [
                'payload' => json_encode($this->normalizePayload($payload), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{pages: array<string, array<string, mixed>>, menu_items: array<string, array<string, mixed>>}
     */
    private function normalizePayload(array $payload): array
    {
        $pages = is_array($payload['pages'] ?? null) ? $payload['pages'] : [];
        $items = is_array($payload['menu_items'] ?? null) ? $payload['menu_items'] : [];

        return [
            'pages' => array_filter($pages, 'is_array'),
            'menu_items' => array_filter($items, 'is_array'),
        ];
    }

    /**
     * @return array{pages: array<string, array<string, mixed>>, menu_items: array<string, array<string, mixed>>}
     */
    private function emptyPayload(): array
    {
        return ['pages' => [], 'menu_items' => []];
    }

    private function menuIdentity(?string $routeName, ?string $url, ?array $routeParams): string
    {
        return strtolower(trim((string) ($routeName ?? '')))
            .'|'.$this->normalizeParams($routeParams)
            .'|'.trim((string) ($url ?? ''));
    }

    private function normalizeParams(?array $params): string
    {
        if ($params === null || $params === []) {
            return '';
        }

        $this->sortRecursive($params);

        return (string) json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function menuIdentityMatches(array $record, ?string $routeName, ?string $url, ?array $routeParams): bool
    {
        $recordRoute = trim((string) ($record['route_name'] ?? ''));
        $recordUrl = trim((string) ($record['url'] ?? ''));
        $currentRoute = trim((string) ($routeName ?? ''));
        $currentUrl = trim((string) ($url ?? ''));

        if ($recordRoute !== '' && $currentRoute !== '' && strtolower($recordRoute) === strtolower($currentRoute)) {
            $recordParams = is_array($record['route_params'] ?? null) ? $record['route_params'] : [];
            $currentParams = is_array($routeParams) ? $routeParams : [];

            if ($this->normalizeParams($recordParams) === $this->normalizeParams($currentParams)) {
                return true;
            }
        }

        return $recordUrl !== '' && $currentUrl !== '' && $recordUrl === $currentUrl;
    }

    /**
     * @param  array<string, mixed>|array<int, mixed>  $value
     */
    private function sortRecursive(array &$value): void
    {
        if (array_is_list($value)) {
            foreach ($value as &$item) {
                if (is_array($item)) {
                    $this->sortRecursive($item);
                }
            }

            return;
        }

        ksort($value);

        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->sortRecursive($item);
            }
        }
    }

    /**
     * @return array<int, string>
     */
    private function pluginSlugsForRoute(?string $routeName, ?string $url, ?array $routeParams): array
    {
        if (($routeName === null || trim($routeName) === '') && ($url === null || trim($url) === '')) {
            return [];
        }

        $slugs = [];

        try {
            if (Schema::hasTable('platform_plugin_registry_entries')) {
                foreach (DB::table('platform_plugin_registry_entries')->where('registry_type', 'menus')->get(['plugin_slug', 'payload']) as $row) {
                    $payload = json_decode((string) $row->payload, true);

                    if (is_array($payload) && $this->payloadContainsMenuItem($payload, $routeName, $url, $routeParams)) {
                        $slugs[] = (string) $row->plugin_slug;
                    }
                }
            }
        } catch (Throwable) {
            // Fall back to plugin manifests.
        }

        if ($slugs !== []) {
            return array_values(array_unique($slugs));
        }

        try {
            if (Schema::hasTable('plugins')) {
                foreach (DB::table('plugins')->get(['slug', 'manifest']) as $row) {
                    $manifest = json_decode((string) $row->manifest, true);

                    if (is_array($manifest) && $this->payloadContainsMenuItem($manifest['menus'] ?? [], $routeName, $url, $routeParams)) {
                        $slugs[] = (string) $row->slug;
                    }
                }
            }
        } catch (Throwable) {
            // Ignore best-effort discovery failures.
        }

        return array_values(array_unique($slugs));
    }

    private function payloadContainsMenuItem(mixed $payload, ?string $routeName, ?string $url, ?array $routeParams): bool
    {
        if (! is_array($payload)) {
            return false;
        }

        $items = array_key_exists('items', $payload) && is_array($payload['items']) ? $payload['items'] : $payload;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $itemRoute = isset($item['route']) ? (string) $item['route'] : (isset($item['route_name']) ? (string) $item['route_name'] : null);
            $itemUrl = isset($item['url']) ? (string) $item['url'] : null;
            $itemParams = isset($item['route_params']) && is_array($item['route_params']) ? $item['route_params'] : null;

            if ($this->menuIdentityMatches([
                'route_name' => $itemRoute,
                'url' => $itemUrl,
                'route_params' => $itemParams,
            ], $routeName, $url, $routeParams)) {
                return true;
            }

            foreach (['children', 'items'] as $nestedKey) {
                if (! empty($item[$nestedKey]) && is_array($item[$nestedKey]) && $this->payloadContainsMenuItem($item[$nestedKey], $routeName, $url, $routeParams)) {
                    return true;
                }
            }
        }

        return false;
    }
}
