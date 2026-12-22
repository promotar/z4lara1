<?php

namespace Modules\ContentApi\Resources;

use App\Platform\Core\Localization\PlatformLocale;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\ContentApi\Support\ApiException;
use Modules\ContentApi\Support\ApiResult;
use Modules\ContentApi\Support\ContentSanitizer;
use Modules\ContentApi\Support\Settings;
use Modules\ContentApi\Support\UploadGuard;
use Modules\Store\Application\Catalog\CreateProduct\CreateProductCommand;
use Modules\Store\Application\Catalog\CreateProduct\CreateProductHandler;
use Modules\Store\Application\Catalog\ProductEditorImage;
use Modules\Store\Application\Catalog\ProductEditorService;
use Modules\Store\Application\Catalog\ProductEditorUpdate;
use Modules\Store\Application\Catalog\ProductLifecycleService;
use Modules\Store\Application\Catalog\UpdateProduct\UpdateProductCommand;
use Modules\Store\Application\Catalog\UpdateProduct\UpdateProductHandler;
use Modules\Store\Application\CatalogTransfer\ProductCatalogCsvExporter;
use Modules\Store\Application\Media\ProductMediaService;
use Modules\Store\Application\Media\StoreMediaUrl;
use Modules\Store\Application\Media\UploadProductImageService;
use Modules\Store\Domain\Catalog\ProductVisibility;
use Modules\Store\Domain\Media\MediaRole;
use Modules\Store\Domain\Media\MediaUploadCandidate;
use Modules\Store\Domain\Shared\ActorContext;
use Symfony\Component\HttpFoundation\Response;

final class ProductsResource extends AbstractContentApiResource
{
    public function __construct(
        Settings $settings,
        private readonly UploadGuard $uploads,
        private readonly StoreMediaUrl $mediaUrls,
        private readonly CreateProductHandler $createProduct,
        private readonly UpdateProductHandler $updateProduct,
        private readonly ProductEditorService $editor,
        private readonly ProductLifecycleService $lifecycle,
        private readonly UploadProductImageService $imageUploader,
        private readonly ProductMediaService $productMedia,
        private readonly ProductCatalogCsvExporter $csvExporter,
    ) {
        parent::__construct($settings);
    }

    public function key(): string
    {
        return 'products';
    }

    public function label(): string
    {
        return 'Store products';
    }

    public function description(): string
    {
        return 'Create, edit, archive/restore, export and manage catalog product details, pricing, inventory, categories, brands and gallery media.';
    }

    public function index(Request $request): ApiResult
    {
        $filters = $this->validateListFilters($request);
        $query = $this->filteredQuery($filters);
        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);
        $paginator = $query->paginate($perPage, ['p.*'], 'page', $page);
        $payloads = $this->payloadsFor($paginator->items());

        return ApiResult::ok($payloads, [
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
        $product = $this->findProduct($id);
        $payloads = $this->payloadsFor([$product]);

        return ApiResult::ok($payloads[0]);
    }

    public function store(Request $request): ApiResult
    {
        $locale = $this->resolveLocale((string) $request->input('locale', ''), $this->defaultLocale());
        $data = Validator::make($request->all(), $this->writeRules(true, $locale))->validate();
        $actor = $this->actor($request);

        $name = $this->requiredPlain($data['name'] ?? null, 'name', 255);
        $slug = $this->resolveSlug(
            (string) ($data['slug'] ?? ''),
            $name,
            $locale,
            null,
            array_key_exists('slug', $data),
        );
        $shortDescription = ContentSanitizer::plain($data['short_description'] ?? null, 2000);
        $description = ContentSanitizer::html($data['description'] ?? null, 50000) ?? '';

        $mainImage = null;
        $gallery = [];
        $this->prepareImages($request, $mainImage, $gallery);

        $translations = $this->normalizeTranslationsInput($data['translations'] ?? [], $locale);
        $categories = $this->normalizeCategoriesInput($request);
        $brand = $this->normalizeBrandInput($request, null);
        $tags = $this->normalizeTags($request->input('tags'));
        $publish = $request->boolean('publish');
        $visibility = (string) ($data['visibility'] ?? 'public');
        $publishedAt = ! empty($data['published_at']) ? new DateTimeImmutable((string) $data['published_at']) : null;

        $hasInventoryInput = array_key_exists('stock_status', $data)
            || array_key_exists('stock_quantity', $data)
            || array_key_exists('allow_backorder', $data)
            || $request->has('stock_status')
            || $request->has('stock_quantity')
            || $request->has('allow_backorder');

        $regularPrice = array_key_exists('regular_price', $data) ? ($data['regular_price'] !== null ? (string) $data['regular_price'] : null) : null;
        $salePrice = array_key_exists('sale_price', $data) && $data['sale_price'] !== null ? (string) $data['sale_price'] : null;
        $saleStartsAt = $salePrice !== null ? new DateTimeImmutable((string) ($data['sale_starts_at'] ?? now()->format(DATE_ATOM))) : null;
        $saleEndsAt = $salePrice !== null && ! empty($data['sale_ends_at']) ? new DateTimeImmutable((string) $data['sale_ends_at']) : null;

        $updateInventory = $publish || $hasInventoryInput;
        $stockStatus = (string) ($data['stock_status'] ?? 'in_stock');
        $stockQuantity = array_key_exists('stock_quantity', $data) && $data['stock_quantity'] !== null ? (int) $data['stock_quantity'] : null;
        $allowBackorder = array_key_exists('allow_backorder', $data) ? (bool) $data['allow_backorder'] : false;

        if ($publish && $regularPrice === null) {
            throw new ApiException('validation_failed', 'regular_price is required when publishing a product.', 422, [
                'regular_price' => ['The regular_price field is required when publish is true.'],
            ]);
        }

        $productPublicId = DB::transaction(function () use (
            $locale, $name, $slug, $visibility, $actor, $data, $brand, $tags, $translations,
            $shortDescription, $description, $regularPrice, $salePrice, $saleStartsAt, $saleEndsAt,
            $publishedAt, $categories, $updateInventory, $stockStatus, $stockQuantity, $allowBackorder,
            $mainImage, $gallery, $publish,
        ): string {
            $created = $this->createProduct->handle(new CreateProductCommand(
                'simple',
                $locale,
                $name,
                $slug,
                ProductVisibility::from($visibility),
                $actor,
                $this->nullableString($data['internal_code'] ?? null),
                $this->requiredPlain($data['sku'] ?? null, 'sku', 64),
            ));

            $productPublicId = $created->productPublicId;
            $this->editor->save(new ProductEditorUpdate(
                $productPublicId,
                $created->version,
                $locale,
                $name,
                $slug,
                ProductVisibility::from($visibility),
                $actor,
                $this->nullableString($data['internal_code'] ?? null),
                ContentSanitizer::plain($data['artist_name'] ?? null, 255),
                $shortDescription,
                $description,
                (bool) ($data['featured'] ?? false),
                $brand,
                $tags,
                $publishedAt,
                true,
                $categories['categories'],
                $categories['primary'],
                $regularPrice,
                $salePrice,
                $saleStartsAt,
                $saleEndsAt,
                null,
                $updateInventory,
                $stockStatus,
                $stockQuantity,
                $allowBackorder,
                $mainImage,
                null,
                $gallery,
                [],
                $this->nullableString($data['shipping_policy_mode'] ?? null),
                $this->nullableString($data['shipping_policy'] ?? null),
                $this->nullableString($data['return_policy_mode'] ?? null),
                $this->nullableString($data['return_policy'] ?? null),
                $publish,
            ));

            $this->updateTranslationMeta($productPublicId, $locale, $data);

            foreach ($translations as $translationLocale => $translation) {
                $this->applyAdditionalTranslation($productPublicId, $translationLocale, $translation, $actor);
            }

            return $productPublicId;
        });

        $product = $this->findProduct($productPublicId);
        event('seo.content.saved', [$request, 'store_product', (int) $product->id, $locale]);

        return ApiResult::created($this->payloadsFor([$product])[0]);
    }

    public function update(Request $request, string $id): ApiResult
    {
        $product = $this->findProduct($id);
        $this->rejectArtwork($product);
        if ($product->status === 'archived') {
            throw new ApiException('product_archived', 'Restore the archived product before updating it.', 409);
        }
        if ($request->filled('version') && (int) $request->input('version') !== (int) $product->version) {
            throw new ApiException('version_conflict', 'Product version is stale.', 409, [
                'expected_version' => (int) $request->input('version'),
                'current_version' => (int) $product->version,
            ]);
        }

        $locale = $this->resolveLocale((string) $request->input('locale', $product->default_locale), $this->defaultLocale());
        $data = Validator::make($request->all(), $this->writeRules(false, $locale, (int) $product->id))->validate();
        $all = $request->all();
        $actor = $this->actor($request);

        if (array_key_exists('sku', $all) && $all['sku'] !== null && trim((string) $all['sku']) !== '') {
            $currentSku = DB::table('store_product_variants')->where('product_id', $product->id)->orderByDesc('is_default')->value('sku');
            if ((string) $all['sku'] !== (string) $currentSku) {
                throw new ApiException('sku_immutable', 'The SKU cannot be changed through this endpoint in v1.', 422, [
                    'sku' => ['The SKU cannot be changed through this endpoint in v1.'],
                ]);
            }
        }

        $defaultTranslation = DB::table('store_product_translations')
            ->where('product_id', $product->id)
            ->where('locale', $product->default_locale)
            ->first();
        $localeTranslation = DB::table('store_product_translations')
            ->where('product_id', $product->id)
            ->where('locale', $locale)
            ->first();
        $localeContentKeys = ['name', 'slug', 'short_description', 'description', 'meta_title', 'meta_description'];
        $hasLocaleContent = false;
        foreach ($localeContentKeys as $localeContentKey) {
            if (array_key_exists($localeContentKey, $all)) {
                $hasLocaleContent = true;
                break;
            }
        }
        if ($locale !== $product->default_locale && $localeTranslation === null && ! $hasLocaleContent) {
            $locale = (string) $product->default_locale;
            $localeTranslation = $defaultTranslation;
        }
        $currentTranslation = $localeTranslation ?? $defaultTranslation;

        $name = array_key_exists('name', $all)
            ? $this->requiredPlain($data['name'] ?? null, 'name', 255)
            : (string) ($currentTranslation?->name ?? '');
        if ($name === '') {
            throw new ApiException('validation_failed', 'The name field is required.', 422, ['name' => ['The name field is required.']]);
        }

        $slugInputProvided = array_key_exists('slug', $all);
        $slug = $this->resolveSlug(
            (string) ($data['slug'] ?? ''),
            $name,
            $locale,
            (int) $product->id,
            $slugInputProvided,
            $localeTranslation?->slug,
        );

        $shortDescription = array_key_exists('short_description', $all)
            ? ContentSanitizer::plain($data['short_description'] ?? null, 2000)
            : $currentTranslation?->short_description;
        $description = array_key_exists('description', $all)
            ? (ContentSanitizer::html($data['description'] ?? null, 50000) ?? '')
            : ($currentTranslation?->description ?? '');

        $mainImage = null;
        $gallery = [];
        $this->prepareImages($request, $mainImage, $gallery);

        $translations = $this->normalizeTranslationsInput($data['translations'] ?? [], $locale);
        $visibility = array_key_exists('visibility', $all)
            ? (string) $data['visibility']
            : (string) $product->visibility;
        $internalCode = array_key_exists('internal_code', $all)
            ? $this->nullableString($data['internal_code'] ?? null)
            : $this->nullableString($product->internal_code);
        $artistName = array_key_exists('artist_name', $all)
            ? ContentSanitizer::plain($data['artist_name'] ?? null, 255)
            : ($product->artist_name !== null ? (string) $product->artist_name : null);
        $featured = array_key_exists('featured', $all) ? (bool) $data['featured'] : (bool) $product->is_featured;
        $brand = $this->normalizeBrandInput($request, $product->brand_id ? (int) $product->brand_id : null);
        $tags = array_key_exists('tags', $all) ? $this->normalizeTags($request->input('tags')) : $this->decodeTags($product->tags);
        $publishedAt = ! empty($data['published_at'])
            ? new DateTimeImmutable((string) $data['published_at'])
            : ($product->published_at ? new DateTimeImmutable((string) $product->published_at) : null);

        $categories = $this->resolveCategoriesForUpdate($request, (int) $product->id);
        $syncCategories = array_key_exists('categories', $all) || array_key_exists('primary_category', $all);

        $regularPrice = array_key_exists('regular_price', $all) && $data['regular_price'] !== null
            ? (string) $data['regular_price']
            : null;
        $salePrice = array_key_exists('sale_price', $all) && $data['sale_price'] !== null
            ? (string) $data['sale_price']
            : null;
        $saleStartsAt = $salePrice !== null ? new DateTimeImmutable((string) ($data['sale_starts_at'] ?? now()->format(DATE_ATOM))) : null;
        $saleEndsAt = $salePrice !== null && ! empty($data['sale_ends_at']) ? new DateTimeImmutable((string) $data['sale_ends_at']) : null;

        $inventoryKeysPresent = array_key_exists('stock_status', $all)
            || array_key_exists('stock_quantity', $all)
            || array_key_exists('allow_backorder', $all);
        $updateInventory = $inventoryKeysPresent;
        [$stockStatus, $stockQuantity, $allowBackorder] = $this->inventoryUpdateValues(
            $product,
            $inventoryKeysPresent,
            array_key_exists('stock_status', $all) ? (string) $data['stock_status'] : null,
            array_key_exists('stock_quantity', $all) && $data['stock_quantity'] !== null ? (int) $data['stock_quantity'] : null,
            array_key_exists('stock_quantity', $all),
            array_key_exists('allow_backorder', $all) ? (bool) $data['allow_backorder'] : null,
        );

        $publish = $request->boolean('publish');
        $shippingMode = array_key_exists('shipping_policy_mode', $all) ? $this->nullableString($data['shipping_policy_mode'] ?? null) : null;
        $shippingPolicy = array_key_exists('shipping_policy', $all) ? $this->nullableString($data['shipping_policy'] ?? null) : null;
        $returnMode = array_key_exists('return_policy_mode', $all) ? $this->nullableString($data['return_policy_mode'] ?? null) : null;
        $returnPolicy = array_key_exists('return_policy', $all) ? $this->nullableString($data['return_policy'] ?? null) : null;

        DB::transaction(function () use (
            $request, $product, $locale, $name, $slug, $shortDescription, $description, $visibility, $internalCode,
            $artistName, $featured, $brand, $tags, $publishedAt, $categories, $syncCategories, $regularPrice,
            $salePrice, $saleStartsAt, $saleEndsAt, $updateInventory, $stockStatus, $stockQuantity, $allowBackorder,
            $mainImage, $gallery, $shippingMode, $shippingPolicy, $returnMode, $returnPolicy, $publish, $all, $data, $actor,
            $translations, $slugInputProvided,
        ): void {
            $expectedVersion = (int) $product->version;
            $this->editor->save(new ProductEditorUpdate(
                (string) $product->public_id,
                $expectedVersion,
                $locale,
                $name,
                $slug,
                ProductVisibility::from($visibility),
                $actor,
                $internalCode,
                $artistName,
                $shortDescription,
                $description,
                $featured,
                $brand,
                $tags,
                $publishedAt,
                $syncCategories,
                $categories['categories'],
                $categories['primary'],
                $regularPrice,
                $salePrice,
                $saleStartsAt,
                $saleEndsAt,
                null,
                $updateInventory,
                $stockStatus,
                $stockQuantity,
                $allowBackorder,
                $mainImage,
                null,
                $gallery,
                [],
                $shippingMode,
                $shippingPolicy,
                $returnMode,
                $returnPolicy,
                $publish,
            ));

            if (array_key_exists('meta_title', $all) || array_key_exists('meta_description', $all)) {
                $this->updateTranslationMeta((string) $product->public_id, $locale, $data);
            }

            foreach ($translations as $translationLocale => $translation) {
                $this->applyAdditionalTranslation((string) $product->public_id, $translationLocale, $translation, $actor);
            }

            DB::table('store_product_translations')
                ->where('product_id', $product->id)
                ->where('locale', $locale)
                ->update(['updated_at' => now()]);
        });

        $updated = $this->findProduct((string) $product->public_id);
        event('seo.content.saved', [$request, 'store_product', (int) $updated->id, $locale]);

        return ApiResult::ok($this->payloadsFor([$updated])[0]);
    }

    public function destroy(Request $request, string $id): ApiResult
    {
        $product = $this->findProduct($id);
        $this->rejectArtwork($product);
        $actor = $this->actor($request);

        if ($product->status !== 'archived') {
            $this->lifecycle->archive((string) $product->public_id, (int) $product->version, $actor);
        }

        $fresh = $this->findProduct((string) $product->public_id);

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
        $product = $this->findProduct($id);
        $this->rejectArtwork($product);
        $actor = $this->actor($request);

        if ($product->status !== 'archived') {
            throw new ApiException('product_not_archived', 'Only an archived product can be restored.', 409);
        }

        $this->lifecycle->restore((string) $product->public_id, (int) $product->version, $actor);
        $fresh = $this->findProduct((string) $product->public_id);

        return ApiResult::ok($this->payloadsFor([$fresh])[0]);
    }

    public function export(Request $request): Response
    {
        $validated = Validator::make($request->query(), [
            'format' => ['nullable', 'in:json,csv'],
        ])->validate();
        $format = $validated['format'] ?? 'json';
        $filename = 'products-export-'.now()->format('Ymd-His').'.'.$format;

        if ($format === 'csv') {
            return response()->streamDownload(function (): void {
                $out = fopen('php://output', 'wb');
                if ($out === false) {
                    return;
                }
                $this->csvExporter->write($out);
                fclose($out);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ]);
        }

        $filters = $this->validateListFilters($request);
        $query = $this->filteredQuery($filters)->reorder()->orderBy('p.id');

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, '{"exported_at":'.json_encode(now()->toIso8601String()).',"resource":"products","data":[');
            $first = true;
            $query->chunk(200, function ($products) use ($out, &$first): void {
                foreach ($this->payloadsFor($products->all()) as $payload) {
                    if (! $first) {
                        fwrite($out, ',');
                    }
                    $first = false;
                    fwrite($out, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
            });
            fwrite($out, ']}');
            fclose($out);
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function uploadMedia(Request $request, string $id): ApiResult
    {
        $product = $this->findProduct($id);
        $this->rejectArtwork($product);
        if ($product->status === 'archived') {
            throw new ApiException('product_archived', 'Restore the archived product before uploading media.', 409);
        }

        $data = Validator::make($request->all(), [
            'image' => ['required', 'file'],
            'role' => ['nullable', 'in:cover,gallery,thumbnail,swatch'],
            'primary' => ['nullable', 'boolean'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'variant' => ['nullable', 'string', 'max:64'],
            'locale' => ['nullable', 'string', 'max:16'],
            'alt_text' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $file = $request->file('image');
        if (! $file instanceof UploadedFile) {
            throw new ApiException('validation_failed', 'The image field is required.', 422, ['image' => ['The image is required.']]);
        }

        $meta = $this->uploads->validate($file, 'product_image');
        $role = (string) ($data['role'] ?? 'gallery');
        $locale = array_key_exists('locale', $data) && $data['locale'] !== null
            ? $this->resolveLocale((string) $data['locale'], $this->defaultLocale())
            : null;
        $altText = ContentSanitizer::plain($data['alt_text'] ?? null, 1000);
        $actor = $this->actor($request);
        $token = $request->attributes->get('content_api_token');

        try {
            $associationPublicId = $this->imageUploader->upload(
                (string) $product->public_id,
                $this->nullableString($data['variant'] ?? null),
                (string) $file->getRealPath(),
                new MediaUploadCandidate(
                    'api-image.'.$meta['extension'],
                    $meta['mime_type'],
                    $meta['size_bytes'],
                    $meta['width'],
                    $meta['height'],
                ),
                MediaRole::from($role),
                $request->boolean('primary'),
                max(0, (int) ($data['position'] ?? 0)),
                $actor,
                $locale,
                $altText,
            );
        } catch (\InvalidArgumentException $exception) {
            throw new ApiException('validation_failed', $exception->getMessage(), 422);
        }

        DB::table('content_api_media')->insert([
            'public_id' => (string) Str::ulid(),
            'resource_key' => 'products',
            'resource_id' => (string) $product->public_id,
            'media_id' => $associationPublicId,
            'path' => null,
            'disk' => 'public',
            'mime_type' => $meta['mime_type'],
            'original_filename' => $meta['original_filename'],
            'size_bytes' => $meta['size_bytes'],
            'created_by_token_id' => $token?->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mediaItem = $this->mediaPayloadByAssociation((int) $product->id, $associationPublicId);
        if ($mediaItem === null) {
            throw new ApiException('upload_failed', 'The product image was stored but its media record could not be loaded.', 500);
        }

        return ApiResult::created($mediaItem);
    }

    public function deleteMedia(Request $request, string $id, string $mediaId): ApiResult
    {
        $product = $this->findProduct($id);
        $this->rejectArtwork($product);

        $tracked = DB::table('content_api_media')
            ->where('resource_key', 'products')
            ->where('resource_id', (string) $product->public_id)
            ->where('media_id', $mediaId)
            ->exists();

        $association = DB::table('store_product_media as pm')
            ->leftJoin('store_media_assets as asset', 'asset.id', '=', 'pm.media_asset_id')
            ->where('pm.product_id', $product->id)
            ->where('pm.public_id', $mediaId)
            ->first(['pm.id', 'asset.id as asset_id', 'asset.disk', 'asset.path']);

        try {
            $unreferenced = $this->productMedia->remove((string) $product->public_id, $mediaId);
        } catch (\InvalidArgumentException $exception) {
            throw new ApiException('not_found', 'Product media was not found for this product.', 404);
        }

        $binaryDeleted = false;
        if ($unreferenced && $tracked && $association !== null && $association->asset_id !== null) {
            $assetId = (int) $association->asset_id;
            $path = ltrim((string) ($association->path ?? ''), '/');
            $stillUsed = DB::table('store_product_media')->where('media_asset_id', $assetId)->exists();
            if (! $stillUsed) {
                if (($association->disk ?? 'public') === 'public' && str_starts_with($path, 'media/store/products/') && ! str_contains($path, '..')) {
                    try {
                        Storage::disk('public')->delete($path);
                    } catch (\Throwable) {
                    }
                }
                DB::table('store_media_assets')->where('id', $assetId)->delete();
                $binaryDeleted = true;
            }
        }

        DB::table('content_api_media')
            ->where('resource_key', 'products')
            ->where('resource_id', (string) $product->public_id)
            ->where('media_id', $mediaId)
            ->delete();

        return ApiResult::ok([
            'id' => $mediaId,
            'deleted' => true,
            'binary_preserved' => ! $binaryDeleted,
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function filteredQuery(array $filters): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('store_products as p')
            ->where('p.type_code', '!=', 'artwork')
            ->whereNotExists(function ($external): void {
                $external->selectRaw('1')
                    ->from('store_external_sellables as owner')
                    ->whereColumn('owner.product_id', 'p.id');
            });

        if (! empty($filters['status'])) {
            $query->where('p.status', $filters['status']);
        } elseif (empty($filters['include_archived'])) {
            $query->where('p.status', '!=', 'archived');
        }
        if (! empty($filters['visibility'])) {
            $query->where('p.visibility', $filters['visibility']);
        }
        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($inner) use ($search): void {
                $inner->where('p.public_id', 'like', $search)
                    ->orWhere('p.internal_code', 'like', $search)
                    ->orWhereExists(function ($translations) use ($search): void {
                        $translations->selectRaw('1')
                            ->from('store_product_translations as translation')
                            ->whereColumn('translation.product_id', 'p.id')
                            ->where(function ($t) use ($search): void {
                                $t->where('translation.name', 'like', $search)
                                    ->orWhere('translation.slug', 'like', $search);
                            });
                    })
                    ->orWhereExists(function ($variants) use ($search): void {
                        $variants->selectRaw('1')
                            ->from('store_product_variants as variant')
                            ->whereColumn('variant.product_id', 'p.id')
                            ->where('variant.sku', 'like', $search);
                    });
            });
        }
        if (! empty($filters['category'])) {
            $category = trim((string) $filters['category']);
            $query->whereExists(function ($categories) use ($category): void {
                $categories->selectRaw('1')
                    ->from('store_product_categories as product_category')
                    ->join('store_categories as category', 'category.id', '=', 'product_category.category_id')
                    ->whereColumn('product_category.product_id', 'p.id')
                    ->where('category.public_id', $category);
            });
        }
        if (! empty($filters['brand'])) {
            $brand = trim((string) $filters['brand']);
            $query->whereExists(function ($brands) use ($brand): void {
                $brands->selectRaw('1')
                    ->from('store_brands as brand')
                    ->whereColumn('brand.id', 'p.brand_id')
                    ->where('brand.public_id', $brand);
            });
        }
        if (! empty($filters['sku'])) {
            $sku = trim((string) $filters['sku']);
            $query->whereExists(function ($variants) use ($sku): void {
                $variants->selectRaw('1')
                    ->from('store_product_variants as variant')
                    ->whereColumn('variant.product_id', 'p.id')
                    ->where('variant.sku', $sku);
            });
        }

        $sortMap = [
            'id' => 'p.id',
            'created_at' => 'p.created_at',
            'updated_at' => 'p.updated_at',
            'published_at' => 'p.published_at',
            'catalog_position' => 'p.catalog_position',
        ];
        $sort = $sortMap[(string) ($filters['sort'] ?? 'updated_at')] ?? 'p.updated_at';
        $order = strtolower((string) ($filters['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sort, $order);
        if ($sort !== 'p.id') {
            $query->orderByDesc('p.id');
        }

        return $query;
    }

    /** @return array<string, mixed> */
    private function validateListFilters(Request $request): array
    {
        return Validator::make($request->query(), [
            'status' => ['nullable', 'in:draft,published,archived'],
            'visibility' => ['nullable', 'in:public,hidden'],
            'search' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:64'],
            'brand' => ['nullable', 'string', 'max:64'],
            'sku' => ['nullable', 'string', 'max:64'],
            'include_archived' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:id,created_at,updated_at,published_at,catalog_position'],
            'order' => ['nullable', 'in:asc,desc'],
        ])->validate();
    }

    /** @return array<string, mixed> */
    private function writeRules(bool $creating, string $locale, ?int $productId = null): array
    {
        $skuRules = $creating ? ['required', 'string', 'max:64', Rule::unique('store_product_variants', 'sku')] : ['nullable', 'string', 'max:64'];
        $internalUnique = Rule::unique('store_products', 'internal_code');
        if ($productId !== null) {
            $internalUnique->ignore($productId);
        }

        $rules = [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'in:simple'],
            'sku' => $skuRules,
            'locale' => ['nullable', 'string', 'max:16'],
            'internal_code' => ['nullable', 'string', 'max:128', $internalUnique],
            'artist_name' => ['nullable', 'string', 'max:255'],
            'short_description' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:50000'],
            'visibility' => ['nullable', 'in:public,hidden'],
            'featured' => ['nullable', 'boolean'],
            'brand' => ['nullable', 'string', 'max:64'],
            'tags' => ['nullable'],
            'categories' => ['nullable', 'array', 'max:100'],
            'categories.*' => ['string', 'max:64'],
            'primary_category' => ['nullable', 'string', 'max:64'],
            'shipping_policy_mode' => ['nullable', 'in:inherit,custom'],
            'shipping_policy' => ['nullable', 'string', 'max:20000'],
            'return_policy_mode' => ['nullable', 'in:inherit,custom'],
            'return_policy' => ['nullable', 'string', 'max:20000'],
            'published_at' => ['nullable', 'date'],
            'regular_price' => ['nullable', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'sale_price' => ['nullable', 'regex:/^\d+(?:\.\d{1,3})?$/'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => ['nullable', 'date', 'after:sale_starts_at'],
            'stock_status' => ['nullable', 'in:in_stock,out_of_stock'],
            'stock_quantity' => ['nullable', 'integer', 'min:0'],
            'allow_backorder' => ['nullable', 'boolean'],
            'publish' => ['nullable', 'boolean'],
            'version' => ['nullable', 'integer', 'min:1'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:2000'],
            'main_image' => ['nullable', 'file'],
            'gallery' => ['nullable', 'array', 'max:8'],
            'gallery.*' => ['file'],
            'translations' => ['nullable', 'array', 'max:20'],
            'translations.*.name' => ['nullable', 'string', 'max:255'],
            'translations.*.slug' => ['nullable', 'string', 'max:255'],
            'translations.*.short_description' => ['nullable', 'string', 'max:2000'],
            'translations.*.description' => ['nullable', 'string', 'max:50000'],
            'translations.*.meta_title' => ['nullable', 'string', 'max:255'],
            'translations.*.meta_description' => ['nullable', 'string', 'max:2000'],
        ];

        return $rules;
    }

    /** @return array{featured:bool,locale:string} */
    private function normalizeTranslationsInput(mixed $translations, string $defaultLocale): array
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

    /** @return array{categories:list<string>,primary:?string} */
    private function normalizeCategoriesInput(Request $request): array
    {
        $categories = $request->input('categories', []);
        if (! is_array($categories)) {
            $categories = [];
        }
        $categories = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $categories,
        ))));
        $primary = $this->nullableString($request->input('primary_category'));
        if ($primary === null && $categories !== []) {
            $primary = $categories[0];
        }
        if ($primary !== null && ! in_array($primary, $categories, true)) {
            throw new ApiException('validation_failed', 'primary_category must be one of the selected categories.', 422, [
                'primary_category' => ['primary_category must be one of the selected categories.'],
            ]);
        }

        return ['categories' => $categories, 'primary' => $primary];
    }

    /** @return array{categories:list<string>,primary:?string} */
    private function resolveCategoriesForUpdate(Request $request, int $productId): array
    {
        $all = $request->all();
        $rows = DB::table('store_product_categories as pc')
            ->join('store_categories as c', 'c.id', '=', 'pc.category_id')
            ->where('pc.product_id', $productId)
            ->orderByDesc('pc.is_primary')
            ->orderBy('pc.position')
            ->get(['c.public_id', 'pc.is_primary']);
        $existingCategories = $rows->pluck('public_id')->map(static fn ($v): string => (string) $v)->values()->all();
        $primaryRow = $rows->firstWhere('is_primary', 1);
        $existingPrimary = $primaryRow?->public_id !== null ? (string) $primaryRow->public_id : ($existingCategories[0] ?? null);

        if (array_key_exists('categories', $all)) {
            $normalized = $this->normalizeCategoriesInput($request);
            if (! array_key_exists('primary_category', $all)) {
                $normalized['primary'] = $normalized['categories'][0] ?? null;
            }

            return $normalized;
        }

        if (array_key_exists('primary_category', $all)) {
            $primary = $this->nullableString($request->input('primary_category'));
            if ($primary !== null && ! in_array($primary, $existingCategories, true)) {
                throw new ApiException('validation_failed', 'primary_category must be one of the product categories.', 422, [
                    'primary_category' => ['primary_category must be one of the product categories.'],
                ]);
            }

            return ['categories' => $existingCategories, 'primary' => $primary];
        }

        return ['categories' => $existingCategories, 'primary' => $existingPrimary];
    }

    private function normalizeBrandInput(Request $request, ?int $existingBrandId): ?string
    {
        $all = $request->all();
        if (! array_key_exists('brand', $all)) {
            if ($existingBrandId === null) {
                return null;
            }

            return DB::table('store_brands')->where('id', $existingBrandId)->value('public_id');
        }

        $brand = $this->nullableString($request->input('brand'));
        if ($brand === null) {
            return null;
        }
        $exists = DB::table('store_brands')
            ->where('public_id', $brand)
            ->where('status', '!=', 'archived')
            ->exists();
        if (! $exists) {
            throw new ApiException('validation_failed', 'The selected brand was not found or is archived.', 422, [
                'brand' => ['The selected brand was not found or is archived.'],
            ]);
        }

        return $brand;
    }

    /** @return list<string> */
    private function normalizeTags(mixed $tags): array
    {
        $raw = [];
        if (is_string($tags)) {
            $raw = preg_split('/[,;\r\n]+/u', $tags, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        } elseif (is_array($tags)) {
            $raw = $tags;
        }
        $normalized = [];
        foreach ($raw as $tag) {
            if (! is_scalar($tag)) {
                continue;
            }
            $tag = ContentSanitizer::plain((string) $tag, 80);
            if ($tag !== null && $tag !== '') {
                $normalized[] = $tag;
            }
            if (count($normalized) >= 30) {
                break;
            }
        }

        return array_values(array_unique($normalized));
    }

    /** @return list<string> */
    private function decodeTags(mixed $tags): array
    {
        if (is_string($tags)) {
            $decoded = json_decode($tags, true);
            $tags = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($tags)) {
            return [];
        }

        return array_values(array_filter(array_map(static fn ($v): string => trim((string) $v), $tags)));
    }

    private function resolveSlug(
        string $input,
        string $name,
        string $locale,
        ?int $ignoreProductId,
        bool $provided,
        ?string $existingSlug = null,
    ): string {
        if (! $provided && $existingSlug !== null && $existingSlug !== '') {
            return (string) $existingSlug;
        }
        $base = $this->normalizeSlug($input !== '' ? $input : $name, 'product');
        if ($provided && $input !== '') {
            $base = $this->normalizeSlug($input, 'product');
            $this->assertSlugAvailable($base, $locale, $ignoreProductId);

            return $base;
        }

        $slug = $base;
        $i = 2;
        while ($this->slugExists($slug, $locale, $ignoreProductId)) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private function assertSlugAvailable(string $slug, string $locale, ?int $ignoreProductId): void
    {
        if ($this->slugExists($slug, $locale, $ignoreProductId)) {
            throw new ApiException('validation_failed', 'This product slug is already used for this locale.', 422, [
                'slug' => ['This product slug is already used for this locale.'],
            ]);
        }
    }

    private function slugExists(string $slug, string $locale, ?int $ignoreProductId): bool
    {
        return DB::table('store_product_translations')
            ->where('locale', $locale)
            ->where('slug', $slug)
            ->when($ignoreProductId !== null, fn ($q) => $q->where('product_id', '!=', $ignoreProductId))
            ->exists();
    }

    private function normalizeSlug(string $value, string $default): string
    {
        $slug = mb_strtolower(trim($value), 'UTF-8');
        $slug = preg_replace('/[\s_]+/u', '-', $slug) ?? $slug;
        $slug = preg_replace('/[^\p{L}\p{N}-]+/u', '', $slug) ?? $slug;
        $slug = preg_replace('/-+/u', '-', $slug) ?? $slug;
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = $default.'-'.Str::lower(Str::random(8));
        }

        return mb_substr($slug, 0, 255, 'UTF-8');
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
            // Allow when locale metadata is unavailable in a stripped environment.
        }

        return $locale;
    }

    private function prepareImages(Request $request, ?ProductEditorImage &$mainImage, array &$gallery): void
    {
        $mainImage = null;
        $gallery = [];

        $mainFile = $request->file('main_image');
        if ($mainFile instanceof UploadedFile) {
            $meta = $this->uploads->validate($mainFile, 'product_image');
            $mainImage = $this->editorImage($mainFile, $meta);
        }

        $galleryFiles = $request->file('gallery', []);
        if (! is_array($galleryFiles)) {
            $galleryFiles = $galleryFiles instanceof UploadedFile ? [$galleryFiles] : [];
        }
        foreach ($galleryFiles as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $meta = $this->uploads->validate($file, 'product_image');
            $gallery[] = $this->editorImage($file, $meta);
        }
    }

    /** @param array{extension:string,mime_type:string,size_bytes:int,width:?int,height:?int,original_filename:string} $meta */
    private function editorImage(UploadedFile $file, array $meta): ProductEditorImage
    {
        return new ProductEditorImage(
            (string) $file->getRealPath(),
            new MediaUploadCandidate('api-image.'.$meta['extension'], $meta['mime_type'], $meta['size_bytes'], $meta['width'], $meta['height']),
        );
    }

    /** @param array<string, mixed> $data */
    private function updateTranslationMeta(string $productPublicId, string $locale, array $data): void
    {
        $productId = DB::table('store_products')->where('public_id', $productPublicId)->value('id');
        if ($productId === null) {
            return;
        }
        $updates = [];
        if (array_key_exists('meta_title', $data)) {
            $updates['meta_title'] = ContentSanitizer::plain($data['meta_title'] ?? null, 255);
        }
        if (array_key_exists('meta_description', $data)) {
            $updates['meta_description'] = ContentSanitizer::plain($data['meta_description'] ?? null, 2000);
        }
        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table('store_product_translations')
                ->where('product_id', $productId)
                ->where('locale', $locale)
                ->update($updates);
        }
    }

    /** @param array<string, mixed> $translation */
    private function applyAdditionalTranslation(string $productPublicId, string $locale, array $translation, ActorContext $actor): void
    {
        $product = DB::table('store_products')->where('public_id', $productPublicId)->first();
        if ($product === null) {
            throw new ApiException('not_found', 'Product was not found.', 404);
        }
        $productId = (int) $product->id;
        $existing = DB::table('store_product_translations')->where('product_id', $productId)->where('locale', $locale)->first();
        $default = DB::table('store_product_translations')->where('product_id', $productId)->where('locale', $product->default_locale)->first();

        $name = array_key_exists('name', $translation)
            ? $this->requiredPlain($translation['name'] ?? null, 'translations.'.$locale.'.name', 255)
            : ($existing?->name ?? $default?->name ?? '');
        if ($name === '') {
            throw new ApiException('validation_failed', 'A name is required for each translation.', 422, [
                'translations.'.$locale.'.name' => ['A name is required for the translation.'],
            ]);
        }
        $slug = array_key_exists('slug', $translation) && trim((string) $translation['slug']) !== ''
            ? $this->resolveSlug((string) $translation['slug'], $name, $locale, $productId, true)
            : $this->resolveSlug('', $name, $locale, $productId, false, $existing?->slug);
        $shortDescription = array_key_exists('short_description', $translation)
            ? ContentSanitizer::plain($translation['short_description'] ?? null, 2000)
            : $existing?->short_description;
        $description = array_key_exists('description', $translation)
            ? (ContentSanitizer::html($translation['description'] ?? null, 50000) ?? '')
            : ($existing?->description ?? '');

        $brandPublicId = $product->brand_id
            ? DB::table('store_brands')->where('id', $product->brand_id)->value('public_id')
            : null;
        $publishedAt = $product->published_at ? new DateTimeImmutable((string) $product->published_at) : null;

        $this->updateProduct->handle(new UpdateProductCommand(
            $productPublicId,
            (int) $product->version,
            $locale,
            $name,
            $slug,
            ProductVisibility::from((string) $product->visibility),
            $actor,
            $this->nullableString($product->internal_code),
            $this->nullableString($product->artist_name),
            $shortDescription,
            $description,
            (bool) $product->is_featured,
            $brandPublicId,
            $this->decodeTags($product->tags),
            $publishedAt,
        ));

        $metaUpdates = [];
        if (array_key_exists('meta_title', $translation)) {
            $metaUpdates['meta_title'] = ContentSanitizer::plain($translation['meta_title'] ?? null, 255);
        }
        if (array_key_exists('meta_description', $translation)) {
            $metaUpdates['meta_description'] = ContentSanitizer::plain($translation['meta_description'] ?? null, 2000);
        }
        if ($metaUpdates !== []) {
            $metaUpdates['updated_at'] = now();
            DB::table('store_product_translations')
                ->where('product_id', $productId)
                ->where('locale', $locale)
                ->update($metaUpdates);
        }
    }

    /**
     * @return array{0:string,1:?int,2:bool}
     */
    private function inventoryUpdateValues(
        object $product,
        bool $present,
        ?string $inputStatus,
        ?int $inputQuantity,
        bool $quantityKeyPresent,
        ?bool $inputAllowBackorder,
    ): array {
        if (! $present) {
            return ['in_stock', null, false];
        }

        $variant = DB::table('store_product_variants')
            ->where('product_id', $product->id)
            ->orderByDesc('is_default')
            ->orderBy('position')
            ->first();
        $inventory = $variant
            ? DB::table('store_inventory_items')->where('variant_id', $variant->id)->first()
            : null;

        $allowBackorder = $inputAllowBackorder ?? ($inventory ? (bool) $inventory->allow_backorder : false);

        if ($quantityKeyPresent && $inputQuantity !== null) {
            $status = $inputStatus ?? ($inputQuantity > 0 ? 'in_stock' : 'out_of_stock');

            return [$status, $inputQuantity, $allowBackorder];
        }

        if ($inventory !== null) {
            $isTracked = (string) $inventory->tracking_mode === 'tracked';
            $status = $inputStatus ?? (($isTracked && (int) $inventory->on_hand <= 0) ? 'out_of_stock' : 'in_stock');
            $quantity = $isTracked ? (int) $inventory->on_hand : null;

            return [$status, $quantity, $allowBackorder];
        }

        return [$inputStatus ?? 'in_stock', null, $allowBackorder];
    }

    /** @return list<array<string, mixed>> */
    private function payloadsFor(array $products): array
    {
        if ($products === []) {
            return [];
        }

        $productIds = array_map(static fn ($row): int => (int) $row->id, $products);
        $translations = DB::table('store_product_translations')->whereIn('product_id', $productIds)->orderBy('locale')->get()->groupBy('product_id');
        $variants = DB::table('store_product_variants')->whereIn('product_id', $productIds)->orderByDesc('is_default')->orderBy('position')->orderBy('id')->get()->groupBy('product_id');
        $variantIds = $variants->flatten(1)->pluck('id')->map(static fn ($id): int => (int) $id)->unique()->all();
        $prices = $variantIds === [] ? collect() : DB::table('store_prices')->whereIn('variant_id', $variantIds)->orderBy('priority')->orderBy('id')->get()->groupBy('variant_id');
        $inventory = $variantIds === [] ? collect() : DB::table('store_inventory_items')->whereIn('variant_id', $variantIds)->get()->keyBy('variant_id');
        $brandIds = array_values(array_unique(array_filter(array_map(static fn ($row): int => (int) $row->brand_id, $products))));
        $brands = $brandIds === [] ? collect() : DB::table('store_brands')->whereIn('id', $brandIds)->get()->keyBy('id');

        $categoryLinks = DB::table('store_product_categories as pc')
            ->join('store_categories as c', 'c.id', '=', 'pc.category_id')
            ->whereIn('pc.product_id', $productIds)
            ->orderByDesc('pc.is_primary')
            ->orderBy('pc.position')
            ->get(['pc.product_id', 'pc.is_primary', 'pc.position as assignment_position', 'c.id', 'c.public_id', 'c.code', 'c.status']);
        $categoryIds = $categoryLinks->pluck('id')->unique()->all();
        $categoryTranslations = $categoryIds === [] ? collect() : DB::table('store_category_translations')->whereIn('category_id', $categoryIds)->get()->groupBy('category_id');

        $media = DB::table('store_product_media as pm')
            ->leftJoin('store_media_assets as asset', 'asset.id', '=', 'pm.media_asset_id')
            ->leftJoin('store_product_variants as variant', 'variant.id', '=', 'pm.variant_id')
            ->whereIn('pm.product_id', $productIds)
            ->orderByDesc('pm.is_primary')
            ->orderBy('pm.position')
            ->orderBy('pm.id')
            ->get([
                'pm.id', 'pm.product_id', 'pm.public_id', 'pm.role', 'pm.is_primary', 'pm.position', 'pm.visibility',
                'variant.public_id as variant_public_id', 'asset.public_id as asset_public_id', 'asset.disk',
                'asset.path', 'asset.original_filename', 'asset.mime_type', 'asset.size_bytes', 'asset.width', 'asset.height',
            ]);
        $mediaIds = $media->pluck('id')->all();
        $mediaTranslations = $mediaIds === [] ? collect() : DB::table('store_product_media_translations')->whereIn('product_media_id', $mediaIds)->orderBy('locale')->get()->groupBy('product_media_id');
        $mediaByProduct = $media->groupBy('product_id');

        $payloads = [];
        foreach ($products as $row) {
            $productTranslations = $translations->get($row->id, collect());
            $productVariants = $variants->get($row->id, collect());
            $defaultVariant = $productVariants->firstWhere('is_default', 1) ?? $productVariants->first();
            $defaultTranslation = $productTranslations->firstWhere('locale', $row->default_locale) ?? $productTranslations->first();

            $translationMap = [];
            foreach ($productTranslations as $translation) {
                $translationMap[$translation->locale] = [
                    'name' => $translation->name,
                    'slug' => $translation->slug,
                    'short_description' => $translation->short_description,
                    'description' => $translation->description,
                    'meta_title' => $translation->meta_title,
                    'meta_description' => $translation->meta_description,
                ];
            }

            $variantPayloads = [];
            $defaultRegular = null;
            $defaultSale = null;
            $currency = (string) config('store.default_currency', 'JOD');
            foreach ($productVariants as $variant) {
                $variantPrices = $prices->get($variant->id, collect());
                $pricePayloads = [];
                foreach ($variantPrices as $price) {
                    $currency = (string) $price->currency ?: $currency;
                    $pricePayloads[] = [
                        'public_id' => $price->public_id,
                        'type' => $price->type,
                        'amount_minor' => (int) $price->amount_minor,
                        'amount' => $this->decimal($price->amount_minor, (string) $price->currency),
                        'currency' => $price->currency,
                        'starts_at' => $price->starts_at,
                        'ends_at' => $price->ends_at,
                        'priority' => (int) $price->priority,
                        'status' => $price->status,
                        'archived_at' => $price->archived_at,
                    ];
                }
                $regularRow = $variantPrices
                    ->filter(fn ($p): bool => $p->type === 'regular' && $p->archived_at === null && ($p->status ?? 'active') === 'active')
                    ->sortByDesc('id')
                    ->first();
                $saleRow = $variantPrices
                    ->filter(fn ($p): bool => $p->type === 'sale' && $p->archived_at === null && ($p->status ?? 'active') === 'active'
                        && ($p->starts_at === null || $p->starts_at <= now())
                        && ($p->ends_at === null || $p->ends_at >= now()))
                    ->sortByDesc('id')
                    ->first();
                $inv = $inventory->get($variant->id);
                $variantPayloads[] = [
                    'public_id' => $variant->public_id,
                    'sku' => $variant->sku,
                    'barcode' => $variant->barcode,
                    'status' => $variant->status,
                    'is_default' => (bool) $variant->is_default,
                    'position' => (int) $variant->position,
                    'regular_price' => $regularRow ? $this->decimal($regularRow->amount_minor, (string) $regularRow->currency) : null,
                    'sale_price' => $saleRow ? $this->decimal($saleRow->amount_minor, (string) $saleRow->currency) : null,
                    'currency' => $regularRow?->currency ?? $currency,
                    'stock_status' => $inv ? (((string) $inv->tracking_mode === 'tracked' && (int) $inv->on_hand <= 0 && ! (bool) $inv->allow_backorder) ? 'out_of_stock' : 'in_stock') : null,
                    'stock_quantity' => $inv ? (int) $inv->on_hand : null,
                    'reserved_quantity' => $inv ? (int) $inv->reserved : null,
                    'tracking_mode' => $inv?->tracking_mode,
                    'allow_backorder' => $inv ? (bool) $inv->allow_backorder : false,
                    'inventory_public_id' => $inv?->public_id,
                    'prices' => $pricePayloads,
                    'archived_at' => $variant->archived_at,
                ];
                if ($defaultVariant !== null && $variant->id === $defaultVariant->id) {
                    $defaultRegular = $regularRow ? $this->decimal($regularRow->amount_minor, (string) $regularRow->currency) : null;
                    $defaultSale = $saleRow ? $this->decimal($saleRow->amount_minor, (string) $saleRow->currency) : null;
                    $currency = (string) ($regularRow?->currency ?? $currency);
                }
            }

            $defaultVariantInventory = $defaultVariant ? $inventory->get($defaultVariant->id) : null;
            $categories = $categoryLinks->where('product_id', $row->id)->map(function ($link) use ($categoryTranslations, $row): array {
                $catTranslations = $categoryTranslations->get($link->id, collect());
                $translation = $catTranslations->firstWhere('locale', $row->default_locale) ?? $catTranslations->first();

                return [
                    'id' => (int) $link->id,
                    'public_id' => $link->public_id,
                    'code' => $link->code,
                    'name' => $translation?->name,
                    'slug' => $translation?->slug,
                    'is_primary' => (bool) $link->is_primary,
                    'position' => (int) $link->assignment_position,
                ];
            })->values()->all();

            $mediaPayloads = [];
            foreach ($mediaByProduct->get($row->id, collect()) as $item) {
                $mediaPayloads[] = $this->mediaPayload($item, $mediaTranslations->get($item->id, collect())->all());
            }

            $brandRow = $row->brand_id ? $brands->get($row->brand_id) : null;

            $payloads[] = [
                'id' => (int) $row->id,
                'public_id' => (string) $row->public_id,
                'type' => (string) $row->type_code,
                'locale' => (string) $row->default_locale,
                'name' => $defaultTranslation?->name,
                'slug' => $defaultTranslation?->slug,
                'short_description' => $defaultTranslation?->short_description,
                'description' => $defaultTranslation?->description,
                'status' => (string) $row->status,
                'visibility' => (string) $row->visibility,
                'internal_code' => $row->internal_code,
                'artist_name' => $row->artist_name,
                'featured' => (bool) $row->is_featured,
                'tags' => $this->decodeTags($row->tags),
                'catalog_position' => (int) $row->catalog_position,
                'brand' => $brandRow ? [
                    'id' => (int) $brandRow->id,
                    'public_id' => $brandRow->public_id,
                    'name' => $brandRow->name,
                    'slug' => $brandRow->slug,
                ] : null,
                'categories' => $categories,
                'seo' => [
                    'meta_title' => $defaultTranslation?->meta_title,
                    'meta_description' => $defaultTranslation?->meta_description,
                ],
                'sku' => $defaultVariant?->sku,
                'regular_price' => $defaultRegular,
                'sale_price' => $defaultSale,
                'currency' => $currency,
                'stock_status' => $defaultVariantInventory
                    ? (((string) $defaultVariantInventory->tracking_mode === 'tracked' && (int) $defaultVariantInventory->on_hand <= 0 && ! (bool) $defaultVariantInventory->allow_backorder) ? 'out_of_stock' : 'in_stock')
                    : null,
                'stock_quantity' => $defaultVariantInventory ? (int) $defaultVariantInventory->on_hand : null,
                'allow_backorder' => $defaultVariantInventory ? (bool) $defaultVariantInventory->allow_backorder : false,
                'shipping_policy' => $row->shipping_policy,
                'return_policy' => $row->return_policy,
                'translations' => (object) $translationMap,
                'variants' => $variantPayloads,
                'media' => $mediaPayloads,
                'version' => (int) $row->version,
                'published_at' => $row->published_at,
                'archived_at' => $row->archived_at,
                'archived' => $row->status === 'archived',
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        }

        return $payloads;
    }

    /** @param list<object> $translations */
    private function mediaPayload(object $item, array $translations = []): array
    {
        $translationMap = [];
        $altText = null;
        foreach ($translations as $translation) {
            $translationMap[$translation->locale] = [
                'alt_text' => $translation->alt_text,
                'title' => $translation->title,
                'caption' => $translation->caption,
            ];
            $altText ??= $translation->alt_text;
        }

        return [
            'id' => (string) $item->public_id,
            'role' => $item->role,
            'is_primary' => (bool) $item->is_primary,
            'position' => (int) $item->position,
            'variant_public_id' => $item->variant_public_id ?? null,
            'asset_public_id' => $item->asset_public_id ?? null,
            'url' => $item->disk === 'public' ? $this->mediaUrls->publicPath($item->path) : null,
            'mime_type' => $item->mime_type,
            'size_bytes' => $item->size_bytes !== null ? (int) $item->size_bytes : null,
            'width' => $item->width !== null ? (int) $item->width : null,
            'height' => $item->height !== null ? (int) $item->height : null,
            'alt_text' => $altText,
            'translations' => (object) $translationMap,
        ];
    }

    private function mediaPayloadByAssociation(int $productId, string $associationPublicId): ?array
    {
        $item = DB::table('store_product_media as pm')
            ->leftJoin('store_media_assets as asset', 'asset.id', '=', 'pm.media_asset_id')
            ->leftJoin('store_product_variants as variant', 'variant.id', '=', 'pm.variant_id')
            ->where('pm.product_id', $productId)
            ->where('pm.public_id', $associationPublicId)
            ->first([
                'pm.id', 'pm.product_id', 'pm.public_id', 'pm.role', 'pm.is_primary', 'pm.position', 'pm.visibility',
                'variant.public_id as variant_public_id', 'asset.public_id as asset_public_id', 'asset.disk',
                'asset.path', 'asset.original_filename', 'asset.mime_type', 'asset.size_bytes', 'asset.width', 'asset.height',
            ]);
        if ($item === null) {
            return null;
        }
        $translations = DB::table('store_product_media_translations')->where('product_media_id', $item->id)->orderBy('locale')->get()->all();

        return $this->mediaPayload($item, $translations);
    }

    private function findProduct(string $id): object
    {
        $query = DB::table('store_products as p');
        if (ctype_digit($id)) {
            $row = (clone $query)->where('p.id', (int) $id)->first();
        } else {
            $row = (clone $query)->where('p.public_id', $id)->first();
            if ($row === null) {
                $row = (clone $query)
                    ->whereExists(function ($translations) use ($id): void {
                        $translations->selectRaw('1')
                            ->from('store_product_translations as translation')
                            ->whereColumn('translation.product_id', 'p.id')
                            ->where('translation.slug', $id);
                    })
                    ->first();
            }
        }

        if ($row === null) {
            throw new ApiException('not_found', 'Product was not found.', 404);
        }

        return $row;
    }

    private function rejectArtwork(object $product): void
    {
        if ((string) $product->type_code === 'artwork'
            || DB::table('store_external_sellables')->where('product_id', $product->id)->exists()) {
            throw new ApiException('unsupported_product', 'Artwork or externally managed products are not supported by this API.', 422);
        }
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

    private function decimal(mixed $minor, ?string $currency = null): string
    {
        $currency = strtoupper(trim((string) ($currency ?: config('store.default_currency', 'JOD'))));
        try {
            $exponent = \Modules\Store\Domain\Shared\Money::exponent($currency);
        } catch (\Throwable) {
            $exponent = 3;
        }
        $digits = str_pad((string) max(0, (int) $minor), $exponent + 1, '0', STR_PAD_LEFT);

        return $exponent > 0
            ? substr($digits, 0, -$exponent).'.'.substr($digits, -$exponent)
            : $digits;
    }

    private function defaultLocale(): string
    {
        try {
            return app(PlatformLocale::class)->defaultCode();
        } catch (\Throwable) {
            return 'en';
        }
    }
}
