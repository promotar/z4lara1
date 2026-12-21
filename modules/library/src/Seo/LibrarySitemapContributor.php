<?php

namespace Modules\Library\Seo;

use App\Platform\Core\Seo\SitemapContributor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LibrarySitemapContributor implements SitemapContributor
{
    public function module(): string
    {
        return 'library';
    }

    public function sitemapEntries(): iterable
    {
        $columns = ['id', 'slug', 'updated_at'];

        if (! Schema::hasTable('library_books')) {
            return;
        }

        foreach (DB::table('library_books')->where('status', 'published')->orderBy('id')->cursor($columns) as $book) {
            $slug = trim((string) ($book->slug ?? ''));

            if ($slug === '') {
                continue;
            }

            yield [
                'loc' => route('library.book', ['book' => $slug]),
                'lastmod' => $book->updated_at ? (string) $book->updated_at : null,
                'changefreq' => 'weekly',
                'priority' => '0.5',
            ];
        }
    }
}
