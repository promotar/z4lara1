<?php

namespace Modules\Library\Seo;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LibrarySeoContentProvider
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'library_book' => [
                'type' => 'library_book',
                'sitemap_file' => 'library',
                'module' => 'library',
                'label_key' => 'seo::ui.content_type_library_book',
                'table' => 'library_books',
                'extra_key' => 'library_book_id',
                'custom_title' => ['title'],
                'custom_description' => ['summary'],
                'public_route' => 'library.book',
                'public_parameter' => 'book',
                'public_prefix' => 'library',
                'admin_route' => 'admin.plugins.library.books.index',
                'url_pattern' => '#^/library/[^/]+$#',
                'records' => fn (): Builder => DB::table('library_books')
                    ->select(['id', 'title', 'slug', 'summary', 'updated_at'])
                    ->where('status', 'published'),
                'record_for_url' => static function (string $url, array $segments): ?int {
                    $id = DB::table('library_books')->where('slug', $segments[1] ?? '')->where('status', 'published')->value('id');

                    return $id ? (int) $id : null;
                },
            ],
        ];
    }

    /**
     * @return array{type:string,id:int}|null
     */
    public function resolveContent(Request $request): ?array
    {
        if ((string) ($request->route()?->getName() ?? '') !== 'library.book') {
            return null;
        }

        $slug = trim((string) ($request->route('book') ?: $request->segment(2)));

        if ($slug === '') {
            return null;
        }

        $id = DB::table('library_books')->where('slug', $slug)->where('status', 'published')->value('id');

        return $id ? ['type' => 'library_book', 'id' => (int) $id] : null;
    }

    private function column(string $table, string $column): bool
    {
        try {
            return Schema::hasColumn($table, $column);
        } catch (\Throwable) {
            return false;
        }
    }
}
