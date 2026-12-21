<?php

namespace Modules\ArtAssistant;

use App\Platform\Core\Hooks\HookManager;
use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Support\ServiceProvider;
use Modules\ArtAssistant\Services\ArtistContext;
use Modules\ArtAssistant\Services\AssistantService;
use Modules\ArtAssistant\Services\DraftService;
use Modules\ArtAssistant\Services\ImageService;
use Modules\ArtAssistant\Support\Settings;

final class ArtAssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Modules\\ArtAssistant\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = __DIR__.'/'.$relative.'.php';
            if (is_file($file)) {
                require_once $file;
            }
        });

        $this->mergeConfigFrom(dirname(__DIR__).'/config/art-assistant.php', 'art-assistant');

        $this->app->singleton(Settings::class);
        $this->app->singleton(ArtistContext::class);
        $this->app->singleton(ImageService::class);
        $this->app->singleton(DraftService::class);
        $this->app->singleton(AssistantService::class);
    }

    public function boot(): void
    {
        if (! $this->app->make(PluginRuntimeGate::class)->allows('art-assistant')) {
            return;
        }

        $root = dirname(__DIR__);
        $this->loadViewsFrom($root.'/resources/views', 'art-assistant');
        $this->loadTranslationsFrom($root.'/resources/lang', 'art-assistant');

        // The assistant is an artist tool: add its link to the site header menu
        // only for approved artists, without creating a separate menu.
        $this->app->make(HookManager::class)->addFilter(
            'frontend.menu.items',
            function (array $items, string $menuKey, mixed $menu = null, mixed $user = null): array {
                if ($menuKey !== 'platform.header-menu') {
                    return $items;
                }

                if ($user === null || ! $this->app->make(ArtistContext::class)->canUse((int) $user->id)) {
                    return $items;
                }

                foreach ($items as $item) {
                    if (($item['route_name'] ?? null) === 'assistant.index') {
                        return $items;
                    }
                }

                $link = [
                    'id' => 'art-assistant-link',
                    'title' => __('art-assistant::chat.title'),
                    'label' => __('art-assistant::chat.title'),
                    'type' => 'route',
                    'route_name' => 'assistant.index',
                    'route_params' => [],
                    'url' => null,
                    'target' => '_self',
                    'metadata' => ['style' => ['css_class' => '']],
                    'children' => [],
                ];

                $position = null;
                foreach ($items as $index => $item) {
                    if (($item['route_name'] ?? null) === 'exhibitions.dashboard.overview') {
                        $position = $index + 1;
                        break;
                    }
                }

                if ($position === null) {
                    $items[] = $link;
                } else {
                    array_splice($items, $position, 0, [$link]);
                }

                return $items;
            },
            priority: 20,
            acceptedArgs: 4,
        );
    }
}
