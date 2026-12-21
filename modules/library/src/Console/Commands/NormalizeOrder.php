<?php

namespace Modules\Library\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Normalises the library order: books by diploma number, chapters and lessons
 * by their current order/id. Content is never changed.
 */
final class NormalizeOrder extends Command
{
    protected $signature = 'library:normalize-order';

    protected $description = 'Normalise book/chapter/lesson sort_order across the Library.';

    public function handle(): int
    {
        $books = DB::table('library_books')->get(['id', 'title', 'sort_order']);

        $books = $books->sort(function (object $a, object $b): int {
            $na = $this->number($a->title);
            $nb = $this->number($b->title);

            if ($na !== $nb) {
                return $na <=> $nb;
            }

            return strcmp((string) $a->title, (string) $b->title);
        })->values();

        foreach ($books as $index => $book) {
            DB::table('library_books')->where('id', $book->id)->update(['sort_order' => $index + 1]);
        }

        $chapters = 0;
        foreach ($books as $book) {
            $rows = DB::table('library_chapters')->where('book_id', $book->id)->orderBy('id')->get(['id']);
            foreach ($rows as $index => $chapter) {
                DB::table('library_chapters')->where('id', $chapter->id)->update(['sort_order' => $index + 1]);
                $chapters++;
            }

            $lessons = DB::table('library_lessons')
                ->whereIn('chapter_id', $rows->pluck('id')->all())
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id']);

            foreach ($lessons as $index => $lesson) {
                DB::table('library_lessons')->where('id', $lesson->id)->update(['sort_order' => $index + 1]);
            }
        }

        $this->info(sprintf('Normalised %d book(s) and %d chapter(s).', $books->count(), $chapters));

        return self::SUCCESS;
    }

    private function number(string $title): int
    {
        if (preg_match('/(\d+)\s*$/u', trim($title), $matches) === 1) {
            return (int) $matches[1];
        }

        return 9999;
    }
}
