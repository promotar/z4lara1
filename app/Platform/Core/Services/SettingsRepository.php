<?php

namespace App\Platform\Core\Services;

use App\Platform\Core\Models\PlatformMediaMetadata;
use App\Platform\Core\Models\PlatformSetting;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use App\Platform\Core\Media\PlatformMedia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SettingsRepository
{
    private const MEDIA_LIBRARY_CACHE_KEY = 'admin:settings:media-library:inventory:v1';

    /** @var array<string, array<string, mixed>>|null */
    private ?array $allMemo = null;

    /** @var array<string, mixed>|null */
    private ?array $valuesMemo = null;

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        if ($this->allMemo !== null) {
            return $this->allMemo;
        }

        try {
            $settings = PlatformSetting::query()
                ->orderBy('group_key')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->groupBy('group_key');
        } catch (QueryException $exception) {
            if (! $this->isMissingSettingsTable($exception)) {
                throw $exception;
            }

            return $this->allMemo = $this->definitionPayloads();
        }

        return $this->allMemo = collect($this->groups())
            ->map(function (array $group, string $groupKey) use ($settings): array {
                $fields = $settings->get($groupKey, collect())
                    ->mapWithKeys(fn (PlatformSetting $setting): array => [
                        $setting->setting_key => $this->fieldPayload($setting),
                    ])
                    ->all();

                return [
                    'label' => $group['label'],
                    'description' => $group['description'],
                    'fields' => $fields,
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $removeFiles
     * @param  array<string, mixed>  $mediaSelections
     */
    public function update(
        array $input,
        array $files = [],
        array $removeFiles = [],
        array $mediaSelections = [],
        ?int $changedBy = null,
        string $source = 'admin.settings',
    ): void {
        $changed = false;
        $mediaInventoryChanged = false;

        PlatformSetting::query()
            ->orderBy('group_key')
            ->orderBy('sort_order')
            ->get()
            ->each(function (PlatformSetting $setting) use ($input, $files, $removeFiles, $mediaSelections, $changedBy, $source, &$changed, &$mediaInventoryChanged): void {
                $group = $setting->group_key;
                $key = $setting->setting_key;

                if ($setting->type === 'file') {
                    $file = $files[$group][$key] ?? null;
                    $remove = (bool) data_get($removeFiles, "{$group}.{$key}", false);

                    if ($remove) {
                        $this->deleteSettingFile($setting);
                        $mediaInventoryChanged = true;
                        $changed = $this->saveSettingValue($setting, null, $changedBy, $source) || $changed;

                        return;
                    }

                    $selectedMedia = trim((string) data_get($mediaSelections, "{$group}.{$key}", ''));

                    if ($selectedMedia !== '' && $this->isPublicSettingsFile($selectedMedia)) {
                        $changed = $this->saveSettingValue($setting, $selectedMedia, $changedBy, $source) || $changed;

                        return;
                    }

                    if ($file instanceof UploadedFile) {
                        $this->deleteSettingFile($setting);
                        $stored = PlatformMedia::store($file, 'settings');
                        $mediaInventoryChanged = true;
                        $changed = $this->saveSettingValue($setting, PlatformMedia::url($stored), $changedBy, $source) || $changed;
                    }

                    return;
                }

                $raw = data_get($input, "{$group}.{$key}", null);
                if (! data_has($input, "{$group}.{$key}")) {
                    return;
                }

                if ((bool) ($setting->sensitive_flag ?? false) && trim((string) $raw) === '') {
                    return;
                }

                $changed = $this->saveSettingValue($setting, $this->normalizeValue($setting, $raw), $changedBy, $source) || $changed;
            });

        if ($mediaInventoryChanged) {
            $this->forgetMediaLibraryCache();
        }

        if ($changed) {
            $this->forgetMemoizedValues();
        }
    }

    public function path(): string
    {
        return 'Database table: platform_settings';
    }

    /**
     * @return array<string, string>
     */
    public function values(): array
    {
        if ($this->valuesMemo !== null) {
            return $this->valuesMemo;
        }

        try {
            return $this->valuesMemo = PlatformSetting::query()
                ->get()
                ->mapWithKeys(fn (PlatformSetting $setting): array => [
                    $setting->group_key.'.'.$setting->setting_key => $this->settingValue($setting),
                ])
                ->all();
        } catch (QueryException $exception) {
            if (! $this->isMissingSettingsTable($exception)) {
                throw $exception;
            }

            return $this->valuesMemo = $this->defaultValues();
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function definitionPayloads(): array
    {
        return collect($this->groups())
            ->map(function (array $group, string $groupKey): array {
                $fields = collect($this->definitions()[$groupKey] ?? [])
                    ->mapWithKeys(fn (array $definition, string $key): array => [
                        $key => [
                            'label' => $definition['label'],
                            'type' => $definition['type'],
                            'value' => $definition['default'],
                            'has_custom_value' => false,
                            'default' => $definition['default'],
                            'options' => $definition['options'] ?? [],
                            'help_text' => $definition['help_text'] ?? null,
                            'is_public' => $definition['is_public'] ?? false,
                            'min_value' => $definition['min_value'] ?? null,
                            'max_value' => $definition['max_value'] ?? null,
                            'unit' => $definition['unit'] ?? null,
                        ],
                    ])
                    ->all();

                return [
                    'label' => $group['label'],
                    'description' => $group['description'],
                    'fields' => $fields,
                ];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultValues(): array
    {
        $values = [];

        foreach ($this->definitions() as $groupKey => $fields) {
            foreach ($fields as $key => $definition) {
                $values[$groupKey.'.'.$key] = $definition['default'];
            }
        }

        return $values;
    }

    private function isMissingSettingsTable(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'platform_settings')
            && (str_contains($message, 'no such table')
                || str_contains($message, 'base table or view not found')
                || str_contains($message, "doesn't exist"));
    }

    /**
     * @return array<int, array{url: string, name: string, modified_at: string}>
     */
    public function mediaLibrary(): array
    {
        $this->importLegacyMediaMetadata();
        $metadata = $this->mediaMetadata();

        return array_map(function (array $item) use ($metadata): array {
            $url = (string) $item['url'];

            return [
                'url' => $url,
                'name' => (string) $item['name'],
                'modified_at' => date('Y-m-d H:i:s', (int) $item['modified_ts']),
                'metadata' => $metadata[$url] ?? [
                    'alt_text' => '',
                    'title' => '',
                    'caption' => '',
                    'description' => '',
                ],
            ];
        }, $this->mediaLibraryInventory());
    }

    /**
     * Paginated/searchable media library payload for the settings modal.
     *
     * @return array{items: array<int, array{url: string, name: string, modified_at: string, metadata: array{alt_text: string, title: string, caption: string, description: string}}>, total: int, page: int, per_page: int, has_more: bool, next_page: int|null}
     */
    public function mediaLibraryPage(int $page = 1, int $perPage = 60, string $search = ''): array
    {
        $this->importLegacyMediaMetadata();

        $page = max(1, $page);
        $perPage = max(1, min(120, $perPage));
        $search = trim($search);
        $inventory = $this->mediaLibraryInventory();

        if ($search !== '') {
            $needle = function_exists('mb_strtolower')
                ? mb_strtolower($search, 'UTF-8')
                : strtolower($search);

            $inventory = array_values(array_filter($inventory, function (array $item) use ($needle): bool {
                $haystack = $item['name'].' '.$item['url'];
                $haystack = function_exists('mb_strtolower')
                    ? mb_strtolower($haystack, 'UTF-8')
                    : strtolower($haystack);

                return str_contains($haystack, $needle);
            }));
        }

        $total = count($inventory);
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($inventory, $offset, $perPage);
        $metadata = $this->mediaMetadataForUrls(array_column($slice, 'url'));

        $items = array_map(function (array $item) use ($metadata): array {
            $url = (string) $item['url'];

            return [
                'url' => $url,
                'name' => (string) $item['name'],
                'modified_at' => date('Y-m-d H:i:s', (int) $item['modified_ts']),
                'metadata' => $metadata[$url] ?? [
                    'alt_text' => '',
                    'title' => '',
                    'caption' => '',
                    'description' => '',
                ],
            ];
        }, $slice);

        $hasMore = $offset + count($items) < $total;

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'has_more' => $hasMore,
            'next_page' => $hasMore ? $page + 1 : null,
        ];
    }

    public function forgetMediaLibraryCache(): void
    {
        Cache::forget(self::MEDIA_LIBRARY_CACHE_KEY);
    }

    /**
     * Cached filesystem inventory (paths/urls and mtimes only). Building it once
     * avoids stat-ing ~20k files on every settings page request.
     *
     * @return array<int, array{url: string, name: string, modified_ts: int}>
     */
    private function mediaLibraryInventory(): array
    {
        return Cache::remember(self::MEDIA_LIBRARY_CACHE_KEY, now()->addMinutes(30), function (): array {
            $items = [];
            $directory = PlatformMedia::directory();
            $root = Storage::disk(PlatformMedia::DISK)->path($directory);
            $extensions = ['png', 'jpg', 'jpeg', 'webp', 'ico'];

            if (is_dir($root)) {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
                );

                /** @var \SplFileInfo $file */
                foreach ($iterator as $file) {
                    if (! $file->isFile()) {
                        continue;
                    }

                    if (! in_array(strtolower($file->getExtension()), $extensions, true)) {
                        continue;
                    }

                    $relative = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
                    if ($relative === '') {
                        continue;
                    }

                    $url = PlatformMedia::url($directory.'/'.$relative);
                    if (! is_string($url) || $url === '') {
                        continue;
                    }

                    $items[] = [
                        'url' => $url,
                        'name' => $file->getFilename(),
                        'modified_ts' => (int) $file->getMTime(),
                    ];
                }
            } else {
                foreach (PlatformMedia::files() as $path) {
                    if (preg_match('/\.(png|jpe?g|webp|ico)$/i', $path) !== 1) {
                        continue;
                    }

                    $url = PlatformMedia::url($path);
                    if (! is_string($url) || $url === '') {
                        continue;
                    }

                    $items[] = [
                        'url' => $url,
                        'name' => basename($path),
                        'modified_ts' => (int) Storage::disk(PlatformMedia::DISK)->lastModified($path),
                    ];
                }
            }

            usort($items, function (array $left, array $right): int {
                return [$right['modified_ts'], $right['url']] <=> [$left['modified_ts'], $left['url']];
            });

            return $items;
        });
    }

    /**
     * @param  array{alt_text?: string|null, title?: string|null, caption?: string|null, description?: string|null}  $metadata
     */
    public function updateMediaMetadata(string $url, array $metadata): void
    {
        if (! $this->isPublicSettingsFile($url)) {
            return;
        }

        if (! Schema::hasTable('platform_media_metadata')) {
            return;
        }

        PlatformMediaMetadata::query()->updateOrCreate(
            ['url' => $url],
            [
                'alt_text' => trim((string) ($metadata['alt_text'] ?? '')),
                'title' => trim((string) ($metadata['title'] ?? '')),
                'caption' => trim((string) ($metadata['caption'] ?? '')),
                'description' => trim((string) ($metadata['description'] ?? '')),
            ],
        );
    }

    /**
     * @return array<string, array{alt_text: string, title: string, caption: string, description: string}>
     */
    private function mediaMetadata(): array
    {
        if (! Schema::hasTable('platform_media_metadata')) {
            return [];
        }

        return PlatformMediaMetadata::query()
            ->get(['url', 'alt_text', 'title', 'caption', 'description'])
            ->mapWithKeys(fn (PlatformMediaMetadata $metadata): array => [
                $metadata->url => [
                    'alt_text' => $metadata->alt_text,
                    'title' => $metadata->title,
                    'caption' => $metadata->caption ?? '',
                    'description' => $metadata->description ?? '',
                ],
            ])
            ->all();
    }

    /**
     * @param  array<int, string>  $urls
     * @return array<string, array{alt_text: string, title: string, caption: string, description: string}>
     */
    private function mediaMetadataForUrls(array $urls): array
    {
        if ($urls === [] || ! Schema::hasTable('platform_media_metadata')) {
            return [];
        }

        return PlatformMediaMetadata::query()
            ->whereIn('url', array_values(array_unique($urls)))
            ->get(['url', 'alt_text', 'title', 'caption', 'description'])
            ->mapWithKeys(fn (PlatformMediaMetadata $metadata): array => [
                $metadata->url => [
                    'alt_text' => $metadata->alt_text,
                    'title' => $metadata->title,
                    'caption' => $metadata->caption ?? '',
                    'description' => $metadata->description ?? '',
                ],
            ])
            ->all();
    }

    private function importLegacyMediaMetadata(): void
    {
        if (! Schema::hasTable('platform_media_metadata')) {
            return;
        }

        $legacyPath = storage_path('app/platform/media-metadata.json');

        if (! File::exists($legacyPath) || PlatformMediaMetadata::query()->exists()) {
            return;
        }

        $decoded = json_decode(File::get($legacyPath), true);

        if (! is_array($decoded)) {
            return;
        }

        foreach ($decoded as $url => $metadata) {
            if (! is_string($url) || ! is_array($metadata) || ! $this->isPublicSettingsFile($url)) {
                continue;
            }

            PlatformMediaMetadata::query()->updateOrCreate(
                ['url' => $url],
                [
                    'alt_text' => trim((string) ($metadata['alt_text'] ?? '')),
                    'title' => trim((string) ($metadata['title'] ?? '')),
                    'caption' => trim((string) ($metadata['caption'] ?? '')),
                    'description' => trim((string) ($metadata['description'] ?? '')),
                ],
            );
        }
    }

    private function fieldPayload(PlatformSetting $setting): array
    {
        $isSensitive = (bool) ($setting->sensitive_flag ?? false);

        return [
            'label' => $setting->label,
            'type' => $setting->type,
            'value' => $isSensitive ? '' : $this->settingValue($setting),
            'has_custom_value' => $setting->value !== null,
            'has_secret_value' => $isSensitive && $setting->value !== null && $this->settingValue($setting) !== '',
            'default' => $setting->default_value,
            'options' => $this->resolvedOptions($setting),
            'help_text' => $setting->help_text,
            'is_public' => $setting->is_public,
            'min_value' => $setting->min_value ?? null,
            'max_value' => $setting->max_value ?? null,
            'unit' => $setting->unit ?? null,
        ];
    }

    private function settingValue(PlatformSetting $setting): mixed
    {
        $value = $setting->value ?? $setting->default_value;
        if (! (bool) ($setting->sensitive_flag ?? false) || ! is_string($value) || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            // Existing plaintext values remain readable and will be encrypted
            // the next time an administrator changes the sensitive setting.
            return $value;
        }
    }

    private function normalizeValue(PlatformSetting $setting, mixed $value): mixed
    {
        if ($setting->type === 'boolean') {
            return in_array((string) $value, ['1', 'true', 'on', 'yes'], true) || $value === true;
        }

        if (in_array($setting->type, ['select', 'radio'], true)) {
            $value = is_string($value) ? trim($value) : (string) $value;
            $options = $this->resolvedOptions($setting);

            return array_key_exists($value, $options) ? $value : $setting->default_value;
        }

        if ($setting->type === 'color') {
            $value = is_string($value) ? trim($value) : (string) $value;

            return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? strtolower($value) : $setting->default_value;
        }

        return is_string($value) ? trim($value) : (string) $value;
    }

    /**
     * @return array<string, string>
     */
    private function resolvedOptions(PlatformSetting $setting): array
    {
        if ($setting->setting_key === 'front_page') {
            return $this->frontPageOptions();
        }

        if ($setting->setting_key === 'default_user_role') {
            return $this->roleOptions();
        }

        return is_array($setting->options) ? $setting->options : [];
    }

    /**
     * @return array<string, string>
     */
    private function frontPageOptions(): array
    {
        $options = [
            'front.home' => 'Default storefront home',
        ];

        if (Route::has('pages.show')) {
            DB::table('platform_pages')
                ->where('content_type', 'page')
                ->orderBy('sort_order')
                ->orderBy('title')
                ->get(['title', 'slug', 'status'])
                ->each(function (object $page) use (&$options): void {
                    $status = $page->status === 'published' ? '' : ' (Draft)';
                    $options['platform-page:'.$page->slug] = 'Page: '.$page->title.$status;
                });
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function roleOptions(): array
    {
        $roles = DB::table('roles')
            ->orderBy('name')
            ->pluck('name', 'name')
            ->all();

        if ($roles !== []) {
            return $roles;
        }

        return [
            'user' => 'User',
            'customer' => 'Customer',
        ];
    }

    private function saveSettingValue(PlatformSetting $setting, mixed $value, ?int $changedBy, string $source): bool
    {
        $oldValue = $this->settingValue($setting);

        if ($oldValue === $value) {
            return false;
        }

        $storedValue = (bool) ($setting->sensitive_flag ?? false)
            ? Crypt::encryptString((string) $value)
            : $value;
        $setting->forceFill(['value' => $storedValue])->save();
        $this->recordSettingChange($setting, $oldValue, $value, $changedBy, $source);

        if ($setting->group_key === 'general' && $setting->setting_key === 'site_title') {
            $this->syncApplicationName((string) $value);
        }

        return true;
    }

    private function syncApplicationName(string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            return;
        }

        config(['app.name' => $name]);

        $this->writeEnvironmentValue(\App\Installation\RuntimeEnvironment::path(), 'APP_NAME', $name);

        $environment = base_path('.env');
        if (is_file($environment) && is_writable($environment)) {
            $this->writeEnvironmentValue($environment, 'APP_NAME', $name);
        }
    }

    private function writeEnvironmentValue(string $path, string $key, string $value): void
    {
        try {
            if (! is_dir(dirname($path))) {
                @mkdir(dirname($path), 0775, true);
            }

            $content = is_file($path) ? (string) file_get_contents($path) : '';
            $line = $key.'="'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '', ''], $value).'"';
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $content = preg_match($pattern, $content) === 1
                ? (string) preg_replace($pattern, $line, $content)
                : rtrim($content).PHP_EOL.$line.PHP_EOL;

            file_put_contents($path, ltrim($content), LOCK_EX);
        } catch (Throwable) {
            // Persisting the environment mirror must not block saving settings.
        }
    }

    private function recordSettingChange(PlatformSetting $setting, mixed $oldValue, mixed $newValue, ?int $changedBy, string $source): void
    {
        if (! Schema::hasTable('operation_logs')) {
            return;
        }

        $isSensitive = (bool) ($setting->sensitive_flag ?? false);
        $timestamp = now();

        DB::table('operation_logs')->insert([
            'operation_type' => 'platform.setting.update',
            'target_type' => 'platform-setting',
            'target_slug' => $setting->group_key.'.'.$setting->setting_key,
            'status' => 'success',
            'message' => 'Platform setting updated.',
            'context' => json_encode([
                'key' => $setting->group_key.'.'.$setting->setting_key,
                'old_value' => $isSensitive ? '[sensitive]' : $oldValue,
                'new_value' => $isSensitive ? '[sensitive]' : $newValue,
                'changed_by' => $changedBy,
                'timestamp' => $timestamp->toDateTimeString(),
                'source' => $source,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'started_at' => $timestamp,
            'finished_at' => $timestamp,
            'created_by' => $changedBy,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
    }

    public function forgetMemoizedValues(): void
    {
        $this->allMemo = null;
        $this->valuesMemo = null;
    }

    public function importLegacyJsonValues(): void
    {
        if (! Schema::hasTable('platform_settings')) {
            return;
        }

        $legacyPath = storage_path('app/platform/settings.json');

        if (! File::exists($legacyPath) || PlatformSetting::query()->whereNotNull('value')->exists()) {
            return;
        }

        $decoded = json_decode(File::get($legacyPath), true);

        if (! is_array($decoded) || $decoded === []) {
            return;
        }

        foreach ($decoded as $group => $fields) {
            if (! is_array($fields)) {
                continue;
            }

            foreach ($fields as $key => $value) {
                $setting = PlatformSetting::query()
                    ->where('group_key', $group)
                    ->where('setting_key', $key)
                    ->first();

                if ($setting) {
                    $setting->forceFill(['value' => $value])->save();
                }
            }
        }
    }

    private function deletePublicFile(string $url): void
    {
        if (! $this->isPublicSettingsFile($url)) {
            return;
        }

        $path = PlatformMedia::pathFromUrl($url);
        if ($path !== null) {
            Storage::disk('public')->delete($path);
        }
    }

    private function deleteSettingFile(PlatformSetting $setting): void
    {
        $value = (string) $setting->value;
        $default = (string) $setting->default_value;

        if ($value === '' || $value === $default) {
            return;
        }

        $this->deletePublicFile($value);
    }

    private function isPublicSettingsFile(string $url): bool
    {
        $path = PlatformMedia::pathFromUrl($url);

        return $path !== null
            && str_starts_with($path, PlatformMedia::ROOT.'/')
            && Storage::disk('public')->exists($path);
    }

    /**
     * @return array<string, array{label: string, description: string}>
     */
    private function groups(): array
    {
        return [
            'general' => [
                'label' => 'General Settings',
                'description' => '',
            ],
            'mail' => [
                'label' => 'Email & SMTP',
                'description' => 'Central outbound email configuration used by verification, password reset, notifications, and all platform mail.',
            ],
            'seo' => [
                'label' => 'SEO Settings',
                'description' => 'Default SEO metadata used by public pages when a page-specific value is not available.',
            ],
            'front_page' => [
                'label' => 'Front Page',
                'description' => 'Controls which page is used as the public landing page.',
            ],
            'theme' => [
                'label' => 'Theme Settings',
                'description' => 'Controls public theme colors for day and night mode.',
            ],
        ];
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function definitions(): array
    {
        return [
            'general' => [
                'site_title' => ['label' => 'Site Title', 'type' => 'text', 'default' => 'z4lava', 'sort_order' => 10, 'is_public' => true],
                'tagline' => ['label' => 'Tagline', 'type' => 'text', 'default' => '', 'sort_order' => 20, 'is_public' => true],
                'site_logo' => ['label' => 'Site Logo', 'type' => 'file', 'default' => null, 'sort_order' => 25, 'help_text' => 'Upload a PNG, JPG, or WEBP logo image. Recommended width: 240 pixels or larger.', 'is_public' => true],
                'site_icon' => ['label' => 'Site Icon', 'type' => 'file', 'default' => null, 'sort_order' => 30, 'help_text' => 'Upload a square PNG, JPG, WEBP, or ICO image. Recommended size: 512 x 512 pixels.', 'is_public' => true],
                'admin_email' => ['label' => 'Administration Email Address', 'type' => 'email', 'default' => 'admin@example.com', 'sort_order' => 60],
                'membership_enabled' => ['label' => 'Membership', 'type' => 'boolean', 'default' => true, 'sort_order' => 70, 'help_text' => 'Allow anyone to register.'],
                'email_verification_required' => ['label' => 'Require Email Verification', 'type' => 'boolean', 'default' => true, 'sort_order' => 80, 'help_text' => 'Require newly registered users to verify their email address before accessing verified areas.'],
                'default_user_role' => ['label' => 'New User Default Role', 'type' => 'select', 'default' => 'user', 'sort_order' => 90],
                'site_language' => ['label' => 'Site Language', 'type' => 'select', 'default' => 'en', 'sort_order' => 100, 'options' => ['en' => 'English', 'ar' => 'Arabic'], 'is_public' => true],
                'timezone' => ['label' => 'Timezone', 'type' => 'select', 'default' => 'Asia/Amman', 'sort_order' => 110, 'options' => ['Asia/Amman' => 'Asia/Amman', 'UTC' => 'UTC', 'Asia/Riyadh' => 'Asia/Riyadh', 'Europe/London' => 'Europe/London', 'America/New_York' => 'America/New_York']],
                'date_format' => ['label' => 'Date Format', 'type' => 'radio', 'default' => 'F j, Y', 'sort_order' => 120, 'options' => ['F j, Y' => 'June 23, 2026', 'Y-m-d' => '2026-06-23', 'm/d/Y' => '06/23/2026', 'd/m/Y' => '23/06/2026', 'd.m.Y' => '23.06.2026', 'custom' => 'Custom']],
                'custom_date_format' => ['label' => 'Custom Date Format', 'type' => 'text', 'default' => 'F j, Y', 'sort_order' => 130],
                'time_format' => ['label' => 'Time Format', 'type' => 'radio', 'default' => 'g:i a', 'sort_order' => 140, 'options' => ['g:i a' => '1:14 pm', 'g:i A' => '1:14 PM', 'H:i' => '13:14', 'custom' => 'Custom']],
                'custom_time_format' => ['label' => 'Custom Time Format', 'type' => 'text', 'default' => 'g:i a', 'sort_order' => 150],
                'week_starts_on' => ['label' => 'Week Starts On', 'type' => 'select', 'default' => 'monday', 'sort_order' => 160, 'options' => ['saturday' => 'Saturday', 'sunday' => 'Sunday', 'monday' => 'Monday']],
            ],
            'mail' => [
                'smtp_enabled' => ['label' => 'Enable SMTP', 'type' => 'boolean', 'default' => (string) env('MAIL_MAILER', 'log') === 'smtp', 'sort_order' => 10, 'help_text' => 'When disabled, outgoing messages are written to the application log and no SMTP connection is made.'],
                'smtp_host' => ['label' => 'SMTP Host', 'type' => 'text', 'default' => (string) env('MAIL_HOST', ''), 'sort_order' => 20],
                'smtp_port' => ['label' => 'SMTP Port', 'type' => 'number', 'default' => (int) env('MAIL_PORT', 587), 'sort_order' => 30],
                'smtp_encryption' => ['label' => 'Encryption', 'type' => 'select', 'default' => 'tls', 'sort_order' => 40, 'options' => ['tls' => 'STARTTLS / Automatic', 'smtps' => 'Implicit TLS', 'none' => 'None']],
                'smtp_username' => ['label' => 'SMTP Username', 'type' => 'text', 'default' => (string) env('MAIL_USERNAME', ''), 'sort_order' => 50],
                'smtp_password' => ['label' => 'SMTP Password', 'type' => 'password', 'default' => '', 'sort_order' => 60, 'sensitive_flag' => true, 'cache_enabled' => false, 'help_text' => 'Stored encrypted. Leave blank to keep the current password.'],
                'smtp_timeout' => ['label' => 'Connection Timeout', 'type' => 'number', 'default' => 30, 'sort_order' => 70, 'min_value' => 1, 'max_value' => 300, 'unit' => 'seconds'],
                'from_address' => ['label' => 'From Email Address', 'type' => 'email', 'default' => (string) env('MAIL_FROM_ADDRESS', ''), 'sort_order' => 80],
                'from_name' => ['label' => 'From Name', 'type' => 'text', 'default' => '', 'sort_order' => 90],
            ],
            'seo' => [
                'seo_title' => ['label' => 'Default SEO Title', 'type' => 'text', 'default' => '', 'sort_order' => 10, 'is_public' => true],
                'seo_description' => ['label' => 'Default Meta Description', 'type' => 'textarea', 'default' => '', 'sort_order' => 20, 'is_public' => true],
                'seo_keywords' => ['label' => 'Default Meta Keywords', 'type' => 'text', 'default' => '', 'sort_order' => 30, 'is_public' => true],
                'robots_index' => ['label' => 'Allow Search Engines To Index', 'type' => 'boolean', 'default' => true, 'sort_order' => 40, 'is_public' => true],
                'robots_follow' => ['label' => 'Allow Search Engines To Follow Links', 'type' => 'boolean', 'default' => true, 'sort_order' => 50, 'is_public' => true],
                'open_graph_title' => ['label' => 'Open Graph Title', 'type' => 'text', 'default' => '', 'sort_order' => 60, 'is_public' => true],
                'open_graph_description' => ['label' => 'Open Graph Description', 'type' => 'textarea', 'default' => '', 'sort_order' => 70, 'is_public' => true],
                'open_graph_image' => ['label' => 'Open Graph Image', 'type' => 'file', 'default' => null, 'sort_order' => 80, 'help_text' => 'Recommended image size: 1200 x 630 pixels.', 'is_public' => true],
            ],
            'front_page' => [
                'front_page_mode' => ['label' => 'Homepage Displays', 'type' => 'radio', 'default' => 'default', 'sort_order' => 10, 'options' => ['default' => 'Default application home', 'static' => 'A selected page'], 'is_public' => true],
                'front_page' => ['label' => 'Front Page', 'type' => 'select', 'default' => 'front.home', 'sort_order' => 20, 'help_text' => 'Published platform pages appear here automatically.', 'is_public' => true],
            ],
            'theme' => [
                'light_background' => ['label' => 'Light Background', 'type' => 'color', 'default' => '#ffffff', 'sort_order' => 10, 'is_public' => true],
                'light_surface' => ['label' => 'Light Surface', 'type' => 'color', 'default' => '#ffffff', 'sort_order' => 20, 'is_public' => true],
                'light_text' => ['label' => 'Light Text', 'type' => 'color', 'default' => '#111827', 'sort_order' => 30, 'is_public' => true],
                'light_muted_text' => ['label' => 'Light Muted Text', 'type' => 'color', 'default' => '#4b5563', 'sort_order' => 40, 'is_public' => true],
                'dark_background' => ['label' => 'Dark Background', 'type' => 'color', 'default' => '#0f172a', 'sort_order' => 50, 'is_public' => true],
                'dark_surface' => ['label' => 'Dark Surface', 'type' => 'color', 'default' => '#111827', 'sort_order' => 60, 'is_public' => true],
                'dark_text' => ['label' => 'Dark Text', 'type' => 'color', 'default' => '#f9fafb', 'sort_order' => 70, 'is_public' => true],
                'dark_muted_text' => ['label' => 'Dark Muted Text', 'type' => 'color', 'default' => '#cbd5e1', 'sort_order' => 80, 'is_public' => true],
                'accent_color' => ['label' => 'Accent Color', 'type' => 'color', 'default' => '#df0000', 'sort_order' => 90, 'is_public' => true],
            ],
        ];
    }
}
