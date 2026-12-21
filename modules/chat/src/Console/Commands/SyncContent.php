<?php

namespace Modules\Chat\Console\Commands;

use Illuminate\Console\Command;
use Modules\Chat\Services\ContentSyncService;

final class SyncContent extends Command
{
    protected $signature = 'chat:sync-content {--only=all : all, blog, lms, pages, products or artworks}';

    protected $description = 'Harvest public blog posts, course pages and site pages into chat sources and index them.';

    public function handle(ContentSyncService $sync): int
    {
        $only = (string) $this->option('only');
        if (! in_array($only, ['all', 'blog', 'lms', 'pages', 'products', 'artworks'], true)) {
            $this->error('Invalid --only value. Use all, blog, lms, pages, products or artworks.');

            return self::FAILURE;
        }

        $this->line('Syncing content ('.$only.')...');
        $result = $sync->syncAll($only);

        $this->info(sprintf(
            'Indexed: blog=%d, lms=%d, pages=%d, products=%d, artworks=%d, skipped=%d, errors=%d',
            $result['blog'],
            $result['lms'],
            $result['page'],
            $result['product'],
            $result['artwork'],
            $result['skipped'],
            count($result['errors']),
        ));

        foreach (array_slice($result['errors'], 0, 10) as $error) {
            $this->warn($error);
        }

        return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
