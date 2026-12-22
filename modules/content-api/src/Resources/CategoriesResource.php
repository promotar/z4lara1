<?php

namespace Modules\ContentApi\Resources;

use App\Platform\Core\Localization\PlatformLocale;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\ContentApi\Support\ApiException;
use Modules\ContentApi\Support\ApiResult;
use Modules\ContentApi\Support\ContentSanitizer;
use Modules\ContentApi\Support\Settings;
use Modules\ContentApi\Support\UploadGuard;
use Modules\Store\Application\Catalog\Categories\CategoryDisplayOrderService;
use Modules\Store\Application\Catalog\Categories\CreateCategoryCommand;
use Modules\Store\Application\Catalog\Categories\CreateCategoryHandler;
use Modules\Store\Application\Catalog\Categories\UpdateCategoryCommand;
use Modules\Store\Application\Catalog\Categories\UpdateCategoryHandler;
use Modules\Store\Application\Catalog\CategoryImageService;
use Modules\Store\Application\Media\StoreMediaUrl;
use Modules\Store\Domain\Shared\ActorContext;

final class CategoriesResource extends AbstractContentApiResource
{
    public function __construct(
        Settings $settings,
        private readonly UploadGuard $uploads,
        private readonly StoreMediaUrl $mediaUrls,
        private readonly CreateCategoryHandler $creator,
        private readonly UpdateCategoryHandler $updater,
        private readonly CategoryDisplayOrderService $displayOrder,
        private readonly CategoryImageService $images,
    ) {
        parent::__construct($settings);
    }

    public function key(): string
    {
        return 'categories';
    }

    public function label(): string
    {
        return 'Store categories';
    }

    public function description(): string
    {
        return 'Create, edit, reorder and archive Store product categories, including translations, images, parent categories and SEO metadata.';
    }

    public function actions(): array
    {
        return ['read', 'write'];
    }

    public function index(Request $request): ApiResult
    {
        $filters = Validator::make($request->query(), [
            'status' => ['nullable', 'in:active,inactive,archived'],
            'include_archived' => ['nullable', 'boolean'],
            'root' => ['nullable', 'boolean'],
            'parent' => ['nullable', 'string', 'max:64'],
            'catalog_section' => ['nullable', 'in:standard,clothing'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:id,created_at,updated_at,depth,position'],
            'order' => ['nullable', 'in:asc,desc'],
        ])->validate();

        $query = DB::table('store_categories as c');
        if (! empty($filters['status'])) {
            $query->where('c.status', $filters['status']);
        } elseif (empty($filters['include_archived'])) {
            $query->where('c.status', '!=', 'archived');
        }
        if (! empty($filters['root'])) {
            $query->whereNull('c.parent_id');
        }
        if (! empty($filters['parent'])) {
            $parentId = DB::table('store_categories')->where('public_id', trim((string) $filters['parent']))->value('id');
            if ($parentId === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('c.parent_id', $parentId);
            }
        }
        if (! empty($filters['catalog_section'])) {
            $query->where('c.catalog_section', $filters['catalog_section']);
        }
        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($inner) use ($search): void {
                $inner->where('c.public_id', 'like', $search)
                    ->orWhere('c.code', 'like', $search)
                    ->orWhereExists(function ($translations) use ($search): void {
                        $translations->selectRaw('1')
                            ->from('store_category_translations as translation')
                            ->whereColumn('translation.category_id', 'c.id')
                            ->where(function ($t) use ($search): void {
                                $t->where('translation.name', 'like', $search)
                                    ->orWhere('translation.slug', 'like', $search);
                            });
                    });
            });
        }

        $sortMap = [
            'id' => 'c.id',
            'created_at' => 'c.created_at',
            'updated_at' => 'c.updated_at',
            'depth' => 'c.depth',
            'position' => 'c.position',
        ];
        $sort = $sortMap[(string) ($filters['sort'] ?? 'position')] ?? 'c.position';
        $order = strtolower((string) ($filters['order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sort, $order)->orderBy('c.id');

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20), ['c.*'], 'page', (int) ($filters['page'] ?? 1));
        $items = $this->payloadsFor($paginator->items());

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
        $category = $this->findCategory($id);

        return ApiResult::ok($this->payloadsFor([$category])[0]);
    }

    public function store(Request $request): ApiResult
    {
        $locale = $this->resolveLocale((string) $request->input('locale', ''), $this->defaultLocale());
        $data = Validator::make($request->all(), $this->rules(true, $locale))->validate();
        $actor = $this->actor($request);

        $name = $this->requiredPlain($data['name'] ?? null, 'name', 255);
        $slug = $this->resolveSlug((string) ($data['slug'] ?? ''), $name, $locale, null, array_key_exists('slug', $data) && trim((string) $data['slug']) !== '');
        $description = ContentSanitizer::plain($data['description'] ?? null, 5000);
        $translations = $this->normalizeTranslations($data['translations'] ?? [], $locale);
        $image = $this->prepareImage($request);
        $displayPosition = isset($data['display_position']) ? (int) $data['display_position'] : null;

        $publicId = DB::transaction(function () use (
            $locale, $name, $slug, $description, $data, $actor, $translations, $image, $displayPosition,
        ): string {
            $publicId = $this->creator->handle(new CreateCategoryCommand(
                $locale,
                $name,
                $slug,
                $actor,
                $this->nullableString($data['parent'] ?? null),
                $this->nullableString($data['code'] ?? null),
                max(0, (int) ($data['position'] ?? 0)),
                $description,
                $this->nullableString($data['catalog_section'] ?? null),
            ));

            $categoryId = (int) DB::table('store_categories')->where('public_id', $publicId)->value('id');
            $this->updateTranslationMeta($categoryId, $locale, $data);

            if ($displayPosition !== null) {
                $this->displayOrder->move($publicId, $displayPosition);
            }

            if ($image instanceof UploadedFile) {
                $this->images->update($publicId, $image, false);
            }

            foreach ($translations as $translationLocale => $translation) {
                $this->applyAdditionalTranslation($publicId, $translationLocale, $translation, $actor);
            }

            return $publicId;
        });

        $category = $this->findCategory($publicId);
        event('seo.content.saved', [$request, 'store_category', (int) $category->id, $locale]);

        return ApiResult::created($this->payloadsFor([$category])[0]);
    }

    public function update(Request $request, string $id): ApiResult
    {
        $category = $this->findCategory($id);
        if ($request->filled('version') && (int) $request->input('version') !== (int) $category->version) {
            throw new ApiException('version_conflict', 'Category version is stale.', 409, [
                'expected_version' => (int) $request->input('version'),
                'current_version' => (int) $category->version,
            ]);
        }

        $locale = $this->resolveLocale((string) $request->input('locale', ''), $this->defaultLocale());
        $data = Validator::make($request->all(), $this->rules(false, $locale, (int) $category->id))->validate();
        $all = $request->all();
        $actor = $this->actor($request);

        $localeTranslation = DB::table('store_category_translations')
            ->where('category_id', $category->id)
            ->where('locale', $locale)
            ->first();
        $fallback = DB::table('store_category_translations')
            ->where('category_id', $category->id)
            ->where('locale', $this->defaultLocale())
            ->first()
            ?? DB::table('store_category_translations')->where('category_id', $category->id)->first();
        $currentTranslation = $localeTranslation ?? $fallback;

        $localeContentKeys = ['name', 'slug', 'description', 'meta_title', 'meta_description'];
        $hasLocaleContent = false;
        foreach ($localeContentKeys as $key) {
            if (array_key_exists($key, $all)) {
                $hasLocaleContent = true;
                break;
            }
        }
        if ($locale !== $this->defaultLocale() && $localeTranslation === null && ! $hasLocaleContent) {
            $locale = $this->defaultLocale();
            $localeTranslation = $fallback;
            $currentTranslation = $fallback;
        }

        $name = array_key_exists('name', $all)
            ? $this->requiredPlain($data['name'] ?? null, 'name', 255)
            : (string) ($currentTranslation?->name ?? '');
        if ($name === '') {
            throw new ApiException('validation_failed', 'The name field is required.', 422, ['name' => ['The name field is required.']]);
        }
        $slug = $this->resolveSlug(
            (string) ($data['slug'] ?? ''),
            $name,
            $locale,
            (int) $category->id,
            array_key_exists('slug', $all) && trim((string) $all['slug']) !== '',
            $localeTranslation?->slug,
        );
        $description = array_key_exists('description', $all)
            ? ContentSanitizer::plain($data['description'] ?? null, 5000)
            : $currentTranslation?->description;

        $status = array_key_exists('status', $all) ? (string) $data['status'] : (string) $category->status;
        $position = array_key_exists('position', $all) ? max(0, (int) $data['position']) : (int) $category->position;
        $featured = array_key_exists('featured', $all) ? (bool) $data['featured'] : (bool) $category->is_featured;
        $catalogSection = array_key_exists('catalog_section', $all)
            ? $this->nullableString($data['catalog_section'] ?? null)
            : $this->nullableString($category->catalog_section);

        $currentParentPublicId = $category->parent_id
            ? DB::table('store_categories')->where('id', $category->parent_id)->value('public_id')
            : null;
        $parentPublicId = array_key_exists('parent', $all)
            ? $this->nullableString($data['parent'] ?? null)
            : $currentParentPublicId;

        $translations = $this->normalizeTranslations($data['translations'] ?? [], $locale);
        $image = $this->prepareImage($request);
        $removeImage = ! ($image instanceof UploadedFile) && $request->boolean('remove_image');

        DB::transaction(function () use (
            $category, $locale, $name, $slug, $description, $status, $position, $featured, $catalogSection,
            $parentPublicId, $actor, $data, $all, $translations, $image, $removeImage,
        ): void {
            $this->updater->handle(new UpdateCategoryCommand(
                (string) $category->public_id,
                (int) $category->version,
                $locale,
                $name,
                $slug,
                $status,
                $position,
                $featured,
                $actor,
                $description,
                $parentPublicId,
                $catalogSection,
            ));

            if (isset($data['display_position']) && $data['display_position'] !== null) {
                $this->displayOrder->move((string) $category->public_id, (int) $data['display_position']);
            }

            $categoryId = (int) $category->id;
            if (array_key_exists('meta_title', $all) || array_key_exists('meta_description', $all)) {
                $this->updateTranslationMeta($categoryId, $locale, $data);
            }

            if ($image instanceof UploadedFile) {
                $this->images->update((string) $category->public_id, $image, false);
            } elseif ($removeImage) {
                $this->images->update((string) $category->public_id, null, true);
            }

            foreach ($translations as $translationLocale => $translation) {
                $this->applyAdditionalTranslation((string) $category->public_id, $translationLocale, $translation, $actor);
            }
        });

        $fresh = $this->findCategory((string) $category->public_id);
        event('seo.content.saved', [$request, 'store_category', (int) $fresh->id, $locale]);

        return ApiResult::ok($this->payloadsFor([$fresh])[0]);
    }

    public function destroy(Request $request, string $id): ApiResult
    {
        $category = $this->findCategory($id);
        if ($category->status !== 'archived') {
            $this->setStatus($category, 'archived');
        }
        $fresh = $this->findCategory((string) $category->public_id);

        return ApiResult::ok([
            'id' => (int) $fresh->id,
            'public_id' => (string) $fresh->public_id,
            'deleted' => true,
            'mode' => 'archived',
            'restorable' => true,
            'archived_at' => $fresh->archived_at ? \Carbon\Carbon::parse((string) $fresh->archived_at)->toIso8601String() : null,
        ]);
    }

    public function restore(Request $request, string $id): ApiResult
    {
        $category = $this->findCategory($id);
        if ($category->status !== 'archived') {
            throw new ApiException('category_not_archived', 'Only an archived category can be restored.', 409);
        }
        $this->setStatus($category, 'active');
        $fresh = $this->findCategory((string) $category->public_id);

        return ApiResult::ok($this->payloadsFor([$fresh])[0]);
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating, string $locale, ?int $categoryId = null): array
    {
        $rules = [
            'locale' => ['nullable', 'string', 'max:16'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'parent' => ['nullable', 'string', 'max:64'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'display_position' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'featured' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive,archived'],
            'catalog_section' => ['nullable', 'in:standard,clothing'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:2000'],
            'image' => ['nullable', 'file'],
            'remove_image' => ['nullable', 'boolean'],
            'version' => ['nullable', 'integer', 'min:1'],
            'translations' => ['nullable', 'array', 'max:20'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.slug' => ['nullable', 'string', 'max:255'],
            'translations.*.description' => ['nullable', 'string', 'max:5000'],
            'translations.*.meta_title' => ['nullable', 'string', 'max:255'],
            'translations.*.meta_description' => ['nullable', 'string', 'max:2000'],
        ];
        if ($creating) {
            $rules['code'] = ['nullable', 'string', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:store_categories,code'];
        }

        return $rules;
    }

    /** @return array<string, array<string, mixed>> */
    private function normalizeTranslations(mixed $translations, string $defaultLocale): array
    {
        if (! is_array($translations)) {
            return [];
        }
        $result = [];
        $platformLocale = app(PlatformLocale::class);
        foreach ($translations as $locale => $fields) {
            if (! is_array($fields)) {
                continue;
            }
            $locale = strtolower(str_replace('_', '-', trim((string) $locale)));
            if ($locale === '' || $locale === $defaultLocale) {
                continue;
            }
            if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $locale) !== 1 || ! $platformLocale->isAvailable($locale)) {
                throw new ApiException('validation_failed', 'Unsupported translation locale: '.$locale, 422, [
                    'translations' => ['Unsupported translation locale: '.$locale],
                ]);
            }
            $result[$locale] = $fields;
        }

        return $result;
    }

    /** @param array<string, mixed> $translation */
    private function applyAdditionalTranslation(string $publicId, string $locale, array $translation, ActorContext $actor): void
    {
        $category = $this->findCategory($publicId);
        $categoryId = (int) $category->id;
        $existing = DB::table('store_category_translations')->where('category_id', $categoryId)->where('locale', $locale)->first();
        $fallback = DB::table('store_category_translations')->where('category_id', $categoryId)->where('locale', $this->defaultLocale())->first()
            ?? DB::table('store_category_translations')->where('category_id', $categoryId)->first();

        if (! array_key_exists('name', $translation) && $existing === null && empty($translation['name']) && empty($fallback?->name)) {
            throw new ApiException('validation_failed', 'A name is required for each category translation.', 422, [
                'translations.'.$locale.'.name' => ['A name is required for the translation.'],
            ]);
        }
        $name = array_key_exists('name', $translation)
            ? $this->requiredPlain($translation['name'] ?? null, 'translations.'.$locale.'.name', 255)
            : (string) ($existing?->name ?? $fallback?->name ?? '');
        if ($name === '') {
            throw new ApiException('validation_failed', 'A name is required for each category translation.', 422, [
                'translations.'.$locale.'.name' => ['A name is required for the translation.'],
            ]);
        }
        $slug = $this->resolveSlug(
            (string) ($translation['slug'] ?? ''),
            $name,
            $locale,
            $categoryId,
            array_key_exists('slug', $translation) && trim((string) $translation['slug']) !== '',
            $existing?->slug,
        );
        $description = array_key_exists('description', $translation)
            ? ContentSanitizer::plain($translation['description'] ?? null, 5000)
            : $existing?->description;

        $parentPublicId = $category->parent_id
            ? DB::table('store_categories')->where('id', $category->parent_id)->value('public_id')
            : null;

        $this->updater->handle(new UpdateCategoryCommand(
            $publicId,
            (int) $category->version,
            $locale,
            $name,
            $slug,
            (string) $category->status,
            (int) $category->position,
            (bool) $category->is_featured,
            $actor,
            $description,
            $parentPublicId,
            $this->nullableString($category->catalog_section),
        ));

        $meta = [];
        if (array_key_exists('meta_title', $translation)) {
            $meta['meta_title'] = ContentSanitizer::plain($translation['meta_title'] ?? null, 255);
        }
        if (array_key_exists('meta_description', $translation)) {
            $meta['meta_description'] = ContentSanitizer::plain($translation['meta_description'] ?? null, 2000);
        }
        if ($meta !== []) {
            $meta['updated_at'] = now();
            DB::table('store_category_translations')
                ->where('category_id', $categoryId)
                ->where('locale', $locale)
                ->update($meta);
        }
    }

    /** @param array<string, mixed> $data */
    private function updateTranslationMeta(int $categoryId, string $locale, array $data): void
    {
        $updates = [];
        if (array_key_exists('meta_title', $data)) {
            $updates['meta_title'] = ContentSanitizer::plain($data['meta_title'] ?? null, 255);
        }
        if (array_key_exists('meta_description', $data)) {
            $updates['meta_description'] = ContentSanitizer::plain($data['meta_description'] ?? null, 2000);
        }
        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table('store_category_translations')
                ->where('category_id', $categoryId)
                ->where('locale', $locale)
                ->update($updates);
        }
    }

    private function setStatus(object $category, string $status): void
    {
        $actor = ActorContext::system('content-api');
        $translation = DB::table('store_category_translations')
            ->where('category_id', $category->id)
            ->where('locale', $this->defaultLocale())
            ->first()
            ?? DB::table('store_category_translations')->where('category_id', $category->id)->first();
        if ($translation === null) {
            throw new ApiException('validation_failed', 'Category is missing a translation.', 422);
        }
        $parentPublicId = $category->parent_id
            ? DB::table('store_categories')->where('id', $category->parent_id)->value('public_id')
            : null;
        $this->updater->handle(new UpdateCategoryCommand(
            (string) $category->public_id,
            (int) $category->version,
            (string) $translation->locale,
            (string) $translation->name,
            (string) $translation->slug,
            $status,
            (int) $category->position,
            (bool) $category->is_featured,
            $actor,
            $translation->description,
            $parentPublicId,
            $this->nullableString($category->catalog_section),
        ));
    }

    private function prepareImage(Request $request): ?UploadedFile
    {
        $file = $request->file('image');
        if ($file === null) {
            return null;
        }
        if (! $file instanceof UploadedFile) {
            throw new ApiException('validation_failed', 'The image field must be a single image file.', 422);
        }
        $meta = $this->uploads->validate($file, 'product_image');
        if ($meta['size_bytes'] > 5120 * 1024) {
            throw new ApiException('payload_too_large', 'Category images must not exceed 5120 KB.', 413);
        }

        return $file;
    }

    private function resolveSlug(
        string $input,
        string $name,
        string $locale,
        ?int $ignoreCategoryId,
        bool $provided,
        ?string $existingSlug = null,
    ): string {
        if ($provided) {
            $slug = $this->normalizeSlug($input, $name, false);
            if ($this->slugExists($slug, $locale, $ignoreCategoryId)) {
                throw new ApiException('validation_failed', 'This category slug is already used for this locale.', 422, [
                    'slug' => ['This category slug is already used for this locale.'],
                ]);
            }

            return $slug;
        }

        $base = $this->normalizeSlug((string) ($existingSlug ?: $name), $name, false);
        $slug = $base;
        $i = 2;
        while ($this->slugExists($slug, $locale, $ignoreCategoryId)) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private function slugExists(string $slug, string $locale, ?int $ignoreCategoryId): bool
    {
        return DB::table('store_category_translations')
            ->where('locale', $locale)
            ->where('slug', $slug)
            ->when($ignoreCategoryId !== null, fn ($q) => $q->where('category_id', '!=', $ignoreCategoryId))
            ->exists();
    }

    private function normalizeSlug(string $value, string $fallback, bool $strict): string
    {
        $slug = mb_strtolower(trim($value), 'UTF-8');
        $slug = preg_replace('/[\s_]+/u', '-', $slug) ?? $slug;
        $slug = preg_replace('/[^\p{L}\p{N}-]+/u', '', $slug) ?? $slug;
        $slug = preg_replace('/-+/u', '-', $slug) ?? $slug;
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = Str::slug($fallback) ?: 'category-'.Str::lower(Str::random(8));
        }

        return mb_substr($slug, 0, 200, 'UTF-8');
    }

    /** @return list<array<string, mixed>> */
    private function payloadsFor(array $categories): array
    {
        if ($categories === []) {
            return [];
        }

        $ids = array_map(static fn ($row): int => (int) $row->id, $categories);
        $translations = DB::table('store_category_translations')->whereIn('category_id', $ids)->orderBy('locale')->get()->groupBy('category_id');
        $parentIds = array_values(array_unique(array_filter(array_map(static fn ($row): int => (int) $row->parent_id, $categories))));
        $parents = $parentIds === [] ? collect() : DB::table('store_categories')->whereIn('id', $parentIds)->get(['id', 'public_id'])->keyBy('id');
        $productCounts = DB::table('store_product_categories')->whereIn('category_id', $ids)->groupBy('category_id')->selectRaw('category_id, COUNT(*) as total')->pluck('total', 'category_id');
        $defaultLocale = $this->defaultLocale();

        $payloads = [];
        foreach ($categories as $row) {
            $rows = $translations->get($row->id, collect());
            $default = $rows->firstWhere('locale', $defaultLocale) ?? $rows->first();
            $map = [];
            foreach ($rows as $translation) {
                $map[$translation->locale] = [
                    'name' => $translation->name,
                    'slug' => $translation->slug,
                    'description' => $translation->description,
                    'meta_title' => $translation->meta_title,
                    'meta_description' => $translation->meta_description,
                ];
            }
            $parent = $row->parent_id ? $parents->get($row->parent_id) : null;
            $payloads[] = [
                'id' => (int) $row->id,
                'public_id' => (string) $row->public_id,
                'parent_public_id' => $parent?->public_id,
                'status' => (string) $row->status,
                'code' => $row->code,
                'catalog_section' => $row->catalog_section,
                'image_url' => $this->mediaUrls->publicPath($row->image_path),
                'position' => (int) $row->position,
                'depth' => (int) $row->depth,
                'featured' => (bool) $row->is_featured,
                'products_count' => (int) ($productCounts[$row->id] ?? 0),
                'name' => $default?->name,
                'slug' => $default?->slug,
                'description' => $default?->description,
                'seo' => [
                    'meta_title' => $default?->meta_title,
                    'meta_description' => $default?->meta_description,
                ],
                'translations' => (object) $map,
                'version' => (int) $row->version,
                'archived_at' => $row->archived_at,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        }

        return $payloads;
    }

    private function findCategory(string $id): object
    {
        if (ctype_digit($id)) {
            $row = DB::table('store_categories')->where('id', (int) $id)->first();
        } else {
            $row = DB::table('store_categories')->where('public_id', $id)->first();
        }
        if ($row === null) {
            throw new ApiException('not_found', 'Category was not found.', 404);
        }

        return $row;
    }

    private function actor(Request $request): ActorContext
    {
        $token = $request->attributes->get('content_api_token');

        return new ActorContext(
            'integration',
            'content-api-token:'.($token?->id ?? 'unknown'),
            'Content API token'.($token?->name ? ' '.$token->name : ''),
        );
    }

    private function resolveLocale(string $input, string $fallback): string
    {
        $locale = strtolower(str_replace('_', '-', trim($input)));
        if ($locale === '') {
            $locale = $fallback;
        }
        if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})?$/', $locale) !== 1) {
            throw new ApiException('validation_failed', 'Invalid locale code.', 422, ['locale' => ['Invalid locale code.']]);
        }
        try {
            if (! app(PlatformLocale::class)->isAvailable($locale)) {
                throw new ApiException('validation_failed', 'Unsupported locale: '.$locale, 422, ['locale' => ['Unsupported locale: '.$locale]]);
            }
        } catch (ApiException $exception) {
            throw $exception;
        } catch (\Throwable) {
        }

        return $locale;
    }

    private function defaultLocale(): string
    {
        try {
            return app(PlatformLocale::class)->defaultCode();
        } catch (\Throwable) {
            return 'en';
        }
    }

    private function requiredPlain(mixed $value, string $field, int $max): string
    {
        $plain = ContentSanitizer::plain((string) ($value ?? ''), $max);
        if ($plain === null || $plain === '') {
            throw new ApiException('validation_failed', "The {$field} field is required.", 422, [
                $field => ["The {$field} field is required."],
            ]);
        }

        return $plain;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
