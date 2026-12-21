<?php

namespace Modules\Exhibition\Seo;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class ExhibitionSeoContentProvider
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'exhibition_artwork' => [
                'type' => 'exhibition_artwork',
                'sitemap_file' => 'artwork',
                'module' => 'exhibitions',
                'label_key' => 'seo::ui.content_type_exhibition_artwork',
                'table' => 'exhibition_artworks',
                'extra_key' => 'exhibitions_artwork_id',
                'custom_title' => ['seo_title'],
                'custom_description' => ['meta_description'],
                'public_route' => 'exhibitions.artworks.show',
                'public_parameter' => 'artwork',
                'public_prefix' => 'exhibitions/artworks',
                'admin_route' => 'admin.plugins.exhibitions.workspace',
                'admin_path' => '/admin/plugins/exhibitions/workspace/artworks',
                'url_pattern' => '#^/exhibitions/artworks/[^/]+$#',
                'records' => fn (): Builder => DB::table('exhibition_artworks as artwork')
                    ->join('exhibition_artwork_publications as publication', function ($join): void {
                        $join->on('publication.artwork_id', '=', 'artwork.id')
                            ->where('publication.state', 'published');
                    })
                    ->select([
                        'artwork.id',
                        'artwork.title',
                        $this->column('artwork', 'slug') ? 'artwork.slug' : DB::raw('NULL as slug'),
                        'artwork.public_id',
                        $this->column('artwork', 'seo_title') ? 'artwork.seo_title' : DB::raw('NULL as seo_title'),
                        $this->column('artwork', 'meta_description') ? 'artwork.meta_description' : DB::raw('NULL as meta_description'),
                        $this->column('artwork', 'short_description') ? 'artwork.short_description' : DB::raw('NULL as short_description'),
                        $this->column('artwork', 'detailed_description') ? 'artwork.detailed_description' : DB::raw('NULL as detailed_description'),
                        'artwork.updated_at',
                    ])
                    ->where('artwork.state', 'published'),
                'public_url' => function (object $record): ?string {
                    $identifier = trim((string) ($record->slug ?? ''));

                    if ($identifier === '') {
                        $identifier = trim((string) ($record->public_id ?? ''));
                    }

                    if ($identifier === '') {
                        // Keep the historic exhibition fallback for records that
                        // only expose a title.
                        $identifier = Str::slug((string) ($record->title ?? ''));
                    }

                    return $identifier !== '' ? route('exhibitions.artworks.show', ['artwork' => $identifier]) : null;
                },
                'record_for_url' => function (string $url, array $segments): ?int {
                    $identifier = $segments[2] ?? '';

                    if ($identifier === '') {
                        return null;
                    }

                    $query = DB::table('exhibition_artworks');

                    $query->where(function (Builder $inner) use ($identifier): void {
                        if ($this->column('exhibition_artworks', 'slug')) {
                            $inner->where('slug', $identifier)->orWhere('public_id', $identifier);
                        } else {
                            $inner->where('public_id', $identifier);
                        }
                    });

                    $id = $query->value('id');

                    return $id ? (int) $id : null;
                },
                'images' => function (string $path, array $segments, bool $includeFeatured): array {
                    if (preg_match('#^/exhibitions/artworks/[^/]+$#', $path) !== 1 || count($segments) !== 3) {
                        return [];
                    }

                    $identifier = $segments[2];
                    $query = DB::table('exhibition_artworks');

                    $query->where(function (Builder $inner) use ($identifier): void {
                        if ($this->column('exhibition_artworks', 'slug')) {
                            $inner->where('slug', $identifier)->orWhere('public_id', $identifier);
                        } else {
                            $inner->where('public_id', $identifier);
                        }
                    });

                    $artwork = $query->first(['id', 'public_id']);

                    if ($artwork === null) {
                        return [];
                    }

                    $media = DB::table('exhibition_artwork_media')
                        ->where('artwork_id', $artwork->id)
                        ->where('state', 'ready')
                        ->when(Schema::hasColumn('exhibition_artwork_media', 'deleted_at'), fn (Builder $q) => $q->whereNull('deleted_at'))
                        ->when(! $includeFeatured, fn (Builder $q) => $q->where('role', '!=', 'primary'))
                        ->orderByDesc('is_primary')
                        ->orderBy('sort_order')
                        ->limit(10)
                        ->pluck('public_id')
                        ->all();

                    return array_values(array_filter(array_map(static function (mixed $mediaId) use ($artwork): ?string {
                        if (trim((string) $mediaId) === '') {
                            return null;
                        }

                        return route('exhibitions.artworks.media', [
                            'artwork' => $artwork->public_id,
                            'media' => $mediaId,
                        ]);
                    }, $media)));
                },
            ],
        ];
    }

    /**
     * @return array{type:string,id:int}|null
     */
    public function resolveContent(Request $request): ?array
    {
        if ((string) ($request->route()?->getName() ?? '') !== 'exhibitions.artworks.show') {
            return null;
        }

        $identifier = trim((string) ($request->route('artwork') ?: $request->segment(3)));

        if ($identifier === '') {
            return null;
        }

        $query = DB::table('exhibition_artworks');

        $query->where(function (Builder $inner) use ($identifier): void {
            if ($this->column('exhibition_artworks', 'slug')) {
                $inner->where('slug', $identifier)->orWhere('public_id', $identifier);
            } else {
                $inner->where('public_id', $identifier);
            }
        });

        $id = $query->value('id');

        return $id ? ['type' => 'exhibition_artwork', 'id' => (int) $id] : null;
    }

    private function column(string $table, string $column): bool
    {
        try {
            return Schema::hasColumn($table, $column);
        } catch (\Throwable) {
            return false;
        }
    }
}
