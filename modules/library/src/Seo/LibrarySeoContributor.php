<?php

namespace Modules\Library\Seo;

use App\Platform\Core\Seo\SeoContributor;
use App\Platform\Core\Seo\SeoData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

final class LibrarySeoContributor implements SeoContributor
{
    public function module(): string
    {
        return 'library';
    }

    public function supports(Request $request): bool
    {
        return in_array($request->route()?->getName(), ['library.index', 'library.book'], true);
    }

    public function contribute(SeoData $seo, Request $request): void
    {
        try {
            $routeName = (string) ($request->route()?->getName() ?? '');

            if ($routeName === 'library.book') {
                $slug = trim((string) ($request->route('book') ?: $request->segment(2)));
                $book = DB::table('library_books')->where('slug', $slug)->where('status', 'published')->first();

                if ($book === null) {
                    return;
                }

                $translation = DB::table('library_book_translations')
                    ->where('book_id', $book->id)
                    ->where('locale', app()->getLocale())
                    ->first();
                $title = trim((string) ($translation?->seo_title ?? '')) ?: trim((string) ($book->title ?? ''));
                $description = trim((string) ($translation?->seo_description ?? '')) ?: trim((string) ($translation?->summary ?? $book->summary ?? ''));

                $seo->title = $title !== '' ? $title : null;
                $seo->description = $description !== '' ? $description : null;
                $seo->canonical = route('library.book', ['book' => $slug]);
                $seo->ogType = 'book';
                $seo->ogTitle = $title !== '' ? $title : null;
                $seo->ogDescription = $description !== '' ? $description : null;
                $seo->twitterTitle = $seo->ogTitle;
                $seo->twitterDescription = $seo->ogDescription;
                $seo->extra['library_book_id'] = (int) $book->id;
                $seo->extra['seo_content_type'] = 'library_book';
                $seo->extra['seo_content_id'] = (int) $book->id;
                $seo->extra['content_title'] = $title;
                $seo->extra['content_description'] = $description;
                $seo->extra['replace_title'] = true;
                $seo->schema[] = array_filter([
                    '@context' => 'https://schema.org',
                    '@type' => 'Book',
                    'name' => $title,
                    'description' => $description,
                    'url' => $seo->canonical,
                    'inLanguage' => str_replace('_', '-', app()->getLocale()),
                ], static fn (mixed $value): bool => $value !== null && $value !== '');
            } else {
                $title = __('library::front.title');
                $description = __('library::front.subtitle');
                $seo->title = $title;
                $seo->description = $description;
                $seo->canonical = route('library.index');
                $seo->ogType = 'website';
                $seo->ogTitle = $title;
                $seo->ogDescription = $description;
                $seo->twitterTitle = $title;
                $seo->twitterDescription = $description;
                $seo->extra['replace_title'] = true;
                $seo->schema[] = array_filter([
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $title,
                    'description' => $description,
                    'url' => $seo->canonical,
                    'inLanguage' => str_replace('_', '-', app()->getLocale()),
                ], static fn (mixed $value): bool => $value !== null && $value !== '');
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
