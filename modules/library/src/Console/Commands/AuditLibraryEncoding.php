<?php

namespace Modules\Library\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Library\Services\LibraryService;

/**
 * Finds titles that were stored as a run of question marks ("??????") because a
 * client sent the API payload in a non-UTF-8 encoding, and can repair them with
 * an explicit replacement title.
 */
final class AuditLibraryEncoding extends Command
{
    protected $signature = 'library:audit-encoding
        {--apply : Replace the corrupted titles with the value of --title}
        {--scope=all : books, chapters, lessons or all}
        {--title= : Replacement title (required with --apply)}';

    protected $description = 'Find (and optionally repair) library titles stored as question marks because of a broken client encoding.';

    /** @var array<string, array{base:string, translations:string}> */
    private array $targets = [
        'books' => ['base' => 'library_books', 'translations' => 'library_book_translations'],
        'chapters' => ['base' => 'library_chapters', 'translations' => 'library_chapter_translations'],
        'lessons' => ['base' => 'library_lessons', 'translations' => 'library_lesson_translations'],
    ];

    public function handle(LibraryService $library): int
    {
        $scope = (string) $this->option('scope');
        $scopes = $scope === 'all' ? array_keys($this->targets) : [$scope];

        foreach ($scopes as $name) {
            if (! isset($this->targets[$name])) {
                $this->error(sprintf('Unknown scope "%s". Use books, chapters, lessons or all.', $name));

                return self::FAILURE;
            }
        }

        $apply = (bool) $this->option('apply');
        $title = trim((string) $this->option('title'));

        if ($apply && $title === '') {
            $this->error('--apply requires --title="..."');

            return self::FAILURE;
        }

        $total = 0;
        $repaired = 0;

        foreach ($scopes as $name) {
            $target = $this->targets[$name];
            $rows = $this->corrupted($target['base']);
            $translations = $this->corrupted($target['translations']);

            $total += $rows->count() + $translations->count();

            $this->line(sprintf(
                '%s: %d base, %d translations',
                $name,
                $rows->count(),
                $translations->count(),
            ));

            foreach ($rows->take(5) as $row) {
                $this->line('  #'.$row->id.' '.$row->title);
            }

            if (! $apply) {
                continue;
            }

            foreach ([$target['base'] => $rows, $target['translations'] => $translations] as $table => $collection) {
                if ($collection->isEmpty()) {
                    continue;
                }

                $repaired += DB::table($table)
                    ->whereIn('id', $collection->pluck('id')->all())
                    ->update(['title' => $title, 'updated_at' => now()]);
            }
        }

        if ($total === 0) {
            $this->info('No corrupted titles found.');

            return self::SUCCESS;
        }

        if (! $apply) {
            $this->warn('Run again with --apply --title="..." to repair the titles above.');

            return self::SUCCESS;
        }

        $library->reindexAll();
        $this->info(sprintf('Repaired %d title(s) and rebuilt reader pages and the search index.', $repaired));

        return self::SUCCESS;
    }

    /** @return Collection<int, object> */
    private function corrupted(string $table): Collection
    {
        return DB::table($table)
            ->select(['id', 'title'])
            ->whereRaw("title <> '' AND title = REPEAT('?', CHAR_LENGTH(title))")
            ->get();
    }
}
