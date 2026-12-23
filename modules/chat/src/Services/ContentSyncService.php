<?php

namespace Modules\Chat\Services;

use App\Platform\Core\Localization\PlatformLocale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Support\ChatSettings;
use Throwable;

/**
 * Harvests public site content (blog posts, course pages, platform pages) into
 * automatic chat sources, then indexes them in the vector store.
 */
final class ContentSyncService
{
    public function __construct(
        private readonly SourceIndexer $indexer,
        private readonly ChatSettings $settings,
    ) {}

    /** @return array<string,mixed> */
    public function syncAll(string $only = 'all'): array
    {
        $settings = $this->settings->current();
        $defaultLocale = $this->defaultLocale();
        $seen = [];
        $result = [
            'blog' => 0,
            'lms' => 0,
            'page' => 0,
            'product' => 0,
            'artwork' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        try {
            if (($only === 'all' || $only === 'blog') && ! empty($settings['sync_blog'])) {
                $this->syncBlog($defaultLocale, $seen, $result);
            }

            if (($only === 'all' || $only === 'lms') && ! empty($settings['sync_courses'])) {
                $this->syncCourses($defaultLocale, $seen, $result);
            }

            if (($only === 'all' || $only === 'pages') && ! empty($settings['sync_pages'])) {
                $this->syncPages($defaultLocale, $seen, $result);
            }

            if (($only === 'all' || $only === 'products') && ! empty($settings['sync_products'])) {
                $this->syncProducts($defaultLocale, $seen, $result);
            }

            if (($only === 'all' || $only === 'artworks') && ! empty($settings['sync_artworks'])) {
                $this->syncArtworks($defaultLocale, $seen, $result);
            }

            // Only a full sync may disable sources that are no longer present.
            // A scoped sync (pages/products/...) must not touch other types.
            if ($only === 'all') {
                $stale = DB::table('chat_sources')->where('is_auto', true);
                if ($seen !== []) {
                    $stale->whereNotIn('id', $seen);
                }
                $stale->update(['enabled' => false, 'updated_at' => now()]);
            }

            DB::table('chat_settings')->where('id', 1)->update([
                'last_content_sync_at' => now(),
                'content_sync_error' => $result['errors'] === [] ? null : mb_substr(implode("\n", $result['errors']), 0, 2000),
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            DB::table('chat_settings')->where('id', 1)->update([
                'last_content_sync_at' => now(),
                'content_sync_error' => mb_substr($exception->getMessage(), 0, 2000),
                'updated_at' => now(),
            ]);

            $result['errors'][] = $exception->getMessage();
            Log::warning('Chat content sync failed.', ['error' => $exception->getMessage()]);
        }

        return $result;
    }

    /** @param list<int> $seen @param array<string,mixed> $result */
    private function syncBlog(string $defaultLocale, array &$seen, array &$result, ?int $onlyId = null): void
    {
        $posts = DB::table('blog_posts')
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->when($onlyId !== null, static fn ($query) => $query->where('id', $onlyId))
            ->orderBy('id')
            ->get();

        foreach ($posts as $post) {
            $this->upsert(
                'blog',
                'blog:'.$post->id,
                $defaultLocale,
                (string) $post->title,
                (string) $post->title."\n".(string) $post->excerpt."\n".(string) $post->content,
                url('/blog/'.$post->slug),
                $post->published_at,
                $seen,
                $result,
            );

            $translations = DB::table('blog_post_translations')->where('post_id', $post->id)->get();

            foreach ($translations as $translation) {
                if ((string) $translation->locale === $defaultLocale) {
                    continue;
                }

                $slug = trim((string) ($translation->slug ?? '')) ?: (string) $post->slug;

                $this->upsert(
                    'blog',
                    'blog:'.$post->id,
                    (string) $translation->locale,
                    (string) $translation->title,
                    (string) $translation->title."\n".(string) $translation->excerpt."\n".(string) $translation->content,
                    url('/blog/'.$slug).'?lang='.$translation->locale,
                    $post->published_at,
                    $seen,
                    $result,
                );
            }
        }
    }

    /** @param list<int> $seen @param array<string,mixed> $result */
    private function syncCourses(string $defaultLocale, array &$seen, array &$result, ?int $onlyId = null): void
    {
        $courses = DB::table('lms_courses')
            ->where('status', 'published')
            ->when($onlyId !== null, static fn ($query) => $query->where('id', $onlyId))
            ->orderBy('id')
            ->get();

        foreach ($courses as $course) {
            $lessonTitles = DB::table('lms_lessons')
                ->where('course_id', $course->id)
                ->where('status', 'published')
                ->orderBy('module_order')
                ->orderBy('lesson_order')
                ->pluck('title')
                ->filter()
                ->values();

            $content = implode("\n", array_filter([
                (string) $course->title,
                (string) $course->subtitle,
                (string) $course->short_description,
                (string) $course->description,
                (string) $course->overview,
                (string) $course->outcomes,
                (string) $course->requirements,
                (string) $course->target_audience,
                (string) $course->faqs,
            ]));

            if ($lessonTitles->isNotEmpty()) {
                $content .= "\n\nالدروس:\n".$lessonTitles->implode("\n");
            }

            $this->upsert(
                'lms',
                'lms:'.$course->id,
                $defaultLocale,
                (string) $course->title,
                $content,
                url('/courses/'.$course->slug),
                $course->published_at ?: $course->created_at,
                $seen,
                $result,
            );

            $freeLessons = DB::table('lms_lessons')
                ->where('course_id', $course->id)
                ->where('status', 'published')
                ->where('free_preview', true)
                ->orderBy('module_order')
                ->orderBy('lesson_order')
                ->get();

            foreach ($freeLessons as $lesson) {
                $lessonContent = implode("\n", array_filter([
                    (string) $lesson->title,
                    (string) $lesson->module_title,
                    (string) $lesson->description,
                    (string) $lesson->content,
                ]));

                $this->upsert(
                    'lms',
                    'lms-lesson:'.$lesson->id,
                    $defaultLocale,
                    (string) $lesson->title,
                    $lessonContent,
                    url('/courses/'.$course->slug.'/preview/'.$lesson->slug),
                    $course->published_at ?: $course->created_at,
                    $seen,
                    $result,
                );
            }
        }
    }

    /** @param list<int> $seen @param array<string,mixed> $result */
    private function syncPages(string $defaultLocale, array &$seen, array &$result, ?int $onlyId = null): void
    {
        $pages = DB::table('platform_pages')
            ->where('content_type', 'page')
            ->where('status', 'published')
            ->when($onlyId !== null, static fn ($query) => $query->where('id', $onlyId))
            ->orderBy('id')
            ->get();

        foreach ($pages as $page) {
            $body = (string) ($page->content ?: $page->html ?: $page->vvvebjs_html);

            $this->upsert(
                'page',
                'page:'.$page->id,
                $defaultLocale,
                (string) $page->title,
                (string) $page->title."\n".$body,
                url('/pages/'.$page->slug),
                $page->published_at ?: $page->updated_at,
                $seen,
                $result,
            );

            $translations = DB::table('platform_page_translations')->where('page_id', $page->id)->get();

            foreach ($translations as $translation) {
                if ((string) $translation->locale === $defaultLocale) {
                    continue;
                }

                $translatedBody = (string) ($translation->html ?: $translation->vvvebjs_html);

                $this->upsert(
                    'page',
                    'page:'.$page->id,
                    (string) $translation->locale,
                    (string) ($translation->title ?: $page->title),
                    (string) ($translation->title ?: $page->title)."\n".$translatedBody,
                    url('/pages/'.$page->slug).'?lang='.$translation->locale,
                    $page->published_at ?: $page->updated_at,
                    $seen,
                    $result,
                );
            }
        }
    }

    /** @param list<int> $seen @param array<string,mixed> $result */
    private function syncProducts(string $defaultLocale, array &$seen, array &$result, ?int $onlyId = null): void
    {
        $products = DB::table('store_products')
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->when($onlyId !== null, static fn ($query) => $query->where('id', $onlyId))
            ->orderBy('id')
            ->get();

        foreach ($products as $product) {
            $translations = DB::table('store_product_translations')->where('product_id', $product->id)->get();

            foreach ($translations as $translation) {
                $slug = trim((string) ($translation->slug ?? ''));
                if ($slug === '') {
                    continue;
                }

                $content = implode("\n", array_filter([
                    (string) $translation->name,
                    (string) $translation->short_description,
                    (string) $translation->description,
                    (string) $product->artist_name,
                    (string) $product->tags,
                    (string) $product->type_code,
                ]));

                $this->upsert(
                    'product',
                    'product:'.$product->id,
                    (string) $translation->locale,
                    (string) $translation->name,
                    $content,
                    $this->productUrl($slug, (string) $translation->locale, $defaultLocale),
                    $product->published_at ?: $product->created_at,
                    $seen,
                    $result,
                );
            }
        }
    }

    /** @param list<int> $seen @param array<string,mixed> $result */
    private function syncArtworks(string $defaultLocale, array &$seen, array &$result, ?int $onlyId = null): void
    {
        $artworks = DB::table('exhibition_artworks')
            ->where('state', 'published')
            ->when($onlyId !== null, static fn ($query) => $query->where('id', $onlyId))
            ->orderBy('id')
            ->get();

        foreach ($artworks as $artwork) {
            $content = implode("\n", array_filter([
                (string) $artwork->title,
                (string) $artwork->short_description,
                (string) $artwork->detailed_description,
                (string) $artwork->artwork_story,
                (string) $artwork->technique,
                (string) $artwork->material,
                (string) $artwork->category,
                (string) $artwork->artistic_style,
                (string) $artwork->subject,
                (string) $artwork->collection_name,
                (string) $artwork->keywords,
                (string) $artwork->image_alt_text,
            ]));

            $permalink = trim((string) ($artwork->slug ?: $artwork->public_id));

            $this->upsert(
                'artwork',
                'artwork:'.$artwork->id,
                $defaultLocale,
                (string) $artwork->title,
                $content,
                $this->artworkUrl($permalink, $defaultLocale),
                $artwork->published_at ?: $artwork->created_at,
                $seen,
                $result,
            );
        }
    }

    /**
     * Sync exactly one record (used by model events for immediate indexing).
     *
     * @return array<string,mixed>
     */
    public function syncRecord(string $table, int $id): array
    {
        $defaultLocale = $this->defaultLocale();
        $seen = [];
        $result = ['blog' => 0, 'lms' => 0, 'page' => 0, 'product' => 0, 'artwork' => 0, 'skipped' => 0, 'errors' => []];

        switch ($table) {
            case 'blog_posts':
                if (! DB::table('blog_posts')->where('id', $id)->where('status', 'published')->where('visibility', 'public')->exists()) {
                    $this->disable('blog', 'blog:'.$id);
                    break;
                }
                $this->syncBlog($defaultLocale, $seen, $result, $id);
                break;

            case 'lms_courses':
                if (! DB::table('lms_courses')->where('id', $id)->where('status', 'published')->exists()) {
                    $this->disable('lms', 'lms:'.$id);
                    break;
                }
                $this->syncCourses($defaultLocale, $seen, $result, $id);
                break;

            case 'lms_lessons':
                $courseId = (int) DB::table('lms_lessons')->where('id', $id)->value('course_id');
                $lessonPublic = DB::table('lms_lessons')->where('id', $id)->where('status', 'published')->where('free_preview', true)->exists();
                if (! $lessonPublic) {
                    $this->disable('lms', 'lms-lesson:'.$id);
                }
                if ($courseId > 0) {
                    $this->syncCourses($defaultLocale, $seen, $result, $courseId);
                }
                break;

            case 'platform_pages':
                if (! DB::table('platform_pages')->where('id', $id)->where('content_type', 'page')->where('status', 'published')->exists()) {
                    $this->disable('page', 'page:'.$id);
                    break;
                }
                $this->syncPages($defaultLocale, $seen, $result, $id);
                break;

            case 'store_products':
                if (! DB::table('store_products')->where('id', $id)->where('status', 'published')->where('visibility', 'public')->exists()) {
                    $this->disable('product', 'product:'.$id);
                    break;
                }
                $this->syncProducts($defaultLocale, $seen, $result, $id);
                break;

            case 'exhibition_artworks':
                if (! DB::table('exhibition_artworks')->where('id', $id)->where('state', 'published')->exists()) {
                    $this->disable('artwork', 'artwork:'.$id);
                    break;
                }
                $this->syncArtworks($defaultLocale, $seen, $result, $id);
                break;
        }

        return $result;
    }

    private function disable(string $origin, string $originId): void
    {
        DB::table('chat_sources')
            ->where('origin', $origin)
            ->where('origin_id', $originId)
            ->update(['enabled' => false, 'updated_at' => now()]);

        $this->log($origin, $originId, null, 'disabled');
    }

    private function productUrl(string $slug, string $locale, string $defaultLocale): string
    {
        try {
            $catalog = app(\Modules\Store\Application\Storefront\StorefrontCatalogService::class);
            $url = $catalog->productUrlBySlug($slug, $locale);
        } catch (Throwable) {
            $url = rtrim((string) url('/'), '/').'/shop/products/'.rawurlencode($slug).'/';
            if ($locale !== $defaultLocale) {
                $url .= '?lang='.$locale;
            }
        }

        return $url;
    }

    private function artworkUrl(string $permalink, string $defaultLocale): string
    {
        try {
            return route('exhibitions.artworks.show', $permalink);
        } catch (Throwable) {
            return url('/artworks/'.$permalink);
        }
    }

    /** @param list<int> $seen @param array<string,mixed> $result */
    private function upsert(
        string $origin,
        string $originId,
        string $locale,
        string $title,
        string $rawContent,
        string $url,
        mixed $sourceDate,
        array &$seen,
        array &$result,
    ): void {
        $content = $this->plain($rawContent);
        $title = trim($title);
        $date = $this->normalizeDate($sourceDate);

        if ($title === '' || mb_strlen($content) < 20) {
            return;
        }

        $checksum = hash('sha256', $title."\n".$content."\n".$url."\n".($date ?? ''));
        $existing = DB::table('chat_sources')
            ->where('origin', $origin)
            ->where('origin_id', $originId)
            ->where('locale', $locale)
            ->first();

        if ($existing !== null) {
            $seen[] = (int) $existing->id;

            if ((string) $existing->checksum === $checksum && (string) $existing->status === 'ready') {
                $result['skipped']++;
                $this->log($origin, $originId, $locale, 'skipped');
                return;
            }

            DB::table('chat_sources')->where('id', $existing->id)->update([
                'title' => mb_substr($title, 0, 255),
                'content' => $content,
                'url' => $url,
                'source_date' => $date,
                'status' => 'ready',
                'error' => null,
                'checksum' => $checksum,
                'last_synced_at' => now(),
                'updated_at' => now(),
            ]);

            $source = DB::table('chat_sources')->where('id', $existing->id)->first();

            if ((bool) $source->enabled) {
                try {
                    $indexed = $this->indexer->index($source);
                    $result[$origin]++;
                    $this->log($origin, $originId, $locale, 'updated', (int) ($indexed['chunks'] ?? 0));
                } catch (Throwable $exception) {
                    $result['errors'][] = $origin.' #'.$originId.': '.$exception->getMessage();
                    $this->log($origin, $originId, $locale, 'error', 0, $exception->getMessage());
                }
            } else {
                $result['skipped']++;
                $this->log($origin, $originId, $locale, 'skipped', 0, 'disabled');
            }

            return;
        }

        $id = (int) DB::table('chat_sources')->insertGetId([
            'type' => 'text',
            'title' => mb_substr($title, 0, 255),
            'content' => $content,
            'url' => $url,
            'enabled' => true,
            'status' => 'ready',
            'source_date' => $date,
            'error' => null,
            'origin' => $origin,
            'origin_id' => $originId,
            'locale' => $locale,
            'is_auto' => true,
            'checksum' => $checksum,
            'last_synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $seen[] = $id;
        $source = DB::table('chat_sources')->where('id', $id)->first();

        try {
            $indexed = $this->indexer->index($source);
            $result[$origin]++;
            $this->log($origin, $originId, $locale, 'created', (int) ($indexed['chunks'] ?? 0));
        } catch (Throwable $exception) {
            $result['errors'][] = $origin.' #'.$originId.': '.$exception->getMessage();
            $this->log($origin, $originId, $locale, 'error', 0, $exception->getMessage());
        }
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return \Illuminate\Support\Carbon::parse($value)->toDateTimeString();
        } catch (Throwable) {
            return null;
        }
    }

    private function log(string $origin, string $originId, ?string $locale, string $action, int $chunks = 0, ?string $message = null): void
    {
        try {
            DB::table('chat_sync_logs')->insert([
                'origin' => $origin,
                'origin_id' => $originId,
                'locale' => $locale !== null ? mb_substr($locale, 0, 12) : null,
                'action' => $action,
                'chunks' => max(0, $chunks),
                'message' => $message !== null ? mb_substr($message, 0, 2000) : null,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // Logging must never break the sync.
        }
    }

    private function defaultLocale(): string
    {
        try {
            return (string) app(PlatformLocale::class)->defaultCode();
        } catch (Throwable) {
            return 'ar';
        }
    }

    private function plain(string $html): string
    {
        $html = preg_replace('/<(script|style|noscript|svg|iframe|template)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $html = preg_replace('/<(br|hr)\s*\/?>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<\/(p|div|li|h[1-6]|tr|blockquote|section|article)>/i', "\n", $html) ?? $html;
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
