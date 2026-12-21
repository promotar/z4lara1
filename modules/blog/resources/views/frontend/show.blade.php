<x-frontend-layout>
    @php
        $preview = $preview ?? false;
        $renderedTemplate = $renderedTemplate ?? null;
        $relatedPosts = $relatedPosts ?? collect();
        $metaTitle = $post->seo_title ?: $post->meta_title ?: $post->title;
        $metaDescription = \Modules\Blog\Support\ContentEmbeds::plain($post->seo_description ?: $post->meta_description ?: $post->excerpt);
        $robots = isset($seo) && $seo instanceof \App\Platform\Core\Seo\SeoData
            ? $seo->robots->toMeta()
            : ((($post->robots_index ?? true) ? 'index' : 'noindex').', '.(($post->robots_follow ?? true) ? 'follow' : 'nofollow'));
        $imageUrl = $post->featuredImageUrl();
        $canonical = $canonicalOverride ?? ($post->canonical_url ?: route('blog.show', $post->slug));
        $seoAlternates = $seoAlternates ?? [];
        $absoluteImageUrl = $imageUrl ? (str_starts_with($imageUrl, 'http://') || str_starts_with($imageUrl, 'https://') ? $imageUrl : url($imageUrl)) : null;
        try {
            $siteSettings = app(\App\Platform\Core\Services\SettingsRepository::class)->values();
        } catch (\Throwable $exception) {
            $siteSettings = [];
        }
        $siteName = trim((string) ($siteSettings['general.site_title'] ?? '')) ?: (string) config('app.name');
        $publisherLogo = $siteSettings['general.site_logo'] ?? null;
        $publisher = ['@'.'type' => 'Organization', 'name' => $siteName, 'url' => url('/')];
        if ($publisherLogo) {
            $publisher['logo'] = ['@'.'type' => 'ImageObject', 'url' => str_starts_with($publisherLogo, 'http') ? $publisherLogo : url($publisherLogo)];
        }
        $schema = [
            '@'.'context' => 'https://schema.org',
            '@'.'graph' => [
                [
                    '@'.'type' => in_array($post->schema_type, ['BlogPosting', 'Article', 'NewsArticle'], true) ? $post->schema_type : 'BlogPosting',
                    '@'.'id' => $canonical.'#article',
                    'headline' => $post->title,
                    'name' => $metaTitle,
                    'description' => $metaDescription,
                    'url' => $canonical,
                    'mainEntityOfPage' => ['@'.'type' => 'WebPage', '@'.'id' => $canonical],
                    'image' => $absoluteImageUrl ? ['@'.'type' => 'ImageObject', 'url' => $absoluteImageUrl] : null,
                    'author' => $post->author?->name ? ['@'.'type' => 'Person', 'name' => $post->author->name] : $publisher,
                    'publisher' => $publisher,
                    'datePublished' => optional($post->published_at ?: $post->created_at)->toIso8601String(),
                    'dateModified' => optional($post->updated_at)->toIso8601String(),
                    'articleSection' => $post->category?->name,
                    'keywords' => $post->tags->pluck('name')->filter()->values()->all(),
                    'inLanguage' => str_replace('_', '-', app()->getLocale()),
                ],
                [
                    '@'.'type' => 'BreadcrumbList',
                    '@'.'id' => $canonical.'#breadcrumb',
                    'itemListElement' => [
                        ['@'.'type' => 'ListItem', 'position' => 1, 'name' => 'الرئيسية', 'item' => route('front.home')],
                        ['@'.'type' => 'ListItem', 'position' => 2, 'name' => 'الأخبار والمقالات', 'item' => route('blog.index')],
                        ['@'.'type' => 'ListItem', 'position' => 3, 'name' => $post->title, 'item' => $canonical],
                    ],
                ],
            ],
        ];
        $schema['@'.'graph'][0] = array_filter($schema['@'.'graph'][0], fn ($value) => $value !== null && $value !== []);
    @endphp

    <x-slot name="head">
        @include('blog::frontend.partials.styles')
    </x-slot>

    @if($renderedTemplate && !$preview)
        <div class="blog-selected-template" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">{!! $renderedTemplate !!}</div>
    @else
    <article class="blog-single" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
        <div class="blog-shell blog-single__shell">
            @if ($preview)
                <div class="blog-preview-alert" role="status">وضع المعاينة: قد لا يكون هذا المقال منشورًا للعامة.</div>
            @endif

            <header class="blog-single-header">
                <a class="blog-back-link" href="{{ route('blog.index') }}">الأخبار والمقالات</a>

                <div class="blog-post-meta">
                    @if ($post->category)
                        <a href="{{ route('blog.category', $post->category->slug) }}"><bdi>{{ $post->category->name }}</bdi></a>
                    @endif
                    @if ($post->published_at)
                        <time datetime="{{ $post->published_at->toIso8601String() }}">{{ $post->published_at->locale(app()->getLocale())->translatedFormat('j F Y') }}</time>
                    @endif
                    @if ($post->author)
                        <span><bdi>{{ $post->author->name }}</bdi></span>
                    @endif
                </div>

                <h1><bdi>{{ $post->title }}</bdi></h1>

                @if ($post->excerpt)
                    <p>{{ $post->excerpt }}</p>
                @endif
            </header>

            @if ($imageUrl)
                <figure class="blog-single-media">
                    <img src="{{ $imageUrl }}" alt="{{ $post->featured_image_alt ?: $post->featuredImage?->alt_text ?: $post->title }}" @if($post->featuredImage?->width) width="{{ $post->featuredImage->width }}" @endif @if($post->featuredImage?->height) height="{{ $post->featuredImage->height }}" @endif fetchpriority="high" decoding="async">
                    @if ($post->featuredImage?->caption)
                        <figcaption>{{ $post->featuredImage->caption }}</figcaption>
                    @endif
                </figure>
            @endif

            <div class="blog-single-layout">
                <div class="blog-article-body">
                    {!! \Modules\Blog\Support\ContentEmbeds::render($post->content) !!}
                </div>

                <aside class="blog-single-sidebar" aria-label="معلومات المقال">
                    <div class="blog-sidebar-card">
                        <span>نُشر في</span>
                        <strong><bdi>{{ $post->category?->name ?: 'أخبار '.config('app.name') }}</bdi></strong>
                    </div>

                    @if ($post->tags->isNotEmpty())
                        <div class="blog-sidebar-card">
                            <span>الوسوم</span>
                            <div class="blog-tag-list">
                                @foreach ($post->tags as $tag)
                                    <a href="{{ route('blog.tag', $tag->slug) }}"><bdi>#{{ $tag->name }}</bdi></a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </aside>
            </div>
        </div>
    </article>

    @if ($relatedPosts->isNotEmpty())
        <section class="blog-related" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
            <div class="blog-shell">
                <header class="blog-section-heading">
                    <p class="blog-eyebrow">من التصنيف نفسه</p>
                    <h2>مقالات قد تعجبك</h2>
                </header>

                @include('blog::frontend.partials.post-grid', ['posts' => $relatedPosts])
            </div>
        </section>
    @endif
    @endif
</x-frontend-layout>
