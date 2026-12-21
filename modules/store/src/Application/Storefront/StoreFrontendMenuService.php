<?php

namespace Modules\Store\Application\Storefront;

use App\Platform\Core\Models\Menu;
use App\Platform\Core\Models\MenuItem;
use App\Platform\Core\Repositories\PluginRepository;
use Illuminate\Support\Facades\Route;
use Modules\Store\Application\PageBuilder\StorePageBuilderPageService;

final readonly class StoreFrontendMenuService
{
    public function __construct(
        private PluginRepository $plugins,
        private StorePageBuilderPageService $storePage,
    ) {}

    public function sync(bool $active): void
    {
        $plugin = $this->plugins->findBySlug('store');
        $menu = Menu::query()
            ->where('key', 'platform.frontend')
            ->where('location', 'frontend')
            ->first();

        if ($plugin === null || $menu === null) {
            return;
        }

        $items = MenuItem::query()
            ->where('menu_id', $menu->id)
            ->orderBy('id')
            ->get();

        $existing = $items->first(function (MenuItem $item) use ($plugin): bool {
            $route = trim((string) ($item->route_name ?? ''));
            $params = is_array($item->route_params ?? null) ? $item->route_params : [];
            $url = trim((string) ($item->url ?? ''));

            if ($route === 'store.index' || $url === '/store') {
                return true;
            }

            return $route === 'pages.show'
                && (string) ($params['slug'] ?? '') === StorePageBuilderPageService::SLUG;
        });

        if ($existing !== null) {
            // Preserve administrator order, parent and link target. Only the
            // plugin-owned item's active flag follows plugin activation state.
            if ((int) ($existing->plugin_id ?? 0) === (int) $plugin->id && (bool) $existing->is_active !== $active) {
                $existing->forceFill(['is_active' => $active])->save();
            }

            return;
        }

        $seedState = app(\App\Platform\Core\Services\PluginSeedState::class);
        $pageSlug = $this->storePage->managedSlug();
        $routeName = $pageSlug !== null && Route::has('pages.show') ? 'pages.show' : 'store.index';
        $routeParams = $routeName === 'pages.show' ? ['slug' => $pageSlug] : null;

        if ($seedState->isMenuItemDeleted('store', 'store.index')
            || $seedState->isMenuItemDeleted('store', 'pages.show', null, ['slug' => StorePageBuilderPageService::SLUG])) {
            return;
        }

        if ($pageSlug === null && $seedState->isPageDeleted('store', 'page:'.StorePageBuilderPageService::SLUG, StorePageBuilderPageService::SLUG, StorePageBuilderPageService::CATEGORY)) {
            $routeName = 'store.index';
            $routeParams = null;
        }

        $nextOrder = (int) MenuItem::query()
            ->where('menu_id', $menu->id)
            ->whereNull('parent_id')
            ->max('sort_order') + 1;

        $menuTitle = $this->menuTitle((string) ($plugin->name ?? ''));

        MenuItem::query()->create([
            'menu_id' => $menu->id,
            'plugin_id' => $plugin->id,
            'title' => $menuTitle,
            'label' => $menuTitle,
            'route_name' => $routeName,
            'route_params' => $routeParams,
            'url' => null,
            'type' => 'route',
            'parent_id' => null,
            'metadata' => [
                'owner' => 'store',
                'contribution' => 'platform.frontend',
                'managed_page' => $pageSlug,
            ],
            'is_active' => $active,
            'sort_order' => $nextOrder,
            'icon' => null,
            'target' => '_self',
            'permission' => null,
        ]);
    }

    private function menuTitle(string $fallback): string
    {
        try {
            $locale = app(\App\Platform\Core\Localization\PlatformLocale::class)->current();
            $root = dirname(__DIR__, 3);

            foreach (array_filter([$locale, 'en', 'ar']) as $code) {
                $file = $root.'/resources/lang/'.$code.'/store.php';

                if (is_file($file)) {
                    $lines = require $file;
                    $title = is_array($lines) ? trim((string) ($lines['title'] ?? '')) : '';

                    if ($title !== '') {
                        return $title;
                    }
                }
            }
        } catch (\Throwable) {
            // Fall back to the plugin name below.
        }

        $translated = __('store::store.title');

        if (is_string($translated) && $translated !== 'store::store.title' && trim($translated) !== '') {
            return $translated;
        }

        return $fallback !== '' ? $fallback : (string) config('app.name');
    }
}
