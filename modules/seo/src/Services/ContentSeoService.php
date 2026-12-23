<?php

namespace Modules\Seo\Services;

use App\Platform\Core\Localization\PlatformLocale;
use App\Platform\Core\Seo\LocaleUrlStrategy;
use Illuminate\Http\Request;
use Modules\Seo\Models\SeoMeta;
use Throwable;

/**
 * Central storage for per-content SEO metadata.
 *
 * Records are addressed by content type + content ID + locale and stored in
 * seo_meta. Content types are discovered dynamically from active plugins.
 */
final class ContentSeoService
{
    /** @var array<string, SeoMeta|null> */
    private array $rowCache = [];

    /** @var array<string, bool> */
    private array $noindexCache = [];

    public function __construct(
        private readonly SeoSiteResolver $sites,
        private readonly SeoContentTypeRegistry $types,
        private readonly PlatformLocale $platformLocale,
    ) {
    }

    /**
     * @return array{title:string,description:string,focus_keyword:string,robots:string,canonical:string,og_title:string,og_description:string,og_image:string,twitter_card:string,og_type:string,schema_json:array<int|string,mixed>|null,robots_index:?bool,robots_follow:?bool}
     */
    public function custom(string $type, ?int $id, ?string $locale = null): array
    {
        return $this->override($type, $id, $locale);
    }

    /**
     * @return array{title:string,description:string,focus_keyword:string,robots:string,canonical:string,og_title:string,og_description:string,og_image:string,twitter_card:string,og_type:string,schema_json:array<int|string,mixed>|null,robots_index:?bool,robots_follow:?bool}
     */
    public function override(string $type, ?int $id, ?string $locale = null): array
    {
        $empty = [
            'title' => '',
            'description' => '',
            'focus_keyword' => '',
            'robots' => '',
            'canonical' => '',
            'og_title' => '',
            'og_description' => '',
            'og_image' => '',
            'twitter_card' => '',
            'og_type' => '',
            'schema_json' => null,
            'robots_index' => null,
            'robots_follow' => null,
        ];

        if ($id === null || $id <= 0 || ! $this->types->has($type)) {
            return $empty;
        }

        $row = $this->row($type, $id, $this->locale($locale));

        if ($row === null) {
            return $empty;
        }

        [$robotsValue, $robotsIndex, $robotsFollow] = $this->parseRobots($row->robots);

        return [
            'title' => trim((string) ($row->title ?? '')),
            'description' => trim((string) ($row->description ?? '')),
            'focus_keyword' => trim((string) ($row->focus_keyword ?? '')),
            'robots' => $robotsValue,
            'canonical' => trim((string) ($row->canonical ?? '')),
            'og_title' => trim((string) ($row->og_title ?? '')),
            'og_description' => trim((string) ($row->og_description ?? '')),
            'og_image' => trim((string) ($row->og_image ?? '')),
            'twitter_card' => trim((string) ($row->twitter_card ?? '')),
            'og_type' => trim((string) ($row->og_type ?? '')),
            'schema_json' => is_array($row->schema_json) && $row->schema_json !== [] ? $row->schema_json : null,
            'robots_index' => $robotsIndex,
            'robots_follow' => $robotsFollow,
        ];
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public function build(string $type, ?int $id, array $content, SeoDefaults $defaults, ?string $locale = null): array
    {
        $locale = $this->locale($locale);
        $siteId = $this->sites->id();
        $settings = $defaults->forSite($siteId);
        $custom = $this->override($type, $id, $locale);

        $siteName = trim((string) ($settings['site_name'] ?? ''));
        $contentTitle = trim((string) ($content['title'] ?? ''));
        $contentDescription = trim((string) ($content['description'] ?? ''));
        $contentUrl = trim((string) ($content['url'] ?? ''));

        if ($contentUrl !== '' && $locale !== $this->defaultLocale()) {
            try {
                $contentUrl = app(LocaleUrlStrategy::class)->withLocale($contentUrl, $locale);
            } catch (Throwable) {
                // Keep the supplied URL when a locale strategy is unavailable.
            }
        }

        $contentImage = trim((string) ($content['image'] ?? ''));
        $defaultDescription = trim((string) ($settings['default_description'] ?? ''));
        $defaultImage = trim((string) ($settings['social_image'] ?? $settings['default_og_image'] ?? ''));
        $titleTemplate = trim((string) ($settings['title_template'] ?? '{title} | {site_name}'));
        $descriptionTemplate = trim((string) ($settings['description_template'] ?? '{excerpt}'));

        $effectiveTitle = $custom['title'];
        if ($effectiveTitle === '') {
            $effectiveTitle = $this->titleFromTemplate($contentTitle, $siteName, $titleTemplate);
        }

        $effectiveDescription = $custom['description'] ?: $contentDescription ?: $defaultDescription;
        if ($effectiveDescription !== '' && $descriptionTemplate !== '' && str_contains($descriptionTemplate, '{excerpt}')) {
            $effectiveDescription = trim(str_replace('{excerpt}', $effectiveDescription, $descriptionTemplate));
        }
        $effectiveCanonical = $custom['canonical'] ?: $contentUrl;
        $effectiveImage = $custom['og_image'] ?: $contentImage ?: $defaultImage;
        $effectiveRobots = $custom['robots'] ?: (string) ($settings['robots_behavior'] ?? 'index_follow');

        return [
            'contentType' => $type,
            'contentId' => $id,
            'locale' => $locale,
            'custom' => $custom,
            'preview' => [
                'contentTitle' => $contentTitle,
                'contentDescription' => $contentDescription,
                'contentUrl' => $contentUrl,
                'contentImage' => $contentImage,
                'siteName' => $siteName,
                'titleTemplate' => $titleTemplate,
                'defaultDescription' => $defaultDescription,
                'defaultImage' => $defaultImage,
                'robotsDefault' => $effectiveRobots,
                'effectiveTitle' => $effectiveTitle,
                'effectiveDescription' => $effectiveDescription,
                'effectiveCanonical' => $effectiveCanonical,
                'effectiveImage' => $effectiveImage,
            ],
        ];
    }

    /**
     * Save metadata submitted by a plugin form or the unified meta box.
     */
    public function save(Request $request, string $type, ?int $id, ?string $locale = null): void
    {
        if ($id === null || $id <= 0 || ! $this->types->has($type)) {
            return;
        }

        if (! $request->has('seo_meta') && ! $request->has('seo_title') && ! $request->has('seo_meta_title')) {
            return;
        }

        $locale = $this->locale($locale ?? $request->input('locale'));
        $input = $request->input('seo_meta');

        if (! is_array($input)) {
            $input = [
                'title' => $request->input('seo_title', $request->input('seo_meta_title')),
                'description' => $request->input('seo_description', $request->input('seo_meta_description')),
                'focus_keyword' => $request->input('focus_keyword', $request->input('seo_meta_focus_keyword')),
                'canonical' => $request->input('canonical_url', $request->input('seo_meta_canonical')),
                'robots' => $request->input('seo_robots', $request->input('seo_meta_robots')),
                'robots_index' => $request->input('seo_robots_index', $request->input('seo_meta_robots_index')),
                'robots_follow' => $request->input('seo_robots_follow', $request->input('seo_meta_robots_follow')),
                'og_title' => $request->input('seo_og_title', $request->input('seo_meta_og_title')),
                'og_description' => $request->input('seo_og_description', $request->input('seo_meta_og_description')),
                'og_image' => $request->input('seo_og_image', $request->input('seo_meta_og_image')),
                'twitter_card' => $request->input('seo_twitter_card', $request->input('seo_meta_twitter_card')),
                'og_type' => $request->input('seo_og_type', $request->input('seo_meta_og_type')),
                'schema_json' => $request->input('seo_schema_json', $request->input('seo_meta_schema_json')),
            ];
        }

        $robots = $this->composeRobots($input);
        $schema = $input['schema_json'] ?? null;

        if (is_string($schema)) {
            $trimmed = trim($schema);

            if ($trimmed === '') {
                $schema = null;
            } else {
                $decoded = json_decode($trimmed, true);
                $schema = is_array($decoded) ? $decoded : null;
            }
        } elseif (! is_array($schema)) {
            $schema = null;
        }

        $values = [
            'title' => $this->trimOrNull($input['title'] ?? null),
            'description' => $this->trimOrNull($input['description'] ?? null),
            'focus_keyword' => $this->trimOrNull($input['focus_keyword'] ?? null),
            'canonical' => $this->trimOrNull($input['canonical'] ?? null),
            'robots' => $robots !== '' ? $robots : null,
            'og_title' => $this->trimOrNull($input['og_title'] ?? null),
            'og_description' => $this->trimOrNull($input['og_description'] ?? null),
            'og_image' => $this->trimOrNull($input['og_image'] ?? null),
            'twitter_card' => $this->trimOrNull($input['twitter_card'] ?? null),
            'og_type' => $this->trimOrNull($input['og_type'] ?? null),
            'schema_json' => $schema,
        ];

        try {
            $this->saveRow($type, $id, $locale, $values);
            $this->forget($type, $id);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function isNoindex(string $type, ?int $id, ?string $locale = null): bool
    {
        if ($id === null || ! $this->types->has($type)) {
            return false;
        }

        $locale = $this->locale($locale);
        $cacheKey = $type.':'.$id.':'.$locale;

        if (array_key_exists($cacheKey, $this->noindexCache)) {
            return $this->noindexCache[$cacheKey];
        }

        $row = $this->row($type, $id, $locale);
        [, $index] = $this->parseRobots($row?->robots);

        return $this->noindexCache[$cacheKey] = $index === false;
    }

    /**
     * Compatibility helper used by audit/legacy code.
     *
     * @return array{title:string,description:string,focus_keyword:string,robots:string,canonical:string}
     */
    public function legacyFields(string $type, ?int $id, ?string $locale = null): array
    {
        $meta = $this->override($type, $id, $locale);

        return [
            'title' => $meta['title'],
            'description' => $meta['description'],
            'focus_keyword' => $meta['focus_keyword'],
            'robots' => $meta['robots'],
            'canonical' => $meta['canonical'],
        ];
    }

    private function titleFromTemplate(string $contentTitle, string $siteName, string $template): string
    {
        $title = $contentTitle !== '' ? $contentTitle : $siteName;

        if ($title === '' || $template === '') {
            return $title;
        }

        if ($siteName !== '' && str_contains($title, $siteName)) {
            return $title;
        }

        return trim(str_replace(['{title}', '{site_name}'], [$title, $siteName], $template));
    }

    private function row(string $type, int $id, string $locale): ?SeoMeta
    {
        if (! $this->types->has($type)) {
            return null;
        }

        $key = $type.':'.$id.':'.$locale;

        if (! array_key_exists($key, $this->rowCache)) {
            $row = $this->queryRow($type, $id, $locale);

            if ($row === null && $this->isDefaultLocale($locale)) {
                $row = $this->queryRow($type, $id, '');
            }

            $this->rowCache[$key] = $row;
        }

        return $this->rowCache[$key];
    }

    private function queryRow(string $type, int $id, string $locale): ?SeoMeta
    {
        $module = (string) ($this->types->moduleFor($type) ?? '');

        return SeoMeta::query()
            ->where('site_id', $this->sites->id())
            ->where('seoable_type', $type)
            ->where('seoable_id', $id)
            ->where('locale', $locale)
            ->when($module !== '', fn ($query) => $query->where('module_slug', $module))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function saveRow(string $type, int $id, string $locale, array $values): void
    {
        $module = (string) ($this->types->moduleFor($type) ?? '');
        $rows = SeoMeta::query()
            ->where('site_id', $this->sites->id())
            ->where('seoable_type', $type)
            ->where('seoable_id', $id)
            ->whereIn('locale', $this->isDefaultLocale($locale) ? [$locale, ''] : [$locale])
            ->get();

        if ($this->isEmpty($values)) {
            $rows->each->delete();

            return;
        }

        $row = $rows->firstWhere('locale', $locale) ?? $rows->first();

        if ($row === null) {
            $row = new SeoMeta([
                'site_id' => $this->sites->id(),
                'module_slug' => $module,
                'seoable_type' => $type,
                'seoable_id' => $id,
                'locale' => $locale,
            ]);
        } else {
            $row->locale = $locale;

            if ($module !== '') {
                $row->module_slug = $module;
            }
        }

        $row->fill($values)->save();
        $rows->where('id', '!=', $row->id)->each->delete();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function composeRobots(array $input): string
    {
        $index = $input['robots_index'] ?? null;
        $follow = $input['robots_follow'] ?? null;
        $raw = $input['robots'] ?? null;

        if (is_string($raw) && trim($raw) !== '') {
            $raw = strtolower(trim($raw));

            if (str_contains($raw, ',')) {
                return $raw;
            }

            if ($raw === 'noindex') {
                $index = false;
            } elseif ($raw === 'index') {
                $index = true;
            } else {
                $raw = '';
            }
        }

        if ($index === null && $follow === null) {
            return '';
        }

        $indexPart = $this->toBool($index, true) ? 'index' : 'noindex';
        $followPart = $this->toBool($follow, true) ? 'follow' : 'nofollow';

        return $indexPart.','.$followPart;
    }

    /**
     * @return array{0:string,1:?bool,2:?bool}
     */
    private function parseRobots(mixed $value): array
    {
        $raw = strtolower(trim((string) ($value ?? '')));

        if ($raw === '') {
            return ['', null, null];
        }

        $index = null;
        $follow = null;

        if (str_contains($raw, 'noindex')) {
            $index = false;
        } elseif (str_contains($raw, 'index')) {
            $index = true;
        }

        if (str_contains($raw, 'nofollow')) {
            $follow = false;
        } elseif (str_contains($raw, 'follow')) {
            $follow = true;
        }

        return [$raw, $index, $follow];
    }

    private function toBool(mixed $value, bool $default): bool
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower((string) $value), ['1', 'true', 'on', 'yes', 'index', 'follow'], true);
    }

    private function locale(?string $locale): string
    {
        $locale = strtolower(trim((string) ($locale ?? '')));

        return $locale !== '' ? $locale : $this->defaultLocale();
    }

    private function defaultLocale(): string
    {
        try {
            $default = strtolower(trim((string) $this->platformLocale->defaultCode()));
        } catch (\Throwable) {
            $default = '';
        }

        return $default !== '' ? $default : strtolower(PlatformLocale::DEFAULT);
    }

    private function isDefaultLocale(string $locale): bool
    {
        return $locale === $this->defaultLocale();
    }

    private function trimOrNull(mixed $value): ?string
    {
        $value = trim((string) ($value ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function isEmpty(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                return false;
            }
        }

        return true;
    }

    private function forget(string $type, int $id): void
    {
        $prefix = $type.':'.$id.':';

        foreach (array_keys($this->rowCache) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->rowCache[$key]);
            }
        }

        foreach (array_keys($this->noindexCache) as $key) {
            if (str_starts_with($key, $prefix)) {
                unset($this->noindexCache[$key]);
            }
        }
    }
}
