<?php

namespace Modules\PageBuilder\Seo;

use App\Platform\Core\Services\SettingsRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PageSeoContentProvider
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'page' => [
                'type' => 'page',
                'sitemap_file' => 'page',
                'module' => 'page-builder',
                'label_key' => 'seo::ui.content_type_page',
                'table' => 'platform_pages',
                'extra_key' => 'platform_page_id',
                'custom_title' => ['seo_title'],
                'custom_description' => ['meta_description'],
                'public_route' => 'pages.show',
                'public_parameter' => 'slug',
                'public_prefix' => 'pages',
                'admin_route' => 'admin.pages.index',
                'url_pattern' => '#^/(?!(?:pages|blog|store|admin|api|account|login|register|logout|dashboard|install|up|locale|storage|build|page-builder-assets|sitemap|robots|feed|llms)(?:/|$))[^/]+$#',
                'records' => fn (): Builder => DB::table('platform_pages')
                    ->select([
                        'id',
                        'title',
                        'slug',
                        'seo_title',
                        $this->column('platform_pages', 'meta_description') ? 'meta_description' : DB::raw('NULL as meta_description'),
                        'content',
                        'updated_at',
                    ])
                    ->where('content_type', 'page')
                    ->where('status', 'published'),
                'record_for_url' => static function (string $url, array $segments): ?int {
                    $id = DB::table('platform_pages')
                        ->where('slug', $segments[1] ?? '')
                        ->where('content_type', 'page')
                        ->where('status', 'published')
                        ->value('id');

                    return $id ? (int) $id : null;
                },
            ],
        ];
    }

    /**
     * @return array{type:string,id:int}|null
     */
    public function resolveContent(Request $request): ?array
    {
        $routeName = (string) ($request->route()?->getName() ?? '');
        $slug = null;

        if ($routeName === 'pages.show') {
            $slug = trim((string) ($request->route('slug') ?: $request->segment(2)));
        } elseif ($routeName === 'front.home') {
            try {
                $settings = app(SettingsRepository::class)->values();
                $frontMode = (string) ($settings['front_page.front_page_mode'] ?? 'default');
                $frontPage = (string) ($settings['front_page.front_page'] ?? 'front.home');

                if ($frontMode === 'static') {
                    if (str_starts_with($frontPage, 'platform-page:')) {
                        $slug = substr($frontPage, strlen('platform-page:'));
                    } elseif (str_starts_with($frontPage, 'front-builder:')) {
                        $slug = substr($frontPage, strlen('front-builder:'));
                    }
                }

                if ($slug === null && $this->column('platform_pages', 'slug')) {
                    $home = DB::table('platform_pages')
                        ->where('slug', 'home')
                        ->where('content_type', 'page')
                        ->where('status', 'published')
                        ->value('id');

                    if ($home) {
                        return ['type' => 'page', 'id' => (int) $home];
                    }
                }
            } catch (\Throwable) {
                return null;
            }
        }

        if ($slug !== null && $slug !== '') {
            $id = DB::table('platform_pages')
                ->where('slug', $slug)
                ->where('content_type', 'page')
                ->where('status', 'published')
                ->value('id');

            return $id ? ['type' => 'page', 'id' => (int) $id] : null;
        }

        return null;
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
