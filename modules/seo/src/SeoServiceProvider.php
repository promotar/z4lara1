<?php

namespace Modules\Seo;

use App\Platform\Core\Seo\RobotsProvider;
use App\Platform\Core\Seo\SeoRegistry;
use App\Platform\Core\Seo\SitemapProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Seo\Console\GenerateSitemap;
use Modules\Seo\Console\PurgeModule;
use Modules\Seo\Console\RunAudit;
use Modules\Seo\Console\SyncModules;
use Modules\Seo\Console\ValidateSitemap;
use Modules\Seo\Http\Middleware\CaptureSeoRouteContext;
use Modules\Seo\Http\Middleware\SeoInvalidationMiddleware;
use Modules\Seo\Http\Middleware\SeoRedirectMiddleware;
use Modules\Seo\Http\Middleware\SitemapOverrideMiddleware;
use Modules\Seo\Http\Middleware\UnifiedHeadMiddleware;
use Modules\Seo\Listeners\InvalidateSitemapOnContentChange;
use Modules\Seo\Listeners\InvalidateSitemapOnModelEvent;
use Modules\Seo\Listeners\SaveContentMetaOnContentSaved;
use Modules\Seo\Services\HeaderSnippetService;
use Modules\Seo\Services\SeoAuditEngine;
use Modules\Seo\Services\ContentSeoContributor;
use Modules\Seo\Services\ContentSeoService;
use Modules\Seo\Services\SeoContentTypeRegistry;
use Modules\Seo\Services\SeoContentRegistry;
use Modules\Seo\Services\SeoDefaults;
use Modules\Seo\Services\SeoKeywordExtractor;
use Modules\Seo\Services\SeoModuleSettings;
use Modules\Seo\Services\SeoModuleSyncManager;
use Modules\Seo\Services\SeoRedirectResolver;
use Modules\Seo\Services\SitemapGenerator;
use Modules\Seo\Services\SitemapUrlPolicy;
use Modules\Seo\Services\SitemapValidator;
use Modules\Seo\Services\SeoPluginContributor;
use Modules\Seo\Services\SchemaTemplateContributor;
use Modules\Seo\Services\SeoRobotsProvider;
use Modules\Seo\Services\SeoSiteResolver;
use Modules\Seo\Services\SeoSitemapProvider;
use Modules\Seo\Services\SitemapInvalidator;
use Modules\Seo\Services\UnifiedHeadManager;
use Modules\Seo\Analytics\Console\PruneAnalyticsCommand;
use Modules\Seo\Analytics\Http\Middleware\TrackVisit;
use Modules\Seo\Analytics\Listeners\QueueGoogleBusinessPostPublish;
use Modules\Seo\Analytics\Services\GbpContentBuilder;
use Modules\Seo\Analytics\Services\GbpPublisher;
use Modules\Seo\Analytics\Services\GeoResolver;
use Modules\Seo\Analytics\Services\GoogleBusinessService;
use Modules\Seo\Analytics\Services\PageClassifier;
use Modules\Seo\Analytics\Services\SourceClassifier;
use Modules\Seo\Analytics\Services\UserAgentParser;
use Modules\Seo\Analytics\Services\VisitRecorder;
use Modules\Seo\Analytics\Support\GbpSettings;
use Modules\Seo\Analytics\Support\Settings as AnalyticsSettings;

final class SeoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/analytics.php', 'analytics');

        $this->app->singleton(SeoContentRegistry::class);
        $this->app->singleton(SeoContentTypeRegistry::class);
        $this->app->singleton(SeoSiteResolver::class);
        $this->app->singleton(SeoRedirectResolver::class);
        $this->app->singleton(SeoDefaults::class);
        $this->app->singleton(ContentSeoService::class);
        $this->app->singleton(ContentSeoContributor::class);
        $this->app->singleton(SitemapUrlPolicy::class);
        $this->app->singleton(SitemapGenerator::class);
        $this->app->singleton(SitemapValidator::class);
        $this->app->singleton(SeoAuditEngine::class);
        $this->app->singleton(SeoModuleSyncManager::class);
        $this->app->singleton(SeoModuleSettings::class);
        $this->app->singleton(SeoKeywordExtractor::class);
        $this->app->singleton(SeoPluginContributor::class);
        $this->app->singleton(SeoSitemapProvider::class);
        $this->app->singleton(SeoRobotsProvider::class);
        $this->app->singleton(SchemaTemplateContributor::class);
        $this->app->singleton(HeaderSnippetService::class);
        $this->app->singleton(UnifiedHeadManager::class);
        $this->app->singleton(SitemapInvalidator::class);
        $this->app->singleton(AnalyticsSettings::class);
        $this->app->singleton(UserAgentParser::class);
        $this->app->singleton(SourceClassifier::class);
        $this->app->singleton(PageClassifier::class);
        $this->app->singleton(GeoResolver::class);
        $this->app->singleton(VisitRecorder::class);
        $this->app->singleton(GbpSettings::class);
        $this->app->singleton(GoogleBusinessService::class);
        $this->app->singleton(GbpContentBuilder::class);
        $this->app->singleton(GbpPublisher::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadViewsFrom($root.'/resources/views', 'seo');
        $this->loadTranslationsFrom($root.'/lang', 'seo');
        $this->loadViewsFrom($root.'/resources/views/analytics', 'analytics');
        $this->loadTranslationsFrom($root.'/lang/analytics', 'analytics');

        if ($this->app->runningInConsole()) {
            $this->commands([
                SyncModules::class,
                PurgeModule::class,
                GenerateSitemap::class,
                ValidateSitemap::class,
                RunAudit::class,
                PruneAnalyticsCommand::class,
            ]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                $schedule->command('seo:sitemap:generate')
                    ->dailyAt('03:20')
                    ->withoutOverlapping();
                $schedule->command('seo:audit --limit=100')
                    ->dailyAt('03:40')
                    ->withoutOverlapping();
                $schedule->command('analytics:prune')
                    ->dailyAt('03:15')
                    ->withoutOverlapping();
            });
        }

        $this->app->make(SeoRegistry::class)->add(
            $this->app->make(SeoPluginContributor::class),
            priority: 100,
        );

        $this->app->make(SeoRegistry::class)->add(
            $this->app->make(SchemaTemplateContributor::class),
            priority: 90,
        );

        $this->app->make(SeoRegistry::class)->add(
            $this->app->make(ContentSeoContributor::class),
            priority: 150,
        );

        // SEO Plugin owns the richer providers while it is active. Core falls
        // back to its default providers when this plugin is disabled.
        $this->app->singleton(SitemapProvider::class, SeoSitemapProvider::class);
        $this->app->singleton(RobotsProvider::class, SeoRobotsProvider::class);

        // Redirects must also work for paths that no longer have a route, so
        // they run as global middleware before routing/fallback handling.
        $this->app->make(Kernel::class)->pushMiddleware(SeoRedirectMiddleware::class);
        $this->app->make(Kernel::class)->pushMiddleware(SitemapOverrideMiddleware::class);
        $this->app->make(Kernel::class)->pushMiddleware(SeoInvalidationMiddleware::class);
        $this->app->make(Kernel::class)->pushMiddleware(UnifiedHeadMiddleware::class);

        $this->app->make(\Illuminate\Routing\Router::class)->pushMiddlewareToGroup('web', CaptureSeoRouteContext::class);
        $this->app->make(\Illuminate\Routing\Router::class)->pushMiddlewareToGroup('web', TrackVisit::class);

        Event::listen('seo.content.changed', InvalidateSitemapOnContentChange::class);
        Event::listen(['eloquent.saved*', 'eloquent.deleted*'], [$this->app->make(InvalidateSitemapOnModelEvent::class), 'handle']);
        Event::listen('seo.content.saved', SaveContentMetaOnContentSaved::class);
        Event::listen(
            ['eloquent.created*', 'eloquent.updated*'],
            [$this->app->make(QueueGoogleBusinessPostPublish::class), 'handle'],
        );

        // Public sitemap endpoints live in routes/web.php so the platform
        // PluginRouteLoader registers them with EnsurePluginIsActive.
    }
}
