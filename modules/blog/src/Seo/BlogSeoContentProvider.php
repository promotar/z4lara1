<?php

namespace Modules\Blog\Seo;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BlogSeoContentProvider
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            'blog_post' => [
                'type' => 'blog_post',
                'sitemap_file' => 'post',
                'module' => 'blog',
                'label_key' => 'seo::ui.content_type_blog_post',
                'table' => 'blog_posts',
                'extra_key' => 'blog_post_id',
                'custom_title' => ['seo_title', 'meta_title'],
                'custom_description' => ['seo_description', 'meta_description'],
                'robots_index' => ['robots_index'],
                'public_route' => 'blog.show',
                'public_parameter' => 'slug',
                'public_prefix' => 'blog',
                'admin_route' => 'admin.plugins.blog.posts.index',
                'url_pattern' => '#^/blog/(?!(?:category|tag|search|categories)(?:/|$))[^/]+$#',
                'records' => fn (): Builder => DB::table('blog_posts')
                    ->select([
                        'id', 'title', 'slug', 'seo_title', 'meta_title', 'seo_description',
                        'meta_description', 'excerpt', 'robots_index', 'robots_follow', 'updated_at',
                    ])
                    ->when(Schema::hasColumn('blog_posts', 'deleted_at'), fn (Builder $query) => $query->whereNull('deleted_at'))
                    ->where('status', 'published')
                    ->where('visibility', 'public'),
                'record_for_url' => static function (string $url, array $segments): ?int {
                    $id = DB::table('blog_posts')->where('slug', $segments[1] ?? '')->value('id');

                    return $id ? (int) $id : null;
                },
                'images' => function (string $path, array $segments, bool $includeFeatured): array {
                    if (! $includeFeatured || preg_match('#^/blog/[^/]+$#', $path) !== 1 || count($segments) !== 2) {
                        return [];
                    }

                    $post = DB::table('blog_posts as post')
                        ->leftJoin('blog_media as media', 'media.id', '=', 'post.featured_image_id')
                        ->where('post.slug', $segments[1])
                        ->select(['post.featured_image', 'media.url as media_url'])
                        ->first();

                    if ($post === null) {
                        return [];
                    }

                    $url = trim((string) ($post->featured_image ?: $post->media_url));

                    if ($url === '') {
                        return [];
                    }

                    return [str_starts_with($url, 'http://') || str_starts_with($url, 'https://') ? $url : url($url)];
                },
            ],
            'blog_category' => [
                'type' => 'blog_category',
                'extra_key' => 'blog_category_id',
                'sitemap_file' => 'category',
                'module' => 'blog',
                'label_key' => 'seo::ui.content_type_blog_category',
                'table' => 'blog_categories',
                'custom_title' => ['seo_title', 'meta_title'],
                'custom_description' => ['seo_description', 'meta_description'],
                'public_route' => 'blog.category',
                'public_parameter' => 'slug',
                'public_prefix' => 'category',
                'admin_route' => 'admin.plugins.blog.categories.index',
                'url_pattern' => '#^(?:/blog)?/category/[^/]+/?$#',
                'records' => fn (): Builder => DB::table('blog_categories')
                    ->select(['id', 'name as title', 'slug', 'seo_title', 'seo_description', 'description', 'updated_at']),
                'record_for_url' => static function (string $url, array $segments): ?int {
                    $slug = count($segments) >= 3 ? ($segments[2] ?? '') : ($segments[1] ?? '');
                    $id = DB::table('blog_categories')->where('slug', $slug)->value('id');

                    return $id ? (int) $id : null;
                },
            ],
            'blog_tag' => [
                'type' => 'blog_tag',
                'extra_key' => 'blog_tag_id',
                'sitemap_file' => 'post_tag',
                'module' => 'blog',
                'label_key' => 'seo::ui.content_type_blog_tag',
                'table' => 'blog_tags',
                'public_route' => 'blog.tag',
                'public_parameter' => 'slug',
                'public_prefix' => 'blog/tag',
                'admin_route' => 'admin.plugins.blog.tags.index',
                'url_pattern' => '#^/blog/tag/[^/]+$#',
                'records' => fn (): Builder => DB::table('blog_tags')
                    ->select(['id', 'name as title', 'slug', 'updated_at']),
                'record_for_url' => static function (string $url, array $segments): ?int {
                    $id = DB::table('blog_tags')->where('slug', $segments[2] ?? '')->value('id');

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
        $route = (string) ($request->route()?->getName() ?? '');
        $slug = trim((string) ($request->route('slug') ?: $request->segment(2)));

        if ($route === 'blog.show' && $slug !== '') {
            $id = DB::table('blog_posts')->where('slug', $slug)->where('status', 'published')->where('visibility', 'public')->value('id');

            return $id ? ['type' => 'blog_post', 'id' => (int) $id] : null;
        }

        if (in_array($route, ['blog.category', 'client.blog-category'], true) && $slug !== '') {
            $id = DB::table('blog_categories')->where('slug', $slug)->value('id');

            return $id ? ['type' => 'blog_category', 'id' => (int) $id] : null;
        }

        if ($route === 'blog.tag' && $slug !== '') {
            $id = DB::table('blog_tags')->where('slug', $slug)->value('id');

            return $id ? ['type' => 'blog_tag', 'id' => (int) $id] : null;
        }

        return null;
    }
}
