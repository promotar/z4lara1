<?php

namespace Modules\ContentApi;

use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Support\ServiceProvider;
use Modules\ContentApi\Resources\BrandsResource;
use Modules\ContentApi\Resources\CategoriesResource;
use Modules\ContentApi\Resources\PostsResource;
use Modules\ContentApi\Resources\ProductsResource;
use Modules\ContentApi\Resources\ResourceRegistry;
use Modules\ContentApi\Support\AuditLogger;
use Modules\ContentApi\Support\Settings;
use Modules\ContentApi\Support\TokenService;
use Modules\ContentApi\Support\UploadGuard;

final class ContentApiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Modules\\ContentApi\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = __DIR__.'/'.$relative.'.php';
            if (is_file($file)) {
                require_once $file;
            }
        });

        $this->mergeConfigFrom(dirname(__DIR__).'/config/content-api.php', 'content-api');

        $this->app->singleton(Settings::class);
        $this->app->singleton(UploadGuard::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(ResourceRegistry::class, function ($app): ResourceRegistry {
            $registry = new ResourceRegistry();
            $gate = $app->make(PluginRuntimeGate::class);

            // Blog and Store are optional integrations. Only register resources
            // whose owning plugin is currently installed, active and runnable.
            if ($gate->allows('blog')) {
                $registry->register($app->make(PostsResource::class));
            }

            if ($gate->allows('store')) {
                $registry->register($app->make(ProductsResource::class));
                $registry->register($app->make(CategoriesResource::class));
                $registry->register($app->make(BrandsResource::class));
            }

            return $registry;
        });
        $this->app->singleton(TokenService::class);
    }

    public function boot(): void
    {
        if (! $this->app->make(PluginRuntimeGate::class)->allows('content-api')) {
            return;
        }

        $root = dirname(__DIR__);
        $this->loadViewsFrom($root.'/resources/views', 'content-api');
        $this->loadTranslationsFrom($root.'/lang', 'content-api');
    }
}
