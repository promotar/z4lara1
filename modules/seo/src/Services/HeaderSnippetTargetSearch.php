<?php

namespace Modules\Seo\Services;

use App\Platform\Core\Localization\PlatformLocale;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

final class HeaderSnippetTargetSearch
{
    public function __construct(private readonly SeoContentTypeRegistry $contentTypes)
    {
    }

    /**
     * Dynamic page targets discovered from registered routes, active SEO content
     * providers and the platform URL registry. Nothing is hard-coded per site.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $query = '', string $kind = 'all'): array
    {
        $query = trim($query);
        $kind = in_array($kind, ['all', 'content', 'route', 'path'], true) ? $kind : 'all';
        $results = [];
        $seen = [];

        $push = static function (array $item) use (&$results, &$seen): void {
            $key = (string) ($item['unique_key'] ?? json_encode($item));
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            unset($item['unique_key']);
            $results[] = $item;
        };

        if ($kind === 'all' || $kind === 'content') {
            foreach ($this->contentResults($query) as $item) {
                $push($item);
            }
        }

        if ($kind === 'all' || $kind === 'route') {
            foreach ($this->routeResults($query) as $item) {
                $push($item);
            }
        }

        if ($query !== '' && ($kind === 'all' || $kind === 'path')) {
            foreach ($this->pathResults($query) as $item) {
                $push($item);
            }
        }

        return array_slice($results, 0, 45);
    }

    /** @return list<array<string, mixed>> */
    private function contentResults(string $query): array
    {
        $results = [];
        $definitions = $this->contentTypes->all();
        $labels = $this->contentTypes->labels();
        $like = '%'.$query.'%';

        foreach ($definitions as $type => $definition) {
            $type = (string) $type;
            $rows = [];

            try {
                $builder = $this->contentTypes->records($type);
                if ($builder instanceof Builder) {
                    $searchColumns = $this->searchableRecordColumns($builder);
                    if ($query !== '' && $searchColumns !== []) {
                        $builder->where(function (Builder $where) use ($searchColumns, $like): void {
                            foreach ($searchColumns as $index => $column) {
                                if ($index === 0) {
                                    $where->where($column, 'like', $like);
                                } else {
                                    $where->orWhere($column, 'like', $like);
                                }
                            }
                        });
                    } elseif ($query !== '' && $searchColumns === [] && ! ctype_digit($query)) {
                        continue;
                    }
                    $rows = $builder->limit(12)->get()->all();
                } else {
                    $rows = $this->fallbackRecords($definition, $query, $like);
                }
            } catch (Throwable $exception) {
                report($exception);
                continue;
            }

            foreach ($rows as $record) {
                $id = (int) ($record->id ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $title = trim((string) ($record->title ?? $record->name ?? $record->slug ?? ''));
                if ($title === '') {
                    $title = '#'.$id;
                }
                if ($query !== '' && ! $this->recordMatchesQuery($record, $title, $query)) {
                    continue;
                }

                $url = null;
                try {
                    $url = $this->contentTypes->publicUrl($type, $record);
                } catch (Throwable) {
                    $url = null;
                }
                $path = null;
                if (is_string($url) && $url !== '') {
                    $parsed = parse_url($url, PHP_URL_PATH);
                    $path = is_string($parsed) ? $parsed : $url;
                }

                $label = $title;
                $results[] = [
                    'unique_key' => 'content:'.$type.':'.$id,
                    'kind' => 'content',
                    'type' => $type,
                    'id' => $id,
                    'label' => $label,
                    'path' => $path,
                    'url' => $url,
                    'type_label' => (string) ($labels[$type] ?? $type),
                    'group' => 'content',
                ];
            }
        }

        return $results;
    }

    /**
     * Extract searchable title/name/slug column expressions from a content
     * provider query (for example "translation.name as title").
     *
     * @return list<string>
     */
    private function searchableRecordColumns(Builder $builder): array
    {
        $columns = is_array($builder->columns) ? $builder->columns : [];
        $searchable = [];
        foreach ($columns as $column) {
            if (! is_string($column)) {
                continue;
            }
            $column = trim($column);
            if (preg_match('/^(.+?)\s+as\s+(?:title|name|slug)\s*$/i', $column, $matches) === 1) {
                $searchable[] = trim($matches[1]);
            } elseif (preg_match('/(?:^|\.)(?:title|name|slug)$/i', $column) === 1) {
                $searchable[] = $column;
            }
        }

        return array_values(array_unique($searchable));
    }

    /** @return list<object> */
    private function fallbackRecords(array $definition, string $query, string $like): array
    {
        $table = trim((string) ($definition['table'] ?? ''));
        if ($table === '' || ! Schema::hasTable($table)) {
            return [];
        }

        $columns = Schema::getColumnListing($table);
        $labelColumns = array_values(array_intersect(['title', 'name', 'slug'], $columns));

        if ($labelColumns !== []) {
            $select = ['id', ...$labelColumns];
            $builder = DB::table($table)->select($select);
            if ($query !== '') {
                $builder->where(function (Builder $where) use ($labelColumns, $like): void {
                    foreach ($labelColumns as $index => $column) {
                        if ($index === 0) {
                            $where->where($column, 'like', $like);
                        } else {
                            $where->orWhere($column, 'like', $like);
                        }
                    }
                });
            }

            return $builder->limit(12)->get()->all();
        }

        // Generic fallback for taxonomy tables with a sibling translations
        // table (for example store_categories -> store_category_translations).
        $segments = explode('_', $table);
        $last = (string) array_pop($segments);
        $singular = Str::singular($last);
        $prefix = implode('_', $segments);
        $translationTable = ($prefix !== '' ? $prefix.'_' : '').$singular.'_translations';
        $foreignKey = $singular.'_id';
        if (! Schema::hasTable($translationTable) || ! Schema::hasColumn($translationTable, $foreignKey)) {
            return [];
        }
        $locale = 'en';
        try {
            $locale = (string) app(PlatformLocale::class)->defaultCode();
        } catch (Throwable) {
        }

        $builder = DB::table($table.' as base')
            ->leftJoin($translationTable.' as tr', function ($join) use ($foreignKey, $locale): void {
                $join->on('tr.'.$foreignKey, '=', 'base.id')->where('tr.locale', '=', $locale);
            })
            ->selectRaw('base.id, COALESCE(tr.name, tr.slug, CONCAT("#", base.id)) as title, COALESCE(tr.slug, "") as slug');
        if ($query !== '') {
            $builder->where(function (Builder $where) use ($like): void {
                $where->where('tr.name', 'like', $like)->orWhere('tr.slug', 'like', $like);
            });
        }

        return $builder->limit(12)->get()->all();
    }

    private function recordMatchesQuery(object $record, string $title, string $query): bool
    {
        $needle = mb_strtolower($query);
        foreach ([$title, (string) ($record->name ?? ''), (string) ($record->slug ?? ''), (string) ($record->id ?? '')] as $field) {
            if ($field !== '' && str_contains(mb_strtolower($field), $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array<string, mixed>> */
    private function routeResults(string $query): array
    {
        $results = [];
        $needle = mb_strtolower($query);
        $excludedPatterns = [
            'admin', 'admin/*', 'api/*', 'install', 'install/*', 'up', 'storage/*', 'platform/*',
            '_ignition/*', 'livewire/*', 'sitemap*', 'robots.txt', 'llms.txt', 'feed*', 'locale/*',
            'account', 'account/*', 'login', 'logout', 'register', 'forgot-password', 'reset-password/*',
            'confirm-password', 'verify-email*', 'password/*', 'profile', 'profile/*', 'dashboard',
            'blog/writer*', 'store/seller*', 'store/cart*', 'store/checkout*', 'store/orders/*',
            '*quick-view*', '*/assets/*', 'page-builder-assets/*',
        ];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $name = (string) ($route->getName() ?? '');
            $uri = ltrim($route->uri(), '/');
            if ($name === '') {
                continue;
            }
            if ($uri === '') {
                $uri = '/';
            }
            if (str_starts_with($name, 'admin.') || str_starts_with($name, 'api.') || str_starts_with($name, 'seo.')) {
                continue;
            }
            if ($excludedPatterns !== [] && Str::is($excludedPatterns, $uri)) {
                continue;
            }
            $haystack = mb_strtolower($name.' /'.$uri);
            if ($needle !== '' && ! str_contains($haystack, $needle)) {
                continue;
            }
            $path = $uri === '/' ? '/' : '/'.ltrim($uri, '/');
            $results[] = [
                'unique_key' => 'route:'.$name,
                'kind' => 'route',
                'value' => $name,
                'label' => $name,
                'path' => $path,
                'url' => null,
                'type_label' => __('seo::ui.header_snippet_kind_route'),
                'group' => 'route',
            ];
            if (count($results) >= 18) {
                break;
            }
        }

        return $results;
    }

    /** @return list<array<string, mixed>> */
    private function pathResults(string $query): array
    {
        if (! Schema::hasTable('client_urls')) {
            return [];
        }
        try {
            $rows = DB::table('client_urls')
                ->where('is_active', 1)
                ->where('path', 'like', '%'.$query.'%')
                ->orderBy('id')
                ->limit(18)
                ->get(['entity_type', 'entity_id', 'path']);
        } catch (Throwable) {
            return [];
        }

        $results = [];
        foreach ($rows as $row) {
            $path = trim((string) $row->path);
            if ($path === '') {
                continue;
            }
            $results[] = [
                'unique_key' => 'path:'.$path,
                'kind' => 'path',
                'value' => $path,
                'label' => $path,
                'path' => $path,
                'url' => null,
                'type_label' => __('seo::ui.header_snippet_kind_path'),
                'group' => 'path',
            ];
        }

        return $results;
    }
}
