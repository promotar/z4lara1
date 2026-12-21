@php
    try {
        $homeSettings = app(\App\Platform\Core\Services\SettingsRepository::class)->values();
    } catch (\Throwable $exception) {
        $homeSettings = [];
    }

    $siteTitle = trim((string) ($homeSettings['general.site_title'] ?? '')) ?: (string) config('app.name');
    $tagline = trim((string) ($homeSettings['general.tagline'] ?? ''));
@endphp
<x-frontend-layout>
    <section class="bg-white">
        <div class="mx-auto flex min-h-[70vh] max-w-7xl items-center justify-center px-4 py-16 sm:px-6 lg:px-8">
            <div class="w-full max-w-4xl border border-slate-200 bg-slate-950 px-8 py-20 text-center text-white sm:px-14">
                @if ($tagline !== '')
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-red-400">{{ $tagline }}</p>
                @endif
                <h1 class="mt-5 text-5xl font-black tracking-tight sm:text-7xl">{{ $siteTitle }}</h1>
            </div>
        </div>
    </section>
</x-frontend-layout>
