@push('styles')
<link rel="stylesheet" href="{{ route('exhibitions.assets.stylesheet') }}?v={{ config('exhibitions.version') }}-detail-3" data-exhibitions-stylesheet>
@endpush
@php
    $decodeList = function ($value) {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        if (is_array($decoded)) {
            return array_values(array_filter(array_map(
                static fn ($item): string => trim((string) $item),
                $decoded
            )));
        }

        return filled($value) ? [trim((string) $value)] : [];
    };
    $colorsList = $decodeList($artwork->primary_colors);
    $keywordsList = $decodeList($artwork->keywords);
    $trimmedNumber = static fn ($value): string => rtrim(rtrim((string) $value, '0'), '.');
    $dimensionParts = collect([$artwork->width, $artwork->height, $artwork->depth])
        ->filter(static fn ($value) => $value !== null && $value !== '')
        ->map($trimmedNumber)
        ->values();
    $dimensionLabel = $dimensionParts->isEmpty() ? null : $dimensionParts->implode(' × ').' '.($artwork->dimension_unit ?: 'cm');
    $weightLabel = $artwork->weight === null ? null : $trimmedNumber($artwork->weight).' '.($artwork->weight_unit ?: 'kg');
    $editionLabel = filled($artwork->edition_type) ? str_replace('_', ' ', (string) $artwork->edition_type) : null;
    if ($editionLabel !== null && $artwork->edition_total) {
        $editionLabel .= ' · '.($artwork->edition_number ?: 1).' / '.$artwork->edition_total;
    }
    $valueOrDash = static fn ($value) => filled($value) ? str_replace('_', ' ', (string) $value) : '—';
    $enumLabel = static function ($value, string $group) {
        if (! filled($value)) {
            return '—';
        }

        $key = 'exhibitions::ui.'.$group.'-'.$value;

        return trans()->has($key) ? __($key) : str_replace('_', ' ', (string) $value);
    };
@endphp
<x-frontend-layout>
<main class="z4-exhibitions-admin z4-artist-dashboard" data-artwork-detail>
<div class="z4-exhibitions-container">
@include('exhibitions::artist.dashboard._nav',['title'=>$artwork->title ?: 'Untitled artwork','subtitle' => __('exhibitions::ui.artist_page_show_subtitle')])

@if(session('status'))<div class="z4-exhibitions-alert is-success" role="status">{{ session('status') }}</div>@endif
@if($errors->any())<div class="z4-exhibitions-alert is-error" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif

<nav class="z4-artwork-detail-toolbar" aria-label="{{ __('exhibitions::ui.auto_569816f84b') }}">
    <a class="z4-artwork-detail-back" href="{{ route('exhibitions.dashboard.artworks') }}"><span aria-hidden="true">&larr;</span> {{ __('exhibitions::ui.auto_352c531b9b') }}</a>
    <div class="z4-artwork-detail-actions">
        @if(in_array($artwork->state,['draft','submitted','changes_required','rejected'],true))
            <a class="z4-exhibitions-button" href="{{ route('exhibitions.dashboard.artworks.edit',$artwork->public_id) }}">{{ __('exhibitions::ui.auto_431dc5fbdf') }}</a>
        @endif
        <a class="z4-exhibitions-button is-secondary" href="{{ route('exhibitions.dashboard.artworks.preview',$artwork->public_id) }}">{{ __('exhibitions::ui.auto_7dc5669330') }}</a>
        <form method="post" action="{{ route('exhibitions.dashboard.artworks.destroy',$artwork->public_id) }}" onsubmit="return confirm('Delete this artwork permanently? This cannot be undone.');">
            @csrf
            <input type="hidden" name="confirmation" value="delete-artwork">
            <button class="z4-exhibitions-button is-danger" type="submit">{{ __('exhibitions::ui.auto_23a7081942') }}</button>
        </form>
    </div>
</nav>

<div class="z4-exhibitions-columns z4-artwork-detail-grid">
<div class="z4-artwork-detail-main">
    <section class="z4-exhibitions-panel z4-artwork-detail-information">
        <div class="z4-exhibitions-panel-heading"><div><h2>{{ __('exhibitions::ui.auto_4d83c2dfc0') }}</h2><p>{{ __('exhibitions::ui.auto_4d43ef09d1') }}</p></div><span class="z4-exhibitions-pill">{{ __('exhibitions::ui.state_'.$artwork->state) }}</span></div>

        <div class="z4-artwork-detail-section">
            <h3>{{ __('exhibitions::ui.auto_807402b244') }}</h3>
            <dl class="z4-artwork-detail-data-grid">
                @foreach([
                    __('exhibitions::ui.name') => $valueOrDash($artwork->title),
                    __('exhibitions::ui.completion-year') => $valueOrDash($artwork->completion_year),
                    __('exhibitions::ui.work-type') => $enumLabel($artwork->work_type, 'work-type'),
                    __('exhibitions::ui.collection') => $valueOrDash($artwork->collection_name),
                    __('exhibitions::ui.category') => $valueOrDash($artwork->category),
                ] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
                <div><dt>{{ __('exhibitions::ui.edition') }}</dt><dd>{{ $editionLabel ?? '—' }}</dd></div>
            </dl>
        </div>

        <div class="z4-artwork-detail-section">
            <h3>{{ __('exhibitions::ui.auto_5d25ef0fe8') }}</h3>
            <dl class="z4-artwork-detail-data-grid">
                @foreach([
                    __('exhibitions::ui.style') => $valueOrDash($artwork->artistic_style),
                    __('exhibitions::ui.subject') => $valueOrDash($artwork->subject),
                    __('exhibitions::ui.technique') => $valueOrDash($artwork->technique),
                    __('exhibitions::ui.material') => $valueOrDash($artwork->material),
                    __('exhibitions::ui.surface') => $valueOrDash($artwork->surface),
                    __('exhibitions::ui.orientation') => $enumLabel($artwork->orientation, 'orientation'),
                    __('exhibitions::ui.condition') => $enumLabel($artwork->condition, 'condition'),
                ] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
                <div><dt>{{ __('exhibitions::ui.dimensions') }}</dt><dd>{{ $dimensionLabel ?? '—' }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.weight') }}</dt><dd>{{ $weightLabel ?? '—' }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.is-framed') }}</dt><dd>{{ $artwork->is_framed ? __('exhibitions::ui.yes') : __('exhibitions::ui.no') }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.frame-material') }}</dt><dd>{{ $valueOrDash($artwork->frame_material) }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.ready-to-hang') }}</dt><dd>{{ $artwork->ready_to_hang ? __('exhibitions::ui.yes') : __('exhibitions::ui.no') }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.primary-colors') }}</dt><dd>{{ $colorsList === [] ? '—' : implode('، ', $colorsList) }}</dd></div>
                <div><dt>{{ __('exhibitions::ui.keywords') }}</dt><dd>{{ $keywordsList === [] ? '—' : implode('، ', $keywordsList) }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="z4-exhibitions-panel z4-artwork-content-panel">
        <div class="z4-exhibitions-panel-heading"><div><h2>{{ __('exhibitions::ui.auto_d05194506f') }}</h2><p>{{ __('exhibitions::ui.auto_f103fd52f2') }}</p></div></div>
        <div class="z4-artwork-prose-list">
            @foreach([
                __('exhibitions::ui.short-description') => $artwork->short_description,
                __('exhibitions::ui.detailed-description') => $artwork->detailed_description,
                __('exhibitions::ui.artwork-story') => $artwork->artwork_story,
                __('exhibitions::ui.inspiration-source') => $artwork->inspiration_source,
                __('exhibitions::ui.care-instructions') => $artwork->care_instructions,
            ] as $label => $value)
                <article><h3>{{ $label }}</h3><p>{{ filled($value) ? $value : '—' }}</p></article>
            @endforeach
        </div>
    </section>

    <section class="z4-exhibitions-panel z4-artwork-seo-panel">
        <div class="z4-exhibitions-panel-heading"><div><h2>{{ __('exhibitions::ui.seo-information') }}</h2><p>{{ __('exhibitions::ui.seo-information-help') }}</p></div></div>
        <dl class="z4-artwork-detail-data-grid">
            <div><dt>{{ __('exhibitions::ui.image-alt-text') }}</dt><dd>{{ $valueOrDash($artwork->image_alt_text) }}</dd></div>
            <div><dt>{{ __('exhibitions::ui.seo-title') }}</dt><dd>{{ $valueOrDash($artwork->seo_title) }}</dd></div>
            <div><dt>{{ __('exhibitions::ui.meta-description') }}</dt><dd>{{ $valueOrDash($artwork->meta_description) }}</dd></div>
        </dl>
    </section>

    <section class="z4-exhibitions-panel z4-artwork-commerce-panel">
        <div class="z4-exhibitions-panel-heading"><div><h2>{{ __('exhibitions::ui.auto_b19ec707a7') }}</h2><p>{{ __('exhibitions::ui.auto_688adeeaaf') }}</p></div></div>
        <dl class="z4-artwork-detail-data-grid">
            <div><dt>{{ __('exhibitions::ui.auto_2a5ab1af48') }}</dt><dd>{{ $artwork->requested_price ? $artwork->requested_price.' '.$artwork->currency : '—' }}</dd></div>
            <div><dt>{{ __('exhibitions::ui.auto_faeaec9eda') }}</dt><dd data-effective-availability>{{ $artwork->effective_availability }}</dd></div>
            <div><dt>{{ __('exhibitions::ui.auto_ec83eb0ab2') }}</dt><dd>{{ $artwork->frame_cost ? $artwork->frame_cost.' '.$artwork->currency : '—' }}</dd></div>
            <div><dt>{{ __('exhibitions::ui.auto_45b4d795bf') }}</dt><dd>{{ $artwork->packaging_cost ? $artwork->packaging_cost.' '.$artwork->currency : '—' }}</dd></div>
            <div><dt>{{ __('exhibitions::ui.auto_64979b52d7') }}</dt><dd>{{ ($artwork->preparation_days ?? 0) > 0 ? __('exhibitions::ui.days-count', ['count' => $artwork->preparation_days]) : '—' }}</dd></div>
            <div><dt>{{ __('exhibitions::ui.auto_0de4afdad5') }}</dt><dd>{{ __('exhibitions::ui.auto_5d52b91fdc') }}</dd></div>
        </dl>
        <div class="z4-artwork-shipping-note"><h3>{{ __('exhibitions::ui.auto_a78c2337cf') }}</h3><p>{{ filled($artwork->shipping_notes) ? $artwork->shipping_notes : '—' }}</p></div>
    </section>
</div>

<aside class="z4-exhibitions-panel z4-artwork-revision-panel">
    <div class="z4-exhibitions-panel-heading"><div><h2>{{ __('exhibitions::ui.auto_54564cd0d8') }}</h2><p>{{ __('exhibitions::ui.auto_daddc4ac93') }}</p></div><span class="z4-artwork-revision-count">{{ $revisions->count() }}</span></div>
    <ol class="z4-exhibitions-timeline z4-artwork-revision-list">
        @forelse($revisions as $revision)
            <li><span></span><div><strong>Revision {{ $revision->revision_number }}</strong><time>{{ $revision->created_at }}</time><p>{{ __('exhibitions::ui.state_'.$revision->reason) }}</p></div></li>
        @empty
            <li><span></span><div><strong>{{ __('exhibitions::ui.auto_7a456aa718') }}</strong><p>{{ __('exhibitions::ui.auto_6f6e929a98') }}</p></div></li>
        @endforelse
    </ol>
</aside>
</div>
</div>
</main>
</x-frontend-layout>
