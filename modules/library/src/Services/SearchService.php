<?php

namespace Modules\Library\Services;

use Illuminate\Support\Facades\DB;
use Modules\Library\Support\Settings;
use Modules\Library\Support\TextNormalizer;

/**
 * Token-position search over the library. Supports Arabic and English with
 * any/all/phrase/near/prefix/exact modes, field and hierarchy filters, image
 * results and highlighted snippets.
 */
final class SearchService
{
    public function __construct(
        private readonly TextNormalizer $normalizer,
        private readonly Settings $settings,
    ) {}

    public function indexLesson(int $lessonId, string $locale, string $title, string $summary, string $contentHtml): void
    {
        DB::table('library_search_terms')
            ->where('lesson_id', $lessonId)
            ->where('locale', $locale)
            ->whereIn('field', ['title', 'content'])
            ->delete();

        $this->insertTerms($lessonId, null, $locale, 'title', trim($title.' '.$summary));
        $this->insertTerms($lessonId, null, $locale, 'content', $this->normalizer->plainText($contentHtml));
    }

    public function indexMedia(object $media): void
    {
        DB::table('library_search_terms')->where('media_id', (int) $media->id)->delete();

        if (empty($media->lesson_id)) {
            return;
        }

        $text = trim(implode(' ', array_filter([
            (string) ($media->alt ?? ''),
            (string) ($media->caption ?? ''),
            (string) ($media->filename ?? ''),
        ])));

        $this->insertTerms(
            (int) $media->lesson_id,
            (int) $media->id,
            (string) ($media->locale ?: ''),
            'image',
            $text,
        );
    }

    public function removeForLesson(int $lessonId, ?string $locale = null): void
    {
        $query = DB::table('library_search_terms')->where('lesson_id', $lessonId);
        if ($locale !== null) {
            $query->where('locale', $locale);
        }
        $query->delete();
    }

    /**
     * @param  array<string,mixed>  $params
     * @return array<string,mixed>
     */
    public function query(array $params): array
    {
        $query = trim((string) ($params['q'] ?? ''));
        $mode = (string) ($params['mode'] ?? 'any');
        $mode = in_array($mode, ['any', 'all', 'phrase', 'near', 'prefix', 'exact'], true) ? $mode : 'any';
        $fields = array_values(array_intersect(
            (array) ($params['fields'] ?? ['title', 'content']),
            ['title', 'content', 'image'],
        ));
        if ($fields === []) {
            $fields = ['title', 'content'];
        }
        $locales = array_values(array_filter((array) ($params['locales'] ?? [])));
        if ($locales === []) {
            $locales = [(string) ($params['locale'] ?? 'ar')];
        }
        $limit = max(1, min(100, (int) ($params['limit'] ?? $this->settings->current()['results_per_page'])));
        $page = max(1, (int) ($params['page'] ?? 1));
        $publishedOnly = (bool) ($params['published'] ?? true);
        $defaultLocale = (string) ($params['default_locale'] ?? ($locales[0] ?? 'ar'));
        $nearDistance = max(1, (int) ($params['near_distance'] ?? $this->settings->current()['near_distance']));
        $prefixEnabled = (bool) ($params['prefix_enabled'] ?? $this->settings->current()['enable_prefix']);
        $nearEnabled = (bool) ($params['near_enabled'] ?? $this->settings->current()['enable_near']);

        $tokens = array_values(array_unique($this->normalizer->tokens($query)));
        $tokens = array_slice($tokens, 0, 24);

        if ($tokens === [] || ($mode === 'prefix' && ! $prefixEnabled) || ($mode === 'near' && ! $nearEnabled)) {
            return $this->emptyResult($query, $mode, $page, $limit);
        }

        $prefix = $mode === 'prefix';

        $rows = DB::table('library_search_terms as t')
            ->join('library_lessons as l', 'l.id', '=', 't.lesson_id')
            ->join('library_chapters as c', 'c.id', '=', 'l.chapter_id')
            ->join('library_books as b', 'b.id', '=', 'c.book_id')
            ->when($publishedOnly, function ($builder): void {
                $builder->where('b.status', 'published')
                    ->where('c.status', 'published')
                    ->where('l.status', 'published');
            })
            ->when(! empty($params['book']), fn ($builder) => $builder->where('b.slug', (string) $params['book']))
            ->when(! empty($params['chapter']), fn ($builder) => $builder->where('c.slug', (string) $params['chapter']))
            ->when(! empty($params['lesson']), fn ($builder) => $builder->where('l.slug', (string) $params['lesson']))
            ->whereIn('t.locale', $locales)
            ->whereIn('t.field', $fields)
            ->where(function ($builder) use ($tokens, $prefix): void {
                foreach ($tokens as $token) {
                    if ($prefix) {
                        $builder->orWhere('t.term', 'like', $token.'%');
                    } else {
                        $builder->orWhere('t.term', $token);
                    }
                }
            })
            ->limit(8000)
            ->get(['t.lesson_id', 't.media_id', 't.locale', 't.field', 't.term', 't.positions']);

        $grouped = [];
        foreach ($rows as $row) {
            $lessonId = (int) $row->lesson_id;
            $locale = (string) $row->locale;
            $field = (string) $row->field;
            $term = (string) $row->term;
            $positions = array_values(array_filter(array_map('intval', explode(',', (string) $row->positions))));
            $grouped[$lessonId][$locale][$field][$term] = $positions;
            if ($row->media_id !== null) {
                $grouped[$lessonId][$locale]['_media'][(int) $row->media_id] = true;
            }
        }

        $lessonMatches = [];
        $imageMatches = [];

        foreach ($grouped as $lessonId => $localeGroups) {
            foreach ($localeGroups as $locale => $fieldsData) {
                if ($locale === '_media') {
                    continue;
                }
                $mediaIds = array_keys($fieldsData['_media'] ?? []);
                unset($fieldsData['_media']);

                $bestScore = 0;
                $matched = false;
                foreach ($fieldsData as $field => $terms) {
                    $positionsByToken = [];
                    $present = 0;
                    foreach ($tokens as $token) {
                        $positions = $this->positionsFor($terms, $token, $prefix);
                        $positionsByToken[] = $positions;
                        if ($positions !== []) {
                            $present++;
                        }
                    }

                    $fieldMatch = match ($mode) {
                        'any' => $present > 0,
                        'all', 'prefix' => $present === count($tokens),
                        'phrase', 'exact' => $present === count($tokens) && $this->sequence($positionsByToken, 1),
                        'near' => $present === count($tokens) && $this->sequence($positionsByToken, $nearDistance),
                        default => false,
                    };

                    if (! $fieldMatch) {
                        continue;
                    }

                    $matched = true;
                    $weight = match ($field) {
                        'title' => 5,
                        'image' => 4,
                        default => 1,
                    };
                    $score = $weight * $present;
                    if (in_array($mode, ['phrase', 'near', 'exact'], true)) {
                        $score += 3;
                    }
                    if ($mode === 'all') {
                        $score += 2;
                    }
                    if ($field === 'title' && $present === count($tokens)) {
                        $score += 5;
                    }
                    $bestScore = max($bestScore, $score);
                }

                if (! $matched) {
                    continue;
                }

                $lessonMatches[] = [
                    'lesson_id' => (int) $lessonId,
                    'locale' => $locale,
                    'score' => $bestScore,
                    'media_ids' => $mediaIds,
                ];
            }
        }

        $lessonResults = $this->hydrateLessons($lessonMatches, $tokens, $mode, $nearDistance, $prefix, $defaultLocale);
        $images = $this->hydrateImages($lessonMatches, $tokens, $prefix, $defaultLocale);

        $totalLessons = count($lessonResults);
        $totalImages = count($images);
        $offset = ($page - 1) * $limit;
        $pagedLessons = array_slice($lessonResults, $offset, $limit);

        return [
            'query' => $query,
            'mode' => $mode,
            'tokens' => $tokens,
            'page' => $page,
            'per_page' => $limit,
            'lesson_total' => $totalLessons,
            'image_total' => $totalImages,
            'lessons' => $pagedLessons,
            'images' => array_slice($images, $offset, $limit),
            'locales' => $locales,
        ];
    }

    /**
     * @param  array<string, list<int>>  $terms
     * @return list<int>
     */
    private function positionsFor(array $terms, string $token, bool $prefix): array
    {
        $positions = [];
        foreach ($terms as $term => $termPositions) {
            $matches = $prefix ? str_starts_with((string) $term, $token) : ((string) $term === $token);
            if ($matches) {
                $positions = array_merge($positions, $termPositions);
            }
        }
        $positions = array_values(array_unique($positions));
        sort($positions);

        return $positions;
    }

    /**
     * @param  list<list<int>>  $positionsByToken
     */
    private function sequence(array $positionsByToken, int $maxGap): bool
    {
        $first = $positionsByToken[0] ?? [];
        foreach ($first as $start) {
            $previous = $start;
            $ok = true;
            $count = count($positionsByToken);
            for ($index = 1; $index < $count; $index++) {
                $next = null;
                foreach ($positionsByToken[$index] as $candidate) {
                    $gap = $candidate - $previous;
                    if ($gap > 0 && $gap <= $maxGap) {
                        $next = $candidate;
                        break;
                    }
                }
                if ($next === null) {
                    $ok = false;
                    break;
                }
                $previous = $next;
            }
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{lesson_id:int,locale:string,score:int,media_ids:array<int,int>}>  $matches
     * @return list<array<string,mixed>>
     */
    private function hydrateLessons(array $matches, array $tokens, string $mode, int $nearDistance, bool $prefix, string $defaultLocale): array
    {
        if ($matches === []) {
            return [];
        }

        $lessonIds = array_values(array_unique(array_column($matches, 'lesson_id')));
        $lessons = DB::table('library_lessons as l')
            ->join('library_chapters as c', 'c.id', '=', 'l.chapter_id')
            ->join('library_books as b', 'b.id', '=', 'c.book_id')
            ->whereIn('l.id', $lessonIds)
            ->get([
                'l.id as lesson_id', 'l.slug as lesson_slug', 'l.title as lesson_title', 'l.summary as lesson_summary',
                'l.content as lesson_content', 'l.locale as lesson_locale', 'l.updated_at as lesson_updated_at',
                'c.id as chapter_id', 'c.slug as chapter_slug', 'c.title as chapter_title',
                'b.id as book_id', 'b.slug as book_slug', 'b.title as book_title',
            ])
            ->keyBy('lesson_id');

        $lessonTranslations = DB::table('library_lesson_translations')->whereIn('lesson_id', $lessonIds)->get()->keyBy(fn ($row) => $row->lesson_id.'|'.$row->locale);
        $chapterTranslations = DB::table('library_chapter_translations')->whereIn('chapter_id', $lessons->pluck('chapter_id')->unique()->all())->get()->keyBy(fn ($row) => $row->chapter_id.'|'.$row->locale);
        $bookTranslations = DB::table('library_book_translations')->whereIn('book_id', $lessons->pluck('book_id')->unique()->all())->get()->keyBy(fn ($row) => $row->book_id.'|'.$row->locale);

        $results = [];
        foreach ($matches as $match) {
            $lesson = $lessons->get($match['lesson_id']);
            if ($lesson === null) {
                continue;
            }
            $locale = $match['locale'];
            $lessonTranslation = $lessonTranslations->get($lesson->lesson_id.'|'.$locale);
            $chapterTranslation = $chapterTranslations->get($lesson->chapter_id.'|'.$locale);
            $bookTranslation = $bookTranslations->get($lesson->book_id.'|'.$locale);

            $title = $lessonTranslation->title ?? $lesson->lesson_title;
            $summary = $lessonTranslation->summary ?? $lesson->lesson_summary;
            $content = $lessonTranslation->content ?? $lesson->lesson_content;
            $chapterTitle = $chapterTranslation->title ?? $lesson->chapter_title;
            $bookTitle = $bookTranslation->title ?? $lesson->book_title;

            $url = route('library.lesson', [
                'book' => $lesson->book_slug,
                'chapter' => $lesson->chapter_slug,
                'lesson' => $lesson->lesson_slug,
            ]);
            if ($locale !== $defaultLocale) {
                $url .= '?lang='.urlencode($locale);
            }

            $results[] = [
                'type' => 'lesson',
                'score' => (int) $match['score'],
                'locale' => $locale,
                'book' => ['slug' => $lesson->book_slug, 'title' => $bookTitle],
                'chapter' => ['slug' => $lesson->chapter_slug, 'title' => $chapterTitle],
                'lesson' => ['slug' => $lesson->lesson_slug, 'title' => $title],
                'title' => $title,
                'summary' => $summary,
                'snippet' => $this->normalizer->snippet((string) $content, $tokens),
                'updated_at' => (string) $lesson->lesson_updated_at,
                'url' => $url,
            ];
        }

        usort($results, fn (array $a, array $b): int => $b['score'] <=> $a['score'] ?: strcmp($b['updated_at'], $a['updated_at']));

        return $results;
    }

    /**
     * @param  list<array{lesson_id:int,locale:string,score:int,media_ids:array<int,int>}>  $matches
     * @return list<array<string,mixed>>
     */
    private function hydrateImages(array $matches, array $tokens, bool $prefix, string $defaultLocale): array
    {
        $mediaIds = [];
        foreach ($matches as $match) {
            foreach ($match['media_ids'] as $mediaId) {
                $mediaIds[$mediaId] = true;
            }
        }
        if ($mediaIds === []) {
            return [];
        }

        $mediaRows = DB::table('library_media')->whereIn('id', array_keys($mediaIds))->get()->keyBy('id');
        $results = [];
        foreach ($mediaRows as $media) {
            $text = trim(implode(' ', array_filter([(string) $media->alt, (string) $media->caption, (string) $media->filename])));
            $query = implode(' ', $tokens);
            $matchesQuery = true;
            foreach ($tokens as $token) {
                if (mb_stripos($text, $token, 0, 'UTF-8') === false) {
                    $matchesQuery = false;
                    break;
                }
            }
            if (! $matchesQuery) {
                continue;
            }

            $results[] = [
                'type' => 'image',
                'media_id' => (int) $media->id,
                'alt' => (string) $media->alt,
                'caption' => (string) $media->caption,
                'url' => route('library.media', ['path' => ltrim((string) $media->path, '/')]),
                'lesson_id' => $media->lesson_id,
                'locale' => (string) $media->locale,
                'snippet' => $this->normalizer->snippet($text, $tokens),
            ];
        }

        return $results;
    }

    private function insertTerms(int $lessonId, ?int $mediaId, string $locale, string $field, string $text): void
    {
        $terms = $this->normalizer->termsWithPositions($text);
        foreach ($terms as $term => $positions) {
            if ($term === '' || count($positions) === 0) {
                continue;
            }
            DB::table('library_search_terms')->insert([
                'lesson_id' => $lessonId,
                'media_id' => $mediaId,
                'locale' => $locale,
                'field' => $field,
                'term' => mb_substr($term, 0, 120),
                'positions' => implode(',', array_slice($positions, 0, 200)),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /** @return array<string,mixed> */
    private function emptyResult(string $query, string $mode, int $page, int $limit): array
    {
        return [
            'query' => $query,
            'mode' => $mode,
            'tokens' => [],
            'page' => $page,
            'per_page' => $limit,
            'lesson_total' => 0,
            'image_total' => 0,
            'lessons' => [],
            'images' => [],
            'locales' => [],
        ];
    }
}
