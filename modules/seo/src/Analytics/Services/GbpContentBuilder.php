<?php

namespace Modules\Seo\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

final class GbpContentBuilder
{
    /**
     * Build the content payload for a blog post or store product.
     *
     * @return array{content_type:string,content_id:int,title:string,summary:string,url:string,image_url:?string,language_code:string}|null
     */
    public function build(string $contentType, int $contentId): ?array
    {
        return match ($contentType) {
            'post' => $this->buildPost($contentId),
            'product' => $this->buildProduct($contentId),
            default => null,
        };
    }

    /** @return array{content_type:string,content_id:int,title:string,summary:string,url:string,image_url:?string,language_code:string}|null */
    private function buildPost(int $postId): ?array
    {
        if (! Schema::hasTable('blog_posts')) {
            return null;
        }
        $columns = ['id', 'title', 'slug', 'excerpt', 'content', 'status', 'featured_image', 'featured_image_id', 'published_at'];
        if (Schema::hasColumn('blog_posts', 'visibility')) {
            $columns[] = 'visibility';
        }
        if (Schema::hasColumn('blog_posts', 'deleted_at')) {
            $columns[] = 'deleted_at';
        }
        $query = DB::table('blog_posts')->where('id', $postId);
        if (Schema::hasColumn('blog_posts', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }
        $post = $query->first($columns);
        if ($post === null || (string) $post->status !== 'published') {
            return null;
        }
        if (isset($post->visibility) && $post->visibility !== null && ! in_array((string) $post->visibility, ['public', ''], true)) {
            return null;
        }

        $locale = $this->defaultLocale();
        $title = trim((string) ($post->title ?? ''));
        if ($title === '') {
            $title = (string) $post->slug;
        }
        $excerpt = $this->plainText((string) ($post->excerpt ?? ''));
        if ($excerpt === '') {
            $excerpt = $this->plainText((string) ($post->content ?? ''));
        }
        if (mb_strlen($excerpt, 'UTF-8') > 1100) {
            $excerpt = rtrim(mb_substr($excerpt, 0, 1097, 'UTF-8')).'...';
        }

        $imageUrl = $this->resolveImageUrl($post->featured_image ?? null, $post->featured_image_id ?? null, 'post', $postId);
        $url = $this->contentUrl('post', $postId, (string) $post->slug, $locale, 'blog.show', '/blog/');
        $summary = $excerpt !== '' ? $title."\n\n".$excerpt : $title;

        return [
            'content_type' => 'post',
            'content_id' => $postId,
            'title' => $title,
            'summary' => $this->limitText($summary, 1500),
            'url' => $url,
            'image_url' => $imageUrl,
            'language_code' => $locale,
        ];
    }

    /** @return array{content_type:string,content_id:int,title:string,summary:string,url:string,image_url:?string,language_code:string}|null */
    private function buildProduct(int $productId): ?array
    {
        if (! Schema::hasTable('store_products')) {
            return null;
        }
        $product = DB::table('store_products')->where('id', $productId)->first();
        if ($product === null || (string) $product->status !== 'published') {
            return null;
        }
        $allowedTypes = ['simple', 'variable', 'digital', 'service'];
        if (isset($product->type_code) && ! in_array((string) $product->type_code, $allowedTypes, true)) {
            return null;
        }

        $locale = trim((string) ($product->default_locale ?? '')) ?: $this->defaultLocale();
        $translation = null;
        if (Schema::hasTable('store_product_translations')) {
            $translation = DB::table('store_product_translations')
                ->where('product_id', $productId)
                ->where('locale', $locale)
                ->first(['name', 'slug', 'short_description', 'description']);
            if ($translation === null) {
                $translation = DB::table('store_product_translations')
                    ->where('product_id', $productId)
                    ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$this->defaultLocale()])
                    ->first(['name', 'slug', 'short_description', 'description', 'locale']);
                if ($translation !== null && isset($translation->locale) && $translation->locale) {
                    $locale = (string) $translation->locale;
                }
            }
        }
        if ($translation === null) {
            return null;
        }

        $title = trim((string) ($translation->name ?? ''));
        if ($title === '') {
            $title = (string) ($translation->slug ?? '');
        }
        $description = $this->plainText((string) ($translation->short_description ?? ''));
        if ($description === '') {
            $description = $this->plainText((string) ($translation->description ?? ''));
        }
        if (mb_strlen($description, 'UTF-8') > 1100) {
            $description = rtrim(mb_substr($description, 0, 1097, 'UTF-8')).'...';
        }

        $imageUrl = $this->productImageUrl($productId);
        $url = $this->contentUrl('product', $productId, (string) ($translation->slug ?? ''), $locale, 'store.products.show', '/product/');
        $summary = $description !== '' ? $title."\n\n".$description : $title;

        return [
            'content_type' => 'product',
            'content_id' => $productId,
            'title' => $title,
            'summary' => $this->limitText($summary, 1500),
            'url' => $url,
            'image_url' => $imageUrl,
            'language_code' => $locale,
        ];
    }

    private function contentUrl(string $entityType, int $entityId, string $slug, string $locale, string $routeName, string $fallbackPrefix): string
    {
        if (Schema::hasTable('client_urls')) {
            $path = DB::table('client_urls')
                ->where('entity_type', $entityType)
                ->where('entity_id', $entityId)
                ->where('is_active', 1)
                ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale])
                ->value('path');
            if (is_string($path) && trim($path) !== '') {
                $path = '/'.ltrim(trim($path), '/');

                return url($path);
            }
        }

        if ($slug !== '' && Route::has($routeName)) {
            return route($routeName, ['slug' => $slug]);
        }

        return url($fallbackPrefix.rawurlencode($slug));
    }

    private function resolveImageUrl(mixed $featuredImage, mixed $featuredImageId, string $entityType, int $entityId): ?string
    {
        if (is_string($featuredImage) && trim($featuredImage) !== '') {
            return $this->absoluteAssetUrl($featuredImage);
        }

        if (! empty($featuredImageId) && Schema::hasTable('store_media_assets')) {
            $path = DB::table('store_media_assets')->where('id', (int) $featuredImageId)->value('path');
            if (is_string($path) && trim($path) !== '') {
                return url('/storage/'.ltrim($path, '/'));
            }
        }

        return null;
    }

    private function productImageUrl(int $productId): ?string
    {
        if (! Schema::hasTable('store_product_media') || ! Schema::hasTable('store_media_assets')) {
            return null;
        }
        $path = DB::table('store_product_media as pm')
            ->join('store_media_assets as ma', 'ma.id', '=', 'pm.media_asset_id')
            ->where('pm.product_id', $productId)
            ->whereNull('ma.deleted_at')
            ->where(function ($query): void {
                $query->whereNull('pm.visibility')->orWhere('pm.visibility', 'public');
            })
            ->orderByDesc('pm.is_primary')
            ->orderBy('pm.position')
            ->orderBy('pm.id')
            ->value('ma.path');
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        return url('/storage/'.ltrim($path, '/'));
    }

    private function absoluteAssetUrl(string $value): string
    {
        $value = trim($value);
        if (preg_match('#^https?://#i', $value) === 1) {
            return $value;
        }
        if (str_starts_with($value, '//')) {
            return (request()->isSecure() ? 'https:' : 'http:').$value;
        }

        return url('/'.ltrim($value, '/'));
    }

    private function plainText(string $html): string
    {
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private function limitText(string $text, int $limit): string
    {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $limit - 3, 'UTF-8')).'...';
    }

    private function defaultLocale(): string
    {
        try {
            $code = (string) app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
            if ($code !== '') {
                return strtolower($code);
            }
        } catch (\Throwable) {
        }

        return strtolower((string) config('app.locale', 'en'));
    }
}
