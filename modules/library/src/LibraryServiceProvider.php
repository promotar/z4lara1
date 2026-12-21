<?php

namespace Modules\Library;

use App\Platform\Core\Seo\SeoRegistry;
use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Support\ServiceProvider;
use Modules\Library\Console\Commands\AuditLibraryEncoding;
use Modules\Library\Console\Commands\IndexLibrary;
use Modules\Library\Console\Commands\IngestJob;
use Modules\Library\Console\Commands\NormalizeOrder;
use Modules\Library\Console\Commands\RearchiveLibrary;
use Modules\Library\Console\Commands\ReindexLibrary;
use Modules\Library\Services\AiConfig;
use Modules\Library\Services\Chunker;
use Modules\Library\Services\IngestPipeline;
use Modules\Library\Services\JobRunner;
use Modules\Library\Services\LessonIndexer;
use Modules\Library\Services\LibraryService;
use Modules\Library\Services\MediaService;
use Modules\Library\Services\Organizer;
use Modules\Library\Services\SearchService;
use Modules\Library\Services\TranscriptReader;
use Modules\Library\Services\Vector\VectorStoreFactory;
use Modules\Library\Support\HtmlSanitizer;
use Modules\Library\Support\IngestSettings;
use Modules\Library\Support\PageSplitter;
use Modules\Library\Support\Settings;
use Modules\Library\Support\TextNormalizer;

final class LibraryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Modules\\Library\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = __DIR__.'/'.$relative.'.php';
            if (is_file($file)) {
                require_once $file;
            }
        });

        $this->mergeConfigFrom(dirname(__DIR__).'/config/library.php', 'library');

        $this->app->singleton(Settings::class);
        $this->app->singleton(TextNormalizer::class);
        $this->app->singleton(HtmlSanitizer::class);
        $this->app->singleton(PageSplitter::class);
        $this->app->singleton(SearchService::class);
        $this->app->singleton(LibraryService::class);
        $this->app->singleton(MediaService::class);

        $this->app->singleton(IngestSettings::class);
        $this->app->singleton(AiConfig::class);
        $this->app->singleton(Chunker::class);
        $this->app->singleton(TranscriptReader::class);
        $this->app->singleton(Organizer::class);
        $this->app->singleton(LessonIndexer::class);
        $this->app->singleton(JobRunner::class);
        $this->app->singleton(VectorStoreFactory::class);
        $this->app->singleton(IngestPipeline::class);
    }

    public function boot(): void
    {
        if (! $this->app->make(PluginRuntimeGate::class)->allows('library')) {
            return;
        }

        $root = dirname(__DIR__);
        $this->loadViewsFrom($root.'/resources/views', 'library');
        $this->loadTranslationsFrom($root.'/resources/lang', 'library');

        $seoRegistry = $this->app->make(SeoRegistry::class);
        $seoRegistry->add($this->app->make(Seo\LibrarySeoContributor::class), priority: 60);
        $seoRegistry->addSitemap($this->app->make(Seo\LibrarySitemapContributor::class), priority: 60);

        $this->commands([
            ReindexLibrary::class,
            AuditLibraryEncoding::class,
            IngestJob::class,
            IndexLibrary::class,
            RearchiveLibrary::class,
            NormalizeOrder::class,
        ]);
    }
}
