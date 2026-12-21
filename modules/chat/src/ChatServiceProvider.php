<?php

namespace Modules\Chat;

use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Chat\Console\Commands\SyncContent;
use Modules\Chat\Console\Commands\SyncRecord;
use Modules\Chat\Services\ChatService;
use Modules\Chat\Services\ContentSyncService;
use Modules\Chat\Services\SourceFetcher;
use Modules\Chat\Services\SourceIndexer;
use Modules\Chat\Services\SourceRetriever;
use Modules\Chat\Services\SyncRunner;
use Modules\Chat\Support\ChatSettings;
use Modules\Chat\Support\TextChunker;
use Modules\Chat\Support\TextNormalizer;

final class ChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Modules\\Chat\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = __DIR__.'/'.$relative.'.php';
            if (is_file($file)) {
                require_once $file;
            }
        });

        $this->mergeConfigFrom(dirname(__DIR__).'/config/chat.php', 'chat');

        $this->app->singleton(ChatSettings::class);
        $this->app->singleton(TextNormalizer::class);
        $this->app->singleton(TextChunker::class);
        $this->app->singleton(SourceFetcher::class);
        $this->app->singleton(SourceIndexer::class);
        $this->app->singleton(SourceRetriever::class);
        $this->app->singleton(ContentSyncService::class);
        $this->app->singleton(SyncRunner::class);
        $this->app->singleton(ChatService::class);
    }

    public function boot(): void
    {
        if (! $this->app->make(PluginRuntimeGate::class)->allows('chat')) {
            return;
        }

        $root = dirname(__DIR__);
        $this->loadViewsFrom($root.'/resources/views', 'chat');
        $this->loadTranslationsFrom($root.'/resources/lang', 'chat');

        $this->commands([SyncContent::class, SyncRecord::class]);

        $this->listenForContentChanges();
    }

    /**
     * Immediate, model-driven indexing. Any saved/deleted record from the
     * supported content modules is re-indexed in the background.
     */
    private function listenForContentChanges(): void
    {
        $handler = static function (string $eventName, array $payload): void {
            $model = $payload[0] ?? null;

            if (! is_object($model) || ! method_exists($model, 'getTable') || ! method_exists($model, 'getKey')) {
                return;
            }

            $table = (string) $model->getTable();
            $id = (int) $model->getKey();

            $targets = [
                'blog_posts' => 'blog_posts',
                'blog_post_translations' => 'blog_posts',
                'lms_courses' => 'lms_courses',
                'lms_lessons' => 'lms_lessons',
                'platform_pages' => 'platform_pages',
                'platform_page_translations' => 'platform_pages',
                'store_products' => 'store_products',
                'store_product_translations' => 'store_products',
                'exhibition_artworks' => 'exhibition_artworks',
            ];

            if (! isset($targets[$table])) {
                return;
            }

            if (in_array($table, ['blog_post_translations', 'platform_page_translations', 'store_product_translations'], true)) {
                $id = (int) ($table === 'blog_post_translations'
                    ? ($model->post_id ?? 0)
                    : ($table === 'platform_page_translations' ? ($model->page_id ?? 0) : ($model->product_id ?? 0)));
            }

            if ($id > 0) {
                app(SyncRunner::class)->runRecord($targets[$table], $id);
            }
        };

        Event::listen('eloquent.saved: *', $handler);
        Event::listen('eloquent.deleted: *', $handler);
    }
}
