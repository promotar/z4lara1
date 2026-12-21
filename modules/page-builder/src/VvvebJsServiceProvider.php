<?php

namespace Modules\PageBuilder;

use App\Platform\Core\Seo\SeoRegistry;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class VvvebJsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__).'/database/migrations');
        View::addNamespace('page-builder', dirname(__DIR__).'/resources/views');

        $seoRegistry = $this->app->make(SeoRegistry::class);
        $seoRegistry->add($this->app->make(Seo\PageSeoContributor::class), priority: 25);
        $seoRegistry->addSitemap($this->app->make(Seo\PageSitemapContributor::class), priority: 25);
    }
}
