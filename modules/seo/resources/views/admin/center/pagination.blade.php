@if ($paginator && method_exists($paginator, 'hasPages') && $paginator->hasPages())
    <div class="seoc-pagination">
        @if ($paginator->onFirstPage())
            <span class="seoc-btn seoc-btn--ghost seoc-btn--small is-disabled">{{ __('seo::ui.previous') }}</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.previous') }}</a>
        @endif
        <span class="seoc-muted">{{ __('seo::ui.page_info', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage(), 'total' => $paginator->total()]) }}</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="seoc-btn seoc-btn--ghost seoc-btn--small">{{ __('seo::ui.next') }}</a>
        @else
            <span class="seoc-btn seoc-btn--ghost seoc-btn--small is-disabled">{{ __('seo::ui.next') }}</span>
        @endif
    </div>
@endif
