<?php

namespace Modules\ContentApi\Resources;

use App\Platform\Core\Localization\PlatformLocale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Blog\Models\Category;
use Modules\Blog\Models\Media;
use Modules\Blog\Models\Post;
use Modules\Blog\Models\PostTranslation;
use Modules\Blog\Models\Tag;
use Modules\ContentApi\Support\ApiException;
use Modules\ContentApi\Support\ApiResult;
use Modules\ContentApi\Support\ContentSanitizer;
use Modules\ContentApi\Support\Settings;
use Modules\ContentApi\Support\UploadGuard;
use Symfony\Component\HttpFoundation\Response;

final class PostsResource extends AbstractContentApiResource
{
    private const TRANSLATION_FIELDS = [
        'title', 'slug', 'excerpt', 'content', 'featured_image', 'featured_image_alt',
        'seo_title', 'seo_description', 'focus_keyword', 'canonical_url',
    ];

    public function __construct(
        Settings $settings,
        private readonly UploadGuard $uploads,
    ) {
        parent::__construct($settings);
    }

    public function key(): string
    {
        return 'posts';
    }

    public function label(): string
    {
        return 'Blog posts';
    }

    public function description(): string
    {
        return 'Publish, edit, delete, restore, export and attach media to Blog posts, including translations and SEO fields.';
    }

    public function index(Request $request): ApiResult
    {
        $filters = $this->validateListFilters($request);
        $query = $this->filteredQuery($filters);
        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);
        $items = collect($paginator->items())->map(fn (Post $post): array => $this->postPayload($post))->values()->all();

        return ApiResult::ok($items, [
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ]);
    }

    public function show(Request $request, string $id): ApiResult
    {
        $post = $this->findPost($id, true);
        $post->load(['category', 'categories', 'tags', 'featuredImage', 'translations']);

        return ApiResult::ok($this->postPayload($post));
    }

    public function store(Request $request): ApiResult
    {
        $data = Validator::make($request->all(), $this->writeRules(true), $this->writeMessages())->validate();
        $actorId = $this->actorId($request);
        $providedFeatured = $this->resolveFeaturedFields($data, null);

        $baseFields = $this->baseFieldsFromInput($request, $data, null, $providedFeatured);

        $translationsInput = $data['translations'] ?? [];
        $this->validateTranslationsInput($translationsInput);

        $post = DB::transaction(function () use ($request, $data, $baseFields, $translationsInput, $actorId): Post {
            $status = $baseFields['status'];
            $baseFields['review_status'] = in_array($status, ['published', 'scheduled', 'private'], true) ? 'approved' : 'none';
            $baseFields['author_id'] = $data['author_id'] ?? $actorId;
            $baseFields['created_by'] = $actorId;
            $baseFields['updated_by'] = $actorId;
            $baseFields['slug'] = $this->uniquePostSlug($baseFields['slug'] ?: $baseFields['title'], null);

            $post = Post::query()->create($baseFields);
            $this->syncTags($post, $request->all()['tags'] ?? null);
            $this->syncCategories($post, $request, null);

            foreach ($translationsInput as $locale => $translation) {
                if (! is_array($translation)) {
                    continue;
                }
                $locale = strtolower(str_replace('_', '-', trim((string) $locale)));
                if ($locale === '' || $locale === $this->defaultLocale()) {
                    continue;
                }
                $title = ContentSanitizer::plain((string) ($translation['title'] ?? ''), 255);
                if ($title === null || $title === '') {
                    throw new ApiException('validation_failed', 'Each translation requires a title.', 422, [
                        'translations.'.$locale.'.title' => ['The title field is required.'],
                    ]);
                }
                $slug = $this->normalizeSlug((string) ($translation['slug'] ?? ''), $title, 'post');
                $this->saveTranslation($post, $locale, $translation, $slug, $actorId);
            }

            return $post;
        });

        event('seo.content.saved', [$request, 'blog_post', (int) $post->id, $this->defaultLocale()]);
        $post->refresh()->load(['category', 'categories', 'tags', 'featuredImage', 'translations']);

        return ApiResult::created($this->postPayload($post));
    }

    public function update(Request $request, string $id): ApiResult
    {
        $post = $this->findPost($id, false);
        if ($post->trashed()) {
            throw new ApiException('post_trashed', 'Restore the post before updating it.', 409);
        }

        $data = Validator::make($request->all(), $this->writeRules(false), $this->writeMessages())->validate();
        $actorId = $this->actorId($request);
        $locale = strtolower(str_replace('_', '-', trim((string) ($data['locale'] ?? $this->defaultLocale()))));

        $featured = $this->resolveFeaturedFields($data, $post);
        $translationsInput = $data['translations'] ?? [];
        $this->validateTranslationsInput($translationsInput);

        DB::transaction(function () use ($request, $data, $post, $actorId, $locale, $featured, $translationsInput): void {
            $baseFields = $this->baseFieldsFromInput($request, $data, $post, $featured);
            if ($locale !== $this->defaultLocale()) {
                foreach (['title', 'slug', 'excerpt', 'content', 'seo_title', 'meta_title', 'seo_description', 'meta_description', 'focus_keyword', 'seo_focus_keyword', 'canonical_url', 'seo_schema_type'] as $translationOnly) {
                    unset($baseFields[$translationOnly]);
                }
            }
            if ($baseFields !== []) {
                if (isset($baseFields['slug'])) {
                    $baseFields['slug'] = $this->uniquePostSlug($baseFields['slug'] ?: ($baseFields['title'] ?? $post->title), (int) $post->id);
                }
                $baseFields['updated_by'] = $actorId;
                $post->update($baseFields);
            }

            if ($request->has('tags') || array_key_exists('tags', $request->all())) {
                $this->syncTags($post, $request->all()['tags'] ?? null);
            }
            if (array_key_exists('category_id', $request->all()) || array_key_exists('category_ids', $request->all())) {
                $this->syncCategories($post, $request, $post);
            }

            if ($locale !== $this->defaultLocale()) {
                $translation = PostTranslation::query()->where('post_id', $post->id)->where('locale', $locale)->first();
                $fields = [];
                foreach (['title', 'slug', 'excerpt', 'content', 'featured_image', 'featured_image_alt', 'seo_title', 'seo_description', 'focus_keyword', 'canonical_url'] as $field) {
                    if (array_key_exists($field, $request->all())) {
                        $fields[$field] = $request->all()[$field];
                    }
                }
                if ($translation === null && empty($fields['title'])) {
                    throw new ApiException('validation_failed', 'A title is required to create a new translation.', 422, [
                        'title' => ['The title field is required.'],
                    ]);
                }
                if ($translation === null && empty($fields['slug'])) {
                    $fields['slug'] = $fields['title'] ?? $post->title;
                }
                if (! empty($fields)) {
                    $this->saveTranslation($post, $locale, $fields, null, $actorId);
                }
            }

            foreach ($translationsInput as $translationLocale => $translation) {
                if (! is_array($translation)) {
                    continue;
                }
                $translationLocale = strtolower(str_replace('_', '-', trim((string) $translationLocale)));
                if ($translationLocale === '' || $translationLocale === $this->defaultLocale()) {
                    continue;
                }
                $existing = PostTranslation::query()->where('post_id', $post->id)->where('locale', $translationLocale)->first();
                if ($existing === null && empty($translation['title'])) {
                    throw new ApiException('validation_failed', 'Each new translation requires a title.', 422, [
                        'translations.'.$translationLocale.'.title' => ['The title field is required.'],
                    ]);
                }
                $this->saveTranslation($post, $translationLocale, $translation, null, $actorId);
            }

            $post->updated_by = $actorId;
            $post->save();
        });

        event('seo.content.saved', [$request, 'blog_post', (int) $post->id, $locale]);
        $post->refresh()->load(['category', 'categories', 'tags', 'featuredImage', 'translations']);

        return ApiResult::ok($this->postPayload($post));
    }

    public function destroy(Request $request, string $id): ApiResult
    {
        $post = $this->findPost($id, true);
        $force = $request->boolean('force');
        $wasTrashed = $post->trashed();

        if ($force) {
            if (! $wasTrashed) {
                $post->delete();
            }
            $postId = (int) $post->id;
            $post->forceDelete();
            $this->deleteTrackingForPost($postId);

            return ApiResult::ok([
                'id' => $postId,
                'deleted' => true,
                'permanent' => true,
            ]);
        }

        if (! $wasTrashed) {
            $post->delete();
        }

        return ApiResult::ok([
            'id' => (int) $post->id,
            'deleted' => true,
            'permanent' => false,
            'deleted_at' => $post->deleted_at?->toIso8601String(),
        ]);
    }

    public function restore(Request $request, string $id): ApiResult
    {
        $post = $this->findPost($id, true);
        if ($post->trashed()) {
            $post->restore();
        }
        $post->refresh()->load(['category', 'categories', 'tags', 'featuredImage', 'translations']);

        return ApiResult::ok($this->postPayload($post));
    }

    public function export(Request $request): Response
    {
        $validated = Validator::make($request->query(), [
            'format' => ['nullable', 'in:json,csv'],
        ])->validate();
        $format = $validated['format'] ?? 'json';
        $filters = $this->validateListFilters($request);
        $query = $this->filteredQuery($filters);
        $filename = 'posts-export-'.now()->format('Ymd-His').'.'.$format;

        if ($format === 'csv') {
            return response()->streamDownload(function () use ($query): void {
                $out = fopen('php://output', 'wb');
                if ($out === false) {
                    return;
                }
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, [
                    'id', 'title', 'slug', 'status', 'visibility', 'category_id', 'tags',
                    'featured_image', 'excerpt', 'content', 'seo_title', 'seo_description',
                    'focus_keyword', 'canonical_url', 'robots_index', 'robots_follow',
                    'published_at', 'scheduled_at', 'created_at', 'updated_at', 'deleted_at',
                ]);
                foreach ($query->cursor() as $post) {
                    $payload = $this->postPayload($post);
                    fputcsv($out, [
                        $payload['id'],
                        $payload['title'],
                        $payload['slug'],
                        $payload['status'],
                        $payload['visibility'],
                        $payload['category']['id'] ?? null,
                        implode(', ', array_map(static fn (array $tag): string => (string) ($tag['name'] ?? ''), $payload['tags'])),
                        $payload['featured_image']['url'] ?? $payload['featured_image_url'],
                        $payload['excerpt'],
                        $payload['content'],
                        $payload['seo']['title'],
                        $payload['seo']['description'],
                        $payload['seo']['focus_keyword'],
                        $payload['seo']['canonical_url'],
                        $payload['seo']['robots_index'] ? '1' : '0',
                        $payload['seo']['robots_follow'] ? '1' : '0',
                        $payload['published_at'],
                        $payload['scheduled_at'],
                        $payload['created_at'],
                        $payload['updated_at'],
                        $payload['deleted_at'],
                    ]);
                }
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, '{"exported_at":'.json_encode(now()->toIso8601String()).',"resource":"posts","data":[');
            $first = true;
            foreach ($query->cursor() as $post) {
                $payload = $this->postPayload($post);
                if (! $first) {
                    fwrite($out, ',');
                }
                $first = false;
                fwrite($out, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            fwrite($out, ']}');
            fclose($out);
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function uploadMedia(Request $request, string $id): ApiResult
    {
        $post = $this->findPost($id, false);
        if ($post->trashed()) {
            throw new ApiException('post_trashed', 'Restore the post before uploading media.', 409);
        }

        $data = Validator::make($request->all(), [
            'file' => ['required', 'file'],
            'usage' => ['nullable', 'in:featured,library'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        $file = $request->file('file');
        if (! $file instanceof \Illuminate\Http\UploadedFile) {
            throw new ApiException('validation_failed', 'The file field is required.', 422, ['file' => ['The file is required.']]);
        }

        $meta = $this->uploads->validate($file, 'post_media');
        $usage = (string) ($data['usage'] ?? ($request->boolean('featured') ? 'featured' : 'library'));
        if ($usage === 'featured' && ! str_starts_with($meta['mime_type'], 'image/')) {
            throw new ApiException('unsupported_media_type', 'Only images can be used as a featured image.', 422);
        }

        $stored = $this->uploads->storePostFile($file, $meta);
        $token = $request->attributes->get('content_api_token');
        $actorId = $this->actorId($request);

        try {
            $media = DB::transaction(function () use ($stored, $meta, $data, $usage, $post, $actorId, $token): Media {
                $media = Media::query()->create([
                    'disk' => 'public',
                    'path' => $stored['path'],
                    'url' => $stored['url'],
                    'mime_type' => $meta['mime_type'],
                    'size' => $meta['size_bytes'],
                    'width' => $meta['width'],
                    'height' => $meta['height'],
                    'alt_text' => ContentSanitizer::plain((string) ($data['alt_text'] ?? ''), 255) ?? '',
                    'title' => ContentSanitizer::plain((string) ($data['title'] ?? pathinfo($meta['original_filename'], PATHINFO_FILENAME)), 255) ?? '',
                    'caption' => ContentSanitizer::plain((string) ($data['caption'] ?? ''), 2000) ?? '',
                    'uploaded_by' => $actorId,
                ]);

                if ($usage === 'featured') {
                    $post->update([
                        'featured_image_id' => $media->id,
                        'featured_image' => $media->url,
                        'featured_image_alt' => $post->featured_image_alt ?: ($media->alt_text ?: null),
                        'updated_by' => $actorId,
                    ]);
                }

                DB::table('content_api_media')->insert([
                    'public_id' => (string) Str::ulid(),
                    'resource_key' => 'posts',
                    'resource_id' => (string) $post->id,
                    'media_id' => (string) $media->id,
                    'path' => $media->path,
                    'disk' => 'public',
                    'mime_type' => $meta['mime_type'],
                    'original_filename' => $meta['original_filename'],
                    'size_bytes' => $meta['size_bytes'],
                    'created_by_token_id' => $token?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $media;
            });
        } catch (\Throwable $exception) {
            $this->uploads->deleteOwnedFile($stored['path']);
            throw $exception;
        }

        return ApiResult::created($this->mediaPayload($media, $usage));
    }

    public function deleteMedia(Request $request, string $id, string $mediaId): ApiResult
    {
        $post = $this->findPost($id, true);
        if (! ctype_digit($mediaId)) {
            throw new ApiException('not_found', 'Post media was not found.', 404);
        }

        $media = Media::query()->find((int) $mediaId);
        if ($media === null) {
            throw new ApiException('not_found', 'Post media was not found.', 404);
        }

        $owned = DB::table('content_api_media')
            ->where('resource_key', 'posts')
            ->where('resource_id', (string) $post->id)
            ->where('media_id', (string) $media->id)
            ->exists();

        $isFeatured = (int) $post->featured_image_id === (int) $media->id
            || ($post->featured_image !== null && $post->featured_image === $media->url);

        if (! $owned && ! $isFeatured) {
            throw new ApiException('not_found', 'Post media was not found for this post.', 404);
        }

        $usedElsewhere = Post::withTrashed()
            ->where('id', '!=', $post->id)
            ->where(function ($query) use ($media): void {
                $query->where('featured_image_id', $media->id)
                    ->orWhere('featured_image', $media->url);
            })
            ->exists();

        if ($usedElsewhere) {
            throw new ApiException('media_in_use', 'This media is still used by another post.', 409);
        }

        DB::transaction(function () use ($post, $media): void {
            if ((int) $post->featured_image_id === (int) $media->id || $post->featured_image === $media->url) {
                $post->forceFill([
                    'featured_image_id' => null,
                    'featured_image' => null,
                    'featured_image_alt' => null,
                ])->save();
            }

            $path = $media->path;
            $media->delete();

            DB::table('content_api_media')
                ->where('resource_key', 'posts')
                ->where('resource_id', (string) $post->id)
                ->where('media_id', (string) $media->id)
                ->delete();

            $stillReferenced = Media::withTrashed()->where('path', $path)->whereKeyNot($media->id)->exists();
            if (! $stillReferenced) {
                $this->uploads->deleteOwnedFile($path);
            }
        });

        return ApiResult::ok([
            'id' => (int) $media->id,
            'deleted' => true,
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function filteredQuery(array $filters): \Illuminate\Database\Eloquent\Builder
    {
        $query = Post::query()->with(['category', 'categories', 'tags', 'featuredImage', 'translations']);

        if (! empty($filters['trashed_only'])) {
            $query->onlyTrashed();
        } elseif (! empty($filters['include_trashed'])) {
            $query->withTrashed();
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['visibility'])) {
            $query->where('visibility', $filters['visibility']);
        }
        if (! empty($filters['category_id'])) {
            $categoryId = (int) $filters['category_id'];
            $query->where(function ($inner) use ($categoryId): void {
                $inner->where('category_id', $categoryId)
                    ->orWhereHas('categories', fn ($cats) => $cats->where('blog_categories.id', $categoryId));
            });
        }
        if (! empty($filters['tag'])) {
            $tag = trim((string) $filters['tag']);
            $query->whereHas('tags', function ($tags) use ($tag): void {
                $tags->where('name', 'like', '%'.$tag.'%')->orWhere('slug', 'like', '%'.$tag.'%');
            });
        }
        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($inner) use ($search): void {
                $inner->where('title', 'like', $search)
                    ->orWhere('slug', 'like', $search)
                    ->orWhere('excerpt', 'like', $search);
            });
        }

        $sort = (string) ($filters['sort'] ?? 'updated_at');
        $order = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['id', 'created_at', 'updated_at', 'published_at', 'title'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'updated_at';
        }
        $query->orderBy($sort, $order);
        if ($sort !== 'id') {
            $query->orderByDesc('id');
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function validateListFilters(Request $request): array
    {
        return Validator::make($request->query(), [
            'status' => ['nullable', 'in:draft,published,scheduled,private'],
            'visibility' => ['nullable', 'in:public,private,password'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'tag' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:255'],
            'include_trashed' => ['nullable', 'boolean'],
            'trashed_only' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:id,created_at,updated_at,published_at,title'],
            'order' => ['nullable', 'in:asc,desc'],
        ])->validate();
    }

    /** @return array<string, mixed> */
    private function writeRules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';
        $rules = [
            'title' => [$required, 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:5000'],
            'content' => ['nullable', 'string', 'max:500000'],
            'status' => ['nullable', 'in:draft,published,scheduled,private'],
            'visibility' => ['nullable', 'in:public,private,password'],
            'password' => ['nullable', 'string', 'max:255'],
            'published_at' => ['nullable', 'date'],
            'scheduled_at' => ['nullable', 'date'],
            'category_id' => ['nullable', 'integer', 'exists:blog_categories,id'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'exists:blog_categories,id'],
            'tags' => ['nullable'],
            'featured_image_id' => ['nullable', 'integer', 'exists:blog_media,id'],
            'featured_image' => ['nullable', 'string', 'max:255'],
            'featured_image_alt' => ['nullable', 'string', 'max:255'],
            'template' => ['nullable', 'string', 'max:80'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:2000'],
            'focus_keyword' => ['nullable', 'string', 'max:255'],
            'canonical_url' => ['nullable', 'url', 'max:255'],
            'robots_index' => ['nullable', 'boolean'],
            'robots_follow' => ['nullable', 'boolean'],
            'schema_type' => ['nullable', 'in:BlogPosting,Article,NewsArticle'],
            'author_id' => ['nullable', 'integer', 'exists:users,id'],
            'locale' => ['nullable', 'string', 'max:16'],
            'translations' => ['nullable', 'array', 'max:20'],
        ];

        foreach (self::TRANSLATION_FIELDS as $field) {
            $rule = match ($field) {
                'title', 'slug', 'featured_image', 'featured_image_alt', 'seo_title', 'focus_keyword' => ['nullable', 'string', 'max:255'],
                'excerpt' => ['nullable', 'string', 'max:5000'],
                'content' => ['nullable', 'string', 'max:500000'],
                'seo_description' => ['nullable', 'string', 'max:2000'],
                'canonical_url' => ['nullable', 'url', 'max:255'],
                default => ['nullable', 'string', 'max:255'],
            };
            $rules['translations.*.'.$field] = $rule;
        }

        return $rules;
    }

    /** @return array<string, string> */
    private function writeMessages(): array
    {
        return [
            'title.required' => 'The title field is required.',
            'title.max' => 'The title must not exceed 255 characters.',
        ];
    }

    /** @param array<string, mixed> $translations */
    private function validateTranslationsInput(array $translations): void
    {
        $locale = app(PlatformLocale::class);
        foreach (array_keys($translations) as $code) {
            $code = strtolower(str_replace('_', '-', trim((string) $code)));
            if ($code === '' || preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $code) !== 1) {
                throw new ApiException('validation_failed', 'Invalid translation locale key.', 422, [
                    'translations' => ['Invalid translation locale key: '.$code],
                ]);
            }
            if (! $locale->isAvailable($code)) {
                throw new ApiException('validation_failed', 'Unsupported translation locale: '.$code, 422, [
                    'translations' => ['Unsupported translation locale: '.$code],
                ]);
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     * @param array{featured_image:?string,featured_image_id:?int,featured_image_alt:?string,featured_changed:bool}|null $featured
     * @return array{featured_image:?string,featured_image_id:?int,featured_image_alt:?string,featured_changed:bool}
     */
    private function resolveFeaturedFields(array $data, ?Post $post): array
    {
        $hasId = array_key_exists('featured_image_id', $data);
        $hasUrl = array_key_exists('featured_image', $data);
        $hasAlt = array_key_exists('featured_image_alt', $data);
        $changed = $hasId || $hasUrl || $hasAlt;

        $mediaId = $hasId ? ($data['featured_image_id'] !== null ? (int) $data['featured_image_id'] : null) : $post?->featured_image_id;
        $url = $hasUrl ? ($data['featured_image'] !== null ? trim((string) $data['featured_image']) : null) : $post?->featured_image;
        $alt = $hasAlt ? ContentSanitizer::plain((string) ($data['featured_image_alt'] ?? ''), 255) : $post?->featured_image_alt;

        if ($mediaId !== null) {
            $media = Media::query()->find($mediaId);
            if ($media === null) {
                throw new ApiException('validation_failed', 'The selected featured media was not found.', 422, [
                    'featured_image_id' => ['The selected featured media was not found.'],
                ]);
            }
            $url = $media->url;
            if (! $hasAlt) {
                $alt = $media->alt_text ?: $alt;
            }
        }

        if ($hasUrl && $url !== null) {
            if ($url === '') {
                $url = null;
            } elseif (! $this->isSafeFeaturedUrl($url)) {
                throw new ApiException('validation_failed', 'The featured image must be a local /storage/ path or an http(s) URL.', 422, [
                    'featured_image' => ['Use a local /storage/ path or an http(s) URL.'],
                ]);
            }
        }

        if ($hasId && $mediaId === null && ! $hasUrl && $post !== null) {
            // Clearing featured_image_id also clears the paired URL.
            $url = null;
            if (! $hasAlt) {
                $alt = null;
            }
        }

        return [
            'featured_image' => $url,
            'featured_image_id' => $mediaId,
            'featured_image_alt' => $alt,
            'featured_changed' => $changed,
        ];
    }

    private function isSafeFeaturedUrl(string $url): bool
    {
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return str_starts_with($url, '/storage/') && ! str_contains($url, '..');
        }

        return preg_match('#^https?://#i', $url) === 1 && ! preg_match('/[\x00-\x20<>"\']/', $url);
    }

    /**
     * @param array<string, mixed> $data
     * @param array{featured_image:?string,featured_image_id:?int,featured_image_alt:?string,featured_changed:bool} $featured
     * @return array<string, mixed>
     */
    private function baseFieldsFromInput(Request $request, array $data, ?Post $post, array $featured): array
    {
        $all = $request->all();
        $fields = [];
        $isCreate = $post === null;

        if ($isCreate || array_key_exists('title', $all)) {
            $title = ContentSanitizer::plain((string) ($data['title'] ?? ''), 255);
            if ($title === null || $title === '') {
                throw new ApiException('validation_failed', 'The title field is required.', 422, ['title' => ['The title field is required.']]);
            }
            $fields['title'] = $title;
        }
        if ($isCreate || array_key_exists('slug', $all)) {
            $fields['slug'] = (string) ($data['slug'] ?? '');
        }
        if ($isCreate || array_key_exists('excerpt', $all)) {
            $fields['excerpt'] = ContentSanitizer::plain($data['excerpt'] ?? null, 5000);
        }
        if ($isCreate || array_key_exists('content', $all)) {
            $fields['content'] = ContentSanitizer::html($data['content'] ?? null, 500000) ?? '';
        }

        $currentStatus = $post?->status ?? 'draft';
        $status = (string) ($data['status'] ?? $currentStatus);
        $visibility = (string) ($data['visibility'] ?? ($post?->visibility ?? 'public'));
        if ($status === 'private') {
            $visibility = 'private';
        }

        $publishedAt = array_key_exists('published_at', $all)
            ? ($data['published_at'] ?? null)
            : $post?->published_at?->toDateTimeString();
        $scheduledAt = array_key_exists('scheduled_at', $all)
            ? ($data['scheduled_at'] ?? null)
            : $post?->scheduled_at?->toDateTimeString();

        $published = $publishedAt ? Carbon::parse($publishedAt) : null;
        $scheduled = $scheduledAt ? Carbon::parse($scheduledAt) : null;
        if ($status === 'published' && $published === null) {
            $published = $post?->published_at ?: now();
        }
        if ($status === 'scheduled') {
            $scheduled = $scheduled ?: ($published && $published->isFuture() ? $published : now()->addHour());
            $published = $scheduled;
        }

        if ($isCreate || array_key_exists('status', $all) || array_key_exists('visibility', $all)
            || array_key_exists('published_at', $all) || array_key_exists('scheduled_at', $all)
            || array_key_exists('password', $all)) {
            $fields['status'] = $status;
            $fields['visibility'] = $visibility;
            $fields['password'] = $visibility === 'password'
                ? ContentSanitizer::plain($data['password'] ?? $post?->password, 255)
                : null;
            $fields['published_at'] = $published;
            $fields['scheduled_at'] = $scheduled;
            if (in_array($status, ['published', 'scheduled', 'private'], true)) {
                $fields['review_status'] = 'approved';
            } elseif ($status === 'draft' && $post !== null && $post->status !== 'draft') {
                $fields['review_status'] = 'none';
            }
        }

        if ($isCreate || array_key_exists('category_id', $all)) {
            $fields['category_id'] = $data['category_id'] ?? null;
        }

        if ($featured['featured_changed']) {
            $fields['featured_image_id'] = $featured['featured_image_id'];
            $fields['featured_image'] = $featured['featured_image'];
            $fields['featured_image_alt'] = $featured['featured_image_alt'];
        } elseif ($isCreate) {
            $fields['featured_image_id'] = null;
            $fields['featured_image'] = null;
            $fields['featured_image_alt'] = null;
        }

        if ($isCreate || array_key_exists('template', $all)) {
            $template = trim((string) ($data['template'] ?? 'default')) ?: 'default';
            $fields['template'] = $template;
            $fields['layout'] = $template;
            $fields['layout_template'] = $template;
        }

        $seoChanged = $isCreate;
        foreach (['seo_title', 'seo_description', 'focus_keyword', 'canonical_url', 'schema_type'] as $seoField) {
            if (array_key_exists($seoField, $all)) {
                $seoChanged = true;
            }
        }

        if ($seoChanged) {
            $seoTitle = array_key_exists('seo_title', $all)
                ? ContentSanitizer::plain($data['seo_title'] ?? null, 255)
                : $post?->seo_title;
            $seoDescription = array_key_exists('seo_description', $all)
                ? ContentSanitizer::plain($data['seo_description'] ?? null, 2000)
                : $post?->seo_description;
            $focusKeyword = array_key_exists('focus_keyword', $all)
                ? ContentSanitizer::plain($data['focus_keyword'] ?? null, 255)
                : $post?->focus_keyword;
            $canonical = array_key_exists('canonical_url', $all)
                ? ($data['canonical_url'] ?? null)
                : $post?->canonical_url;
            $schemaType = array_key_exists('schema_type', $all)
                ? (string) ($data['schema_type'] ?? 'Article')
                : ($post?->schema_type ?: 'Article');

            $fields['seo_title'] = $seoTitle;
            $fields['meta_title'] = $seoTitle;
            $fields['seo_description'] = $seoDescription;
            $fields['meta_description'] = $seoDescription;
            $fields['focus_keyword'] = $focusKeyword;
            $fields['seo_focus_keyword'] = $focusKeyword;
            $fields['canonical_url'] = $canonical;
            $fields['schema_type'] = $schemaType;
            $fields['seo_schema_type'] = $schemaType;
        }

        if ($isCreate || array_key_exists('robots_index', $all)) {
            $fields['robots_index'] = array_key_exists('robots_index', $all) ? (bool) $data['robots_index'] : true;
        }
        if ($isCreate || array_key_exists('robots_follow', $all)) {
            $fields['robots_follow'] = array_key_exists('robots_follow', $all) ? (bool) $data['robots_follow'] : true;
        }

        return $fields;
    }

    /** @param array<string, mixed> $translation */
    private function saveTranslation(Post $post, string $locale, array $translation, ?string $slugOverride, ?int $actorId): void
    {
        $locale = strtolower(str_replace('_', '-', trim($locale)));
        $existing = PostTranslation::query()->where('post_id', $post->id)->where('locale', $locale)->first();

        $title = array_key_exists('title', $translation)
            ? ContentSanitizer::plain((string) ($translation['title'] ?? ''), 255)
            : $existing?->title;
        if ($title === null || $title === '') {
            $title = $post->title;
        }

        $slugSource = $slugOverride ?? ($translation['slug'] ?? null);
        if ($slugSource === null || trim((string) $slugSource) === '') {
            $slugSource = $existing?->slug ?: $title;
        }
        $slug = $this->uniqueTranslationSlug($this->normalizeSlug((string) $slugSource, $title, 'post'), $locale, $existing?->id);

        $values = [
            'title' => $title,
            'slug' => $slug,
            'excerpt' => array_key_exists('excerpt', $translation)
                ? ContentSanitizer::plain($translation['excerpt'] ?? null, 5000)
                : $existing?->excerpt,
            'content' => array_key_exists('content', $translation)
                ? (ContentSanitizer::html($translation['content'] ?? null, 500000) ?? '')
                : ($existing?->content ?? ''),
            'featured_image' => array_key_exists('featured_image', $translation)
                ? $this->safeTranslationImage($translation['featured_image'] ?? null)
                : $existing?->featured_image,
            'featured_image_alt' => array_key_exists('featured_image_alt', $translation)
                ? ContentSanitizer::plain($translation['featured_image_alt'] ?? null, 255)
                : $existing?->featured_image_alt,
            'seo_title' => array_key_exists('seo_title', $translation)
                ? ContentSanitizer::plain($translation['seo_title'] ?? null, 255)
                : $existing?->seo_title,
            'seo_description' => array_key_exists('seo_description', $translation)
                ? ContentSanitizer::plain($translation['seo_description'] ?? null, 2000)
                : $existing?->seo_description,
            'focus_keyword' => array_key_exists('focus_keyword', $translation)
                ? ContentSanitizer::plain($translation['focus_keyword'] ?? null, 255)
                : $existing?->focus_keyword,
            'canonical_url' => array_key_exists('canonical_url', $translation)
                ? ($translation['canonical_url'] ?? null)
                : $existing?->canonical_url,
            'updated_by' => $actorId,
        ];

        if ($existing !== null) {
            $existing->update($values);
        } else {
            PostTranslation::query()->create(array_merge($values, [
                'post_id' => $post->id,
                'locale' => $locale,
                'created_by' => $actorId,
            ]));
        }
    }

    /** @param array<string, mixed> $data @param array{featured_image:?string,featured_image_id:?int,featured_image_alt:?string,featured_changed:bool} $featured */
    private function postPayload(Post $post): array
    {
        $post->loadMissing(['category', 'categories', 'tags', 'featuredImage', 'translations']);
        $defaultLocale = $this->defaultLocale();

        $translations = [];
        foreach ($post->translations as $translation) {
            $translations[$translation->locale] = [
                'title' => $translation->title,
                'slug' => $translation->slug,
                'excerpt' => $translation->excerpt,
                'content' => $translation->content,
                'featured_image' => $translation->featured_image,
                'featured_image_alt' => $translation->featured_image_alt,
                'seo_title' => $translation->seo_title,
                'seo_description' => $translation->seo_description,
                'focus_keyword' => $translation->focus_keyword,
                'canonical_url' => $translation->canonical_url,
            ];
        }

        return [
            'id' => (int) $post->id,
            'type' => 'post',
            'locale' => $defaultLocale,
            'title' => $post->title,
            'slug' => $post->slug,
            'excerpt' => $post->excerpt,
            'content' => $post->content,
            'status' => $post->status,
            'review_status' => $post->review_status,
            'visibility' => $post->visibility,
            'featured_image' => $post->featuredImage ? $this->mediaPayload($post->featuredImage) : null,
            'featured_image_url' => $post->featuredImageUrl(),
            'featured_image_alt' => $post->featured_image_alt,
            'category' => $post->category ? [
                'id' => (int) $post->category->id,
                'name' => $post->category->name,
                'slug' => $post->category->slug,
            ] : null,
            'categories' => $post->categories->map(fn (Category $category): array => [
                'id' => (int) $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
            ])->values()->all(),
            'tags' => $post->tags->map(fn (Tag $tag): array => [
                'id' => (int) $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
            ])->values()->all(),
            'seo' => [
                'title' => $post->seo_title,
                'description' => $post->seo_description,
                'focus_keyword' => $post->focus_keyword,
                'canonical_url' => $post->canonical_url,
                'robots_index' => $post->robots_index !== null ? (bool) $post->robots_index : true,
                'robots_follow' => $post->robots_follow !== null ? (bool) $post->robots_follow : true,
                'schema_type' => $post->schema_type ?: 'Article',
                'score' => $post->seo_score !== null ? (int) $post->seo_score : null,
            ],
            'template' => $post->template ?: ($post->layout_template ?: 'default'),
            'author_id' => $post->author_id !== null ? (int) $post->author_id : null,
            'published_at' => $post->published_at?->toIso8601String(),
            'scheduled_at' => $post->scheduled_at?->toIso8601String(),
            'created_at' => $post->created_at?->toIso8601String(),
            'updated_at' => $post->updated_at?->toIso8601String(),
            'deleted_at' => $post->deleted_at?->toIso8601String(),
            'trashed' => $post->trashed(),
            'translations' => (object) $translations,
        ];
    }

    /** @return array<string, mixed> */
    private function mediaPayload(Media $media, string $usage = 'library'): array
    {
        return [
            'id' => (int) $media->id,
            'url' => $media->url,
            'mime_type' => $media->mime_type,
            'size_bytes' => $media->size !== null ? (int) $media->size : null,
            'width' => $media->width !== null ? (int) $media->width : null,
            'height' => $media->height !== null ? (int) $media->height : null,
            'alt_text' => $media->alt_text,
            'title' => $media->title,
            'caption' => $media->caption,
            'usage' => $usage,
        ];
    }

    private function safeTranslationImage(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));
        if ($value === '') {
            return null;
        }
        if (! $this->isSafeFeaturedUrl($value)) {
            throw new ApiException('validation_failed', 'Translation featured_image must be a local /storage/ path or an http(s) URL.', 422, [
                'featured_image' => ['Use a local /storage/ path or an http(s) URL.'],
            ]);
        }

        return $value;
    }

    private function findPost(string $id, bool $withTrashed): Post
    {
        $query = Post::query();
        if ($withTrashed) {
            $query->withTrashed();
        }
        $post = ctype_digit($id)
            ? $query->whereKey((int) $id)->first()
            : $query->where('slug', $id)->first();

        if ($post === null) {
            throw new ApiException('not_found', 'Post was not found.', 404);
        }

        return $post;
    }

    private function syncTags(Post $post, mixed $tags): void
    {
        $names = [];
        if (is_string($tags)) {
            $names = preg_split('/[,;\r\n]+/u', $tags, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } elseif (is_array($tags)) {
            $names = $tags;
        }

        $ids = [];
        foreach ($names as $rawName) {
            if (! is_scalar($rawName)) {
                continue;
            }
            $name = ContentSanitizer::plain((string) $rawName, 80);
            if ($name === null || $name === '') {
                continue;
            }
            $existing = Tag::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            if ($existing === null) {
                $existing = Tag::query()->create([
                    'name' => $name,
                    'slug' => $this->uniqueTagSlug($name),
                ]);
            }
            $ids[] = (int) $existing->id;
            if (count($ids) >= 30) {
                break;
            }
        }

        $post->tags()->sync(array_values(array_unique($ids)));
    }

    private function syncCategories(Post $post, Request $request, ?Post $existing): void
    {
        $all = $request->all();
        $ids = [];
        if (array_key_exists('category_id', $all)) {
            if ($all['category_id'] !== null) {
                $ids[] = (int) $all['category_id'];
            }
        } elseif ($existing?->category_id) {
            $ids[] = (int) $existing->category_id;
        }
        if (array_key_exists('category_ids', $all) && is_array($all['category_ids'])) {
            foreach ($all['category_ids'] as $categoryId) {
                if ($categoryId !== null && $categoryId !== '') {
                    $ids[] = (int) $categoryId;
                }
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids !== []) {
            $validCount = Category::query()->whereIn('id', $ids)->count();
            if ($validCount !== count($ids)) {
                throw new ApiException('validation_failed', 'One or more blog categories were not found.', 422, [
                    'category_id' => ['One or more blog categories were not found.'],
                ]);
            }
        }
        $post->categories()->sync($ids);
        if (array_key_exists('category_id', $all) || $existing === null) {
            $post->category_id = $ids[0] ?? null;
            $post->save();
        }
    }

    private function deleteTrackingForPost(int $postId): void
    {
        $rows = DB::table('content_api_media')
            ->where('resource_key', 'posts')
            ->where('resource_id', (string) $postId)
            ->get(['media_id', 'path']);
        foreach ($rows as $row) {
            if ($row->media_id !== null && ctype_digit((string) $row->media_id)) {
                $media = Media::withTrashed()->find((int) $row->media_id);
                if ($media !== null) {
                    $path = $media->path;
                    $media->forceDelete();
                    $stillReferenced = Media::withTrashed()->where('path', $path)->exists();
                    if (! $stillReferenced) {
                        $this->uploads->deleteOwnedFile($path);
                    }
                    continue;
                }
            }
            $this->uploads->deleteOwnedFile($row->path ?? null);
        }
        DB::table('content_api_media')
            ->where('resource_key', 'posts')
            ->where('resource_id', (string) $postId)
            ->delete();
    }

    private function uniquePostSlug(string $source, ?int $ignoreId): string
    {
        $base = $this->normalizeSlug($source, 'post', 'post');
        $slug = $base;
        $i = 2;
        while (Post::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private function uniqueTranslationSlug(string $base, string $locale, ?int $ignoreId): string
    {
        $slug = $base;
        $i = 2;
        while (PostTranslation::query()->where('locale', $locale)->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private function uniqueTagSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'tag';
        $slug = $base;
        $i = 2;
        while (Tag::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private function normalizeSlug(string $value, string $fallback, string $default): string
    {
        $value = trim($value);
        if ($value === '') {
            $value = trim($fallback);
        }
        if ($value === '') {
            return $default.'-'.Str::lower(Str::random(8));
        }

        $slug = mb_strtolower($value, 'UTF-8');
        $slug = preg_replace('/[\s_]+/u', '-', $slug) ?? $slug;
        $slug = preg_replace('/[^\p{L}\p{N}-]+/u', '', $slug) ?? $slug;
        $slug = preg_replace('/-+/u', '-', $slug) ?? $slug;
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = Str::slug($value) ?: $default.'-'.Str::lower(Str::random(8));
        }

        return mb_substr($slug, 0, 200, 'UTF-8');
    }

    private function defaultLocale(): string
    {
        try {
            return app(PlatformLocale::class)->defaultCode();
        } catch (\Throwable) {
            return 'en';
        }
    }

    private function actorId(Request $request): ?int
    {
        $token = $request->attributes->get('content_api_token');
        $id = $token?->created_by;

        return $id !== null ? (int) $id : null;
    }
}
