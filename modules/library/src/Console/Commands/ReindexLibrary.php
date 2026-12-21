<?php

namespace Modules\Library\Console\Commands;

use Illuminate\Console\Command;
use Modules\Library\Services\LibraryService;

final class ReindexLibrary extends Command
{
    protected $signature = 'library:reindex {--book= : Limit to one book slug}';

    protected $description = 'Rebuild the library reader pages and search index.';

    public function handle(LibraryService $library): int
    {
        $book = $this->option('book');
        $result = $library->reindexAll($book !== null && $book !== '' ? (string) $book : null);

        $this->info(sprintf(
            'Library reindexed: %d lessons, %d media items.',
            $result['lessons'] ?? 0,
            $result['media'] ?? 0,
        ));

        return self::SUCCESS;
    }
}
