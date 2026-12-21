<?php

namespace Modules\Seo\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * SEO view over dynamically registered content types.
 *
 * Every content definition comes from an active plugin's own SEO content
 * provider (see module.json -> seo.content_provider). Adding or removing a
 * plugin therefore adds or removes its content type without editing SEO.
 */
final class SeoContentTypeRegistry
{
    /** @var array<string, array{type:string,id:int}|null> */
    private array $recordUrlCache = [];

    public function __construct(private readonly SeoContentRegistry $registry)
    {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->registry->definitions();
    }

    public function has(string $key): bool
    {
        return $this->registry->has($key);
    }

    public function moduleFor(string $key): ?string
    {
        return $this->registry->moduleFor($key);
    }

    /**
     * @return array<string, string>
     */
    public function extraKeys(): array
    {
        return $this->registry->extraKeys();
    }

    /**
     * @return array{type:string,id:int}|null
     */
    public function resolveRequest(Request $request): ?array
    {
        return $this->registry->resolveRequest($request);
    }

    /**
     * @return array<string, string>
     */
    public function labels(): array
    {
        $labels = [];

        foreach ($this->all() as $key => $definition) {
            $label = trim((string) ($definition['label'] ?? ''));
            $labelKey = trim((string) ($definition['label_key'] ?? ''));

            if ($label === '' && $labelKey !== '') {
                $translated = __($labelKey);
                $label = is_string($translated) ? $translated : $labelKey;
            }

            if ($label === '' && $labelKey !== '') {
                $label = $labelKey;
            }

            $labels[$key] = $label !== '' ? $label : ucfirst(str_replace(['-', '_'], ' ', $key));
        }

        return $labels;
    }

    /**
     * @return array<string, bool>
     */

    public function sitemapFile(string $key): string
    {
        $definition = $this->all()[$key] ?? [];
        $file = trim((string) ($definition['sitemap_file'] ?? ''));

        return $file !== '' ? $file : ($key !== '' ? $key : 'other');
    }

    public function typeForSitemapFile(string $file): ?string
    {
        foreach ($this->all() as $key => $definition) {
            $configured = trim((string) ($definition['sitemap_file'] ?? ''));

            if (($configured !== '' && $configured === $file) || $key === $file) {
                return $key;
            }
        }

        return $file === 'other' ? 'other' : null;
    }

    public function defaultSettings(): array
    {
        return collect($this->all())
            ->mapWithKeys(static fn (array $definition, string $key): array => [$key => true])
            ->all();
    }

    public function typeForUrl(string $url): ?string
    {
        $path = '/'.ltrim((string) (parse_url($url, PHP_URL_PATH) ?: '/'), '/');
        $path = $this->stripLocalePrefix($path);
        $path = $path === '/' ? '/' : rtrim($path, '/');

        foreach ($this->all() as $key => $definition) {
            $pattern = (string) ($definition['url_pattern'] ?? '');

            if ($pattern !== '' && preg_match($pattern, $path) === 1) {
                return $key;
            }
        }

        return null;
    }

    public function records(string $key): ?Builder
    {
        $definition = $this->all()[$key] ?? null;

        if ($definition === null) {
            return null;
        }

        try {
            $resolver = $definition['records'] ?? null;
            $records = is_callable($resolver) ? $resolver() : null;

            if ($records instanceof Builder) {
                return $records;
            }

            if ($records instanceof \Illuminate\Database\Eloquent\Builder) {
                return $records->toBase();
            }

            return null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function indexableCount(): int
    {
        $count = 0;

        foreach ($this->all() as $key => $definition) {
            try {
                $query = $this->records($key);

                if ($query === null) {
                    continue;
                }

                $table = (string) ($definition['table'] ?? '');

                if (isset($definition['robots_index']) && $table !== '' && Schema::hasColumn($table, 'robots_index')) {
                    $query->where(function (Builder $robots): void {
                        $robots->whereNull('robots_index')->orWhere('robots_index', true);
                    });
                }

                $count += (int) $query->count();
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $count;
    }

    public function publicUrl(string $key, object $record): ?string
    {
        $definition = $this->all()[$key] ?? null;

        if ($definition === null) {
            return null;
        }

        try {
            $resolver = $definition['public_url'] ?? null;

            if (is_callable($resolver)) {
                $url = $resolver($record);

                return is_string($url) && trim($url) !== '' ? $url : null;
            }

            $slug = trim((string) ($record->slug ?? ''));

            foreach ((array) ($definition['public_identifier'] ?? []) as $column) {
                if ($slug !== '') {
                    break;
                }

                $slug = trim((string) ($record->{$column} ?? ''));
            }

            if ($slug === '') {
                return null;
            }

            $route = (string) ($definition['public_route'] ?? '');
            $parameter = (string) ($definition['public_parameter'] ?? 'slug');

            try {
                if ($route !== '' && Route::has($route)) {
                    return route($route, [$parameter => $slug]);
                }
            } catch (Throwable) {
                // Fall through to the path form.
            }

            return url('/'.trim((string) ($definition['public_prefix'] ?? ''), '/').'/'.$slug);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function adminUrl(string $key, object $record): ?string
    {
        $definition = $this->all()[$key] ?? null;

        if ($definition === null) {
            return null;
        }

        try {
            $resolver = $definition['admin_url'] ?? null;

            if (is_callable($resolver)) {
                $url = $resolver($record);

                return is_string($url) && trim($url) !== '' ? $url : null;
            }

            $route = trim((string) ($definition['admin_route'] ?? ''));

            if ($route !== '' && Route::has($route)) {
                $parameters = [];

                if (isset($definition['admin_parameter']) && is_string($definition['admin_parameter'])) {
                    $column = $definition['admin_parameter'];
                    $parameters[$column] = $record->{$column} ?? null;
                }

                return route($route, $parameters);
            }

            return isset($definition['admin_path']) ? url((string) $definition['admin_path']) : null;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public function customTitle(string $key, object $record): string
    {
        return $this->firstValue($record, (array) ($this->all()[$key]['custom_title'] ?? []));
    }

    public function customDescription(string $key, object $record): string
    {
        return $this->firstValue($record, (array) ($this->all()[$key]['custom_description'] ?? []));
    }

    /**
     * @return array{type:string,id:int}|null
     */
    public function recordForUrl(string $url): ?array
    {
        if (array_key_exists($url, $this->recordUrlCache)) {
            return $this->recordUrlCache[$url];
        }

        $type = $this->typeForUrl($url);

        if ($type === null) {
            return $this->recordUrlCache[$url] = null;
        }

        $definition = $this->all()[$type];
        $path = '/'.ltrim((string) (parse_url($url, PHP_URL_PATH) ?: '/'), '/');
        $path = $this->stripLocalePrefix($path);
        $segments = array_values(array_filter(explode('/', trim($path, '/'))));

        try {
            $resolver = $definition['record_for_url'] ?? null;
            $id = is_callable($resolver) ? $resolver($url, $segments) : null;
        } catch (Throwable $exception) {
            report($exception);
            $id = null;
        }

        return $this->recordUrlCache[$url] = ($id ? ['type' => $type, 'id' => (int) $id] : null);
    }

    public function robotsIndex(string $key, object $record): bool
    {
        $columns = (array) ($this->all()[$key]['robots_index'] ?? []);

        if ($columns === []) {
            return true;
        }

        $value = $this->firstValue($record, $columns);

        return $value === '' || ! in_array($value, ['0', 'false', 'off'], true);
    }

    /**
     * @return array<int, array{loc: string}>
     */
    public function imagesForUrl(string $url, bool $includeFeatured = true): array
    {
        $path = '/'.ltrim((string) (parse_url($url, PHP_URL_PATH) ?: '/'), '/');
        $path = $this->stripLocalePrefix($path);
        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        $type = $this->typeForUrl($url);
        $images = [];

        if ($type !== null) {
            $definition = $this->all()[$type] ?? [];
            $resolver = $definition['images'] ?? null;

            try {
                if (is_callable($resolver)) {
                    $images = (array) $resolver($path, $segments, $includeFeatured);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return collect($images)
            ->map(static function (mixed $image): ?array {
                if (is_array($image)) {
                    $loc = trim((string) ($image['loc'] ?? ''));

                    return $loc !== '' ? ['loc' => $loc] : null;
                }

                $loc = trim((string) $image);

                return $loc !== '' ? ['loc' => $loc] : null;
            })
            ->filter()
            ->unique('loc')
            ->values()
            ->all();
    }

    private function stripLocalePrefix(string $path): string
    {
        return preg_replace('#^/[a-z]{2}(?:-[A-Z]{2})?(?=/)#', '', $path) ?: $path;
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function firstValue(object $record, array $columns): string
    {
        foreach ($columns as $column) {
            $segments = explode('.', $column);
            $value = $record;

            foreach ($segments as $segment) {
                if (is_object($value)) {
                    $value = $value->{$segment} ?? null;
                } elseif (is_array($value)) {
                    $value = $value[$segment] ?? null;
                } else {
                    $value = null;
                }
            }

            if (is_bool($value)) {
                return $value ? '1' : '0';
            }

            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    }
}
