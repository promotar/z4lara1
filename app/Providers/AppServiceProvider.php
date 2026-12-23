<?php

namespace App\Providers;

use App\Platform\Core\Access\RouteAccessGate;
use App\Platform\Core\Access\RoutePermissionCatalog;
use App\Platform\Core\Access\UnauthorizedRouteElementFilter;
use App\Platform\Core\Contracts\EditorialContentProvider;
use App\Platform\Core\Contracts\LatestContentProvider;
use App\Platform\Core\Hooks\HookLoader;
use App\Platform\Core\Hooks\HookManager;
use App\Platform\Core\Localization\ModuleTranslationLoader;
use App\Platform\Core\Localization\PlatformLocale;
use App\Platform\Core\Localization\TextTranslationLoader;
use App\Platform\Core\Localization\TranslationFileEditor;
use App\Platform\Core\Registry\PlatformRegistry;
use App\Platform\Core\Rendering\NullEditorialContentProvider;
use App\Platform\Core\Rendering\NullLatestContentProvider;
use App\Platform\Core\Services\PluginOwnedPageGuard;
use App\Platform\Core\Services\ActivePluginStylesheets;
use App\Platform\Core\Services\PlatformMailConfigurator;
use App\Platform\Core\Services\PlatformVersion;
use App\Platform\Core\Services\PluginAssetRegistry;
use App\Platform\Core\Services\PluginFilesystem;
use App\Platform\Core\Services\PluginRuntimeGate;
use App\Platform\Core\Services\PluginServiceProviderLoader;
use App\Platform\Core\Services\SettingsRepository;
use App\Platform\Core\Views\ViewNamespaceRegistrar;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use RuntimeException;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(HookManager::class);
        $this->app->singleton(PluginFilesystem::class);
        $this->app->singleton(PlatformVersion::class);
        $this->app->singleton(PluginRuntimeGate::class);
        $this->app->singleton(PluginAssetRegistry::class);
        $this->app->singleton(ActivePluginStylesheets::class);
        $this->app->scoped(SettingsRepository::class);
        $this->app->scoped(PlatformLocale::class);
        $this->app->scoped(PlatformMailConfigurator::class);
        $this->app->singleton(EditorialContentProvider::class, NullEditorialContentProvider::class);
        $this->app->singleton(LatestContentProvider::class, NullLatestContentProvider::class);
        $this->app->singleton(RoutePermissionCatalog::class);
        $this->app->scoped(RouteAccessGate::class);
        $this->app->scoped(UnauthorizedRouteElementFilter::class);
        $this->app->singleton(TranslationFileEditor::class);
        $this->app->singleton(PlatformRegistry::class);
        $this->app->singleton(PluginOwnedPageGuard::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->guardRouteCaching();

        try {
            $this->applyApplicationName();
            $this->app->make(PlatformMailConfigurator::class)->apply();
        } catch (Throwable) {
            // Installation and early migration stages may not have a settings
            // table yet. Laravel's environment mail configuration remains active.
        }

        Queue::before(function (): void {
            try {
                $this->app->make(PlatformLocale::class)->apply();
                $this->applyApplicationName();
                $this->app->make(PlatformMailConfigurator::class)->apply();
            } catch (Throwable) {
                // A mail configuration refresh must not prevent an unrelated
                // queued job from running; its own mail operation will report.
            }
        });

        Blade::if('routeAllowed', function (?string $routeName): bool {
            return app(RouteAccessGate::class)->allowsRouteName(auth()->user(), $routeName);
        });

        $this->app->make(PluginServiceProviderLoader::class)
            ->registerActiveProviders($this->app);

        try {
            $this->app->make(\App\Platform\Core\Seo\SeoRegistry::class)->add(
                $this->app->make(\App\Platform\Client\ClientSeoContributor::class),
                priority: 15,
            );
        } catch (Throwable) {
            // SEO plugin may be inactive.
        }

        $this->app->make(ModuleTranslationLoader::class)->register();
        $this->app->make(TextTranslationLoader::class)->register();

        $this->app->make(ViewNamespaceRegistrar::class)->register();

        $this->app->make(HookLoader::class)->load();
    }

    private function applyApplicationName(): void
    {
        $values = $this->app->make(SettingsRepository::class)->values();
        $name = trim((string) ($values['general.site_title'] ?? ''));

        if ($name !== '') {
            config(['app.name' => $name]);
        }
    }

    /**
     * Plugin routes are registered per request from modules/<slug>/routes/*.php.
     * A route cache would freeze them, so caching is blocked and surfaced.
     */
    private function guardRouteCaching(): void
    {
        if ($this->app->routesAreCached()) {
            Log::warning(
                'Route cache is active: plugin routes are frozen and disabled plugins keep their routes. Run `php artisan route:clear`.'
            );
        }

        if (! $this->app->runningInConsole()) {
            return;
        }

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! in_array($event->command, ['route:cache', 'optimize'], true)) {
                return;
            }

            $event->output->writeln(
                '<error>[platform] Route caching is disabled: plugin routes are registered at runtime from modules/*/routes.</error>'
            );

            throw new RuntimeException(
                '[platform] route:cache is blocked: plugin routes are registered at runtime from modules/*/routes. Run `php artisan route:clear` instead.'
            );
        });
    }
}
