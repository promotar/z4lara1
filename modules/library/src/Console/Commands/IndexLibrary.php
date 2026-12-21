<?php

namespace Modules\Library\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Library\Services\LessonIndexer;
use Throwable;

final class IndexLibrary extends Command
{
    protected $signature = 'library:index
        {--book= : Limit to one book slug}
        {--lesson= : Limit to one lesson slug}
        {--missing : Only lessons that have no embedded chunks yet}';

    protected $description = 'Rebuild chunks and embeddings (pgvector) for Library lessons.';

    public function handle(LessonIndexer $indexer): int
    {
        $query = DB::table('library_lessons as l')
            ->join('library_chapters as c', 'c.id', '=', 'l.chapter_id')
            ->join('library_books as b', 'b.id', '=', 'c.book_id')
            ->select('l.*');

        $book = trim((string) $this->option('book'));
        if ($book !== '') {
            $query->where('b.slug', $book);
        }

        $lesson = trim((string) $this->option('lesson'));
        if ($lesson !== '') {
            $query->where('l.slug', $lesson);
        }

        if ((bool) $this->option('missing')) {
            $query->whereNotExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('library_chunks as ch')
                    ->whereColumn('ch.lesson_id', 'l.id')
                    ->where('ch.embedded', true);
            });
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            $this->info('No lessons to index.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();
        $failed = 0;

        $query->orderBy('l.id')->chunk(50, function ($lessons) use ($indexer, $bar, &$failed): void {
            foreach ($lessons as $row) {
                try {
                    $indexer->index($row);
                } catch (Throwable $exception) {
                    $failed++;
                    $this->newLine();
                    $this->error('Lesson '.$row->id.': '.$exception->getMessage());
                }
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf('Indexed %d lesson(s), %d failed.', $total - $failed, $failed));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
