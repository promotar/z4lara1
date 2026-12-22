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
use Modules\Store\Application\Catalog\BrandCatalogService;
use Modules\Store\Application\Catalog\Brands\BrandDisplayOrderService;
use Modules\Store\Application\Media\StoreMediaUrl;
use Modules\Store\Domain\Shared\ActorContext;
use RuntimeException;

final class BrandsResource extends AbstractContentApiResource
{
    public function __construct(
        Settings $settings,
        private readonly UploadGuard $uploads,
        private readonly StoreMediaUrl $mediaUrls,
        private readonly BrandCatalogService $brands,
        private readonly BrandDisplayOrderService $displayOrder,
    ) {
        parent::__construct($settings);
    }

    public function key(): string
    {
        return 'brands';
    }

    public function label(): string
    {
        return 'Store brands';
    }

    public function description(): string
    {
        return 'Create, edit, reorder and archive Store brands, including logos and product associations.';
    }

    public function actions(): array
    {
        return ['read', 'write'];
    }

    public function index(Request $request): ApiResult
    {
        $filters = Validator::make($request->query(), [
            'status' => ['nullable', 'in:active,hidden,archived'],
            'include_archived' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'sort' => ['nullable', 'in:id,created_at,updated_at,position,name'],
            'order' => ['nullable', 'in:asc,desc'],
        ])->validate();

        $query = DB::table('store_brands');
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        } elseif (empty($filters['include_archived'])) {
            $query->where('status', '!=', 'archived');
        }
        if (! empty($filters['search'])) {
            $search = '%'.trim((string) $filters['search']).'%';
            $query->where(function ($inner) use ($search): void {
                $inner->where('name', 'like', $search)
                    ->orWhere('slug', 'like', $search)
                    ->orWhere('public_id', 'like', $search);
            });
        }

        $sortMap = [
            'id' => 'id',
            'created_at' => 'created_at',
            'updated_at' => 'updated_at',
            'position' => 'position',
            'name' => 'name',
        ];
        $sort = $sortMap[(string) ($filters['sort'] ?? 'position')] ?? 'position';
        $order = strtolower((string) ($filters['order'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $query->orderBy($sort, $order)->orderBy('id');

        $paginator = $query->paginate((int) ($filters['per_page'] ?? 20), ['*'], 'page', (int) ($filters['page'] ?? 1));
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
        $brand = $this->findBrand($id);

        return ApiResult::ok($this->payloadsFor([$brand])[0]);
    }

    public function store(Request $request): ApiResult
    {
        $data = Validator::make($request->all(), $this->rules(true))->validate();
        $actor = $this->actor($request);
        $name = $this->requiredPlain($data['name'] ?? null, 'name', 255);
        $slug = $this->resolveSlug(
            (string) ($data['slug'] ?? ''),
            $name,
            null,
            array_key_exists('slug', $data) && trim((string) $data['slug']) !== '',
        );
        $logo = $this->prepareLogo($request);

        $payload = [
            'name' => $name,
            'slug' => $slug,
            'description' => ContentSanitizer::plain($data['description'] ?? null, 5000),
            'status' => (string) ($data['status'] ?? 'active'),
            'position' => max(0, (int) ($data['position'] ?? 0)),
        ];
        $displayPosition = isset($data['display_position']) ? (int) $data['display_position'] : null;

        try {
            $publicId = $this->brands->create($payload, $logo instanceof UploadedFile ? $logo : null, $actor);
            if ($displayPosition !== null) {
                $this->displayOrder->move($publicId, $displayPosition);
            }
        } catch (RuntimeException $exception) {
            $this->mapServiceException($exception);
        }

        $brand = $this->findBrand($publicId);
        event('seo.content.saved', [$request, 'store_brand', (int) $brand->id, $this->defaultLocale()]);

        return ApiResult::created($this->payloadsFor([$brand])[0]);
    }

    public function update(Request $request, string $id): ApiResult
    {
        $brand = $this->findBrand($id);
        if ($request->filled('version') && (int) $request->input('version') !== (int) $brand->version) {
            throw new ApiException('version_conflict', 'Brand version is stale.', 409, [
                'expected_version' => (int) $request->input('version'),
                'current_version' => (int) $brand->version,
            ]);
        }

        $data = Validator::make($request->all(), $this->rules(false))->validate();
        $all = $request->all();
        $actor = $this->actor($request);

        $status = array_key_exists('status', $all) ? (string) $data['status'] : (string) $brand->status;
        if ($brand->status === 'archived' && ! array_key_exists('status', $all)) {
            throw new ApiException('brand_archived', 'Restore the archived brand before editing it, or send status=active.', 409);
        }
        $name = array_key_exists('name', $all)
            ? $this->requiredPlain($data['name'] ?? null, 'name', 255)
            : (string) $brand->name;
        $slugProvided = array_key_exists('slug', $all) && trim((string) $all['slug']) !== '';
        $slug = $this->resolveSlug(
            (string) ($data['slug'] ?? ''),
            $name,
            (string) $brand->public_id,
            $slugProvided,
            (string) $brand->slug,
        );
        $description = array_key_exists('description', $all)
            ? ContentSanitizer::plain($data['description'] ?? null, 5000)
            : ($brand->description !== null ? (string) $brand->description : null);
        $position = array_key_exists('position', $all) ? max(0, (int) $data['position']) : (int) $brand->position;
        $logo = $this->prepareLogo($request);
        $removeLogo = ! ($logo instanceof UploadedFile) && $request->boolean('remove_logo');
        $displayPosition = isset($data['display_position']) ? (int) $data['display_position'] : null;

        try {
            $this->brands->update(
                (string) $brand->public_id,
                [
                    'version' => (int) $brand->version,
                    'name' => $name,
                    'slug' => $slug,
                    'description' => $description,
                    'status' => $status,
                    'position' => $position,
                ],
                $logo instanceof UploadedFile ? $logo : null,
                $removeLogo,
                $actor,
            );
            if ($displayPosition !== null) {
                $this->displayOrder->move((string) $brand->public_id, $displayPosition);
            }
        } catch (RuntimeException $exception) {
            $this->mapServiceException($exception);
        }

        $fresh = $this->findBrand((string) $brand->public_id);
        event('seo.content.saved', [$request, 'store_brand', (int) $fresh->id, $this->defaultLocale()]);

        return ApiResult::ok($this->payloadsFor([$fresh])[0]);
    }

    public function destroy(Request $request, string $id): ApiResult
    {
        $brand = $this->findBrand($id);
        if ($brand->status !== 'archived') {
            try {
                $this->brands->archive((string) $brand->public_id, (int) $brand->version, $this->actor($request));
            } catch (RuntimeException $exception) {
                $this->mapServiceException($exception);
            }
        }
        $fresh = $this->findBrand((string) $brand->public_id);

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
        $brand = $this->findBrand($id);
        if ($brand->status !== 'archived') {
            throw new ApiException('brand_not_archived', 'Only an archived brand can be restored.', 409);
        }
        try {
            $this->brands->update(
                (string) $brand->public_id,
                [
                    'version' => (int) $brand->version,
                    'name' => (string) $brand->name,
                    'slug' => (string) $brand->slug,
                    'description' => $brand->description !== null ? (string) $brand->description : null,
                    'status' => 'active',
                    'position' => (int) $brand->position,
                ],
                null,
                false,
                $this->actor($request),
            );
        } catch (RuntimeException $exception) {
            $this->mapServiceException($exception);
        }
        $fresh = $this->findBrand((string) $brand->public_id);
        event('seo.content.saved', [$request, 'store_brand', (int) $fresh->id, $this->defaultLocale()]);

        return ApiResult::ok($this->payloadsFor([$fresh])[0]);
    }

    /** @return array<string, mixed> */
    private function rules(bool $creating): array
    {
        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['nullable', 'in:active,hidden'],
            'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'display_position' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'logo' => ['nullable', 'file'],
            'remove_logo' => ['nullable', 'boolean'],
            'version' => ['nullable', 'integer', 'min:1'],
        ];
    }

    private function prepareLogo(Request $request): ?UploadedFile
    {
        $file = $request->file('logo');
        if ($file === null) {
            return null;
        }
        if (! $file instanceof UploadedFile) {
            throw new ApiException('validation_failed', 'The logo field must be a single image file.', 422);
        }
        $meta = $this->uploads->validate($file, 'product_image');
        if ($meta['size_bytes'] > 5120 * 1024) {
            throw new ApiException('payload_too_large', 'Brand logos must not exceed 5120 KB.', 413);
        }

        return $file;
    }

    private function resolveSlug(
        string $input,
        string $name,
        ?string $ignorePublicId,
        bool $provided,
        ?string $existingSlug = null,
    ): string {
        if (! $provided && $existingSlug !== null && $existingSlug !== '') {
            return $existingSlug;
        }

        $source = $provided ? $input : $name;
        $slug = $this->normalizeSlug($source, $provided);
        if ($provided && $this->slugExists($slug, $ignorePublicId)) {
            throw new ApiException('validation_failed', 'This brand slug is already used.', 422, [
                'slug' => ['This brand slug is already used.'],
            ]);
        }
        if (! $provided) {
            $base = $slug;
            $i = 2;
            while ($this->slugExists($slug, $ignorePublicId)) {
                $slug = $base.'-'.$i;
                $i++;
            }
        }

        return $slug;
    }

    private function normalizeSlug(string $value, bool $strict): string
    {
        $slug = strtolower(trim($value));
        $slug = preg_replace('/[\s_]+/', '-', $slug) ?? $slug;
        if ($strict) {
            $slug = preg_replace('/-+/', '-', $slug) ?? $slug;
            $slug = trim($slug, '-');
            if (preg_match('/^[a-z0-9][a-z0-9-]{0,254}$/', $slug) !== 1) {
                throw new ApiException('validation_failed', 'Brand slug must use lowercase letters, numbers and hyphens.', 422, [
                    'slug' => ['Brand slug must use lowercase letters, numbers and hyphens.'],
                ]);
            }

            return $slug;
        }

        $slug = preg_replace('/[^a-z0-9-]+/', '', $slug) ?? $slug;
        $slug = trim(preg_replace('/-+/', '-', $slug) ?? $slug, '-');
        if ($slug === '') {
            $slug = 'brand-'.Str::lower(Str::random(8));
        }

        return mb_substr($slug, 0, 255);
    }

    private function slugExists(string $slug, ?string $ignorePublicId): bool
    {
        return DB::table('store_brands')
            ->where('slug', $slug)
            ->when($ignorePublicId !== null, fn ($q) => $q->where('public_id', '!=', $ignorePublicId))
            ->exists();
    }

    /** @return list<array<string, mixed>> */
    private function payloadsFor(array $brands): array
    {
        if ($brands === []) {
            return [];
        }
        $ids = array_map(static fn ($row): int => (int) $row->id, $brands);
        $counts = DB::table('store_products')
            ->whereIn('brand_id', $ids)
            ->groupBy('brand_id')
            ->selectRaw('brand_id, COUNT(*) as total')
            ->pluck('total', 'brand_id');

        $payloads = [];
        foreach ($brands as $row) {
            $payloads[] = [
                'id' => (int) $row->id,
                'public_id' => (string) $row->public_id,
                'name' => (string) $row->name,
                'slug' => (string) $row->slug,
                'description' => $row->description,
                'logo_url' => $this->mediaUrls->publicPath($row->logo_path),
                'status' => (string) $row->status,
                'position' => (int) $row->position,
                'products_count' => (int) ($counts[$row->id] ?? 0),
                'version' => (int) $row->version,
                'archived_at' => $row->archived_at,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ];
        }

        return $payloads;
    }

    private function findBrand(string $id): object
    {
        $query = DB::table('store_brands');
        if (ctype_digit($id)) {
            $row = (clone $query)->where('id', (int) $id)->first();
        } else {
            $row = (clone $query)->where('public_id', $id)->first();
            if ($row === null) {
                $row = (clone $query)->where('slug', $id)->first();
            }
        }
        if ($row === null) {
            throw new ApiException('not_found', 'Brand was not found.', 404);
        }

        return $row;
    }

    private function mapServiceException(RuntimeException $exception): never
    {
        $message = $exception->getMessage();
        if (stripos($message, 'not found') !== false) {
            throw new ApiException('not_found', 'Brand was not found.', 404);
        }
        if (stripos($message, 'stale') !== false) {
            throw new ApiException('version_conflict', $message, 409);
        }

        throw new ApiException('validation_failed', $message, 422);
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
}
