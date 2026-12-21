<x-frontend-layout>
    <x-slot name="head">
        @include('blog::frontend.partials.styles')
    </x-slot>

    @if($renderedTemplate)
        <div class="blog-selected-template" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">{!! $renderedTemplate !!}</div>
        @include('blog::frontend.partials.pagination', ['posts' => $posts])
    @else
    <section class="blog-archive blog-archive--classic" lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
        <div class="blog-shell">
            <nav class="blog-archive-breadcrumb" aria-label="مسار التنقل">
                <a href="{{ route('front.home') }}">الرئيسية</a>
                <span aria-hidden="true">/</span>
                <span>الأخبار والمقالات</span>
            </nav>

            <header class="blog-archive-title">
                <h1>الأخبار والمقالات</h1>
            </header>

            @include('blog::frontend.partials.post-grid', ['posts' => $posts])
        </div>
    </section>
    @endif
</x-frontend-layout>
