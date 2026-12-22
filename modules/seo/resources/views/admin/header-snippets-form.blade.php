<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ $snippet->exists ? __('seo::ui.edit_header_snippet') : __('seo::ui.add_header_snippet') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-4xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if ($errors->any())
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                    <ul class="list-disc space-y-1 ps-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ $snippet->exists ? route('admin.plugins.seo.header-snippets.update', $snippet) : route('admin.plugins.seo.header-snippets.store') }}" class="seo-hs-form space-y-6 rounded-lg border border-gray-200 bg-white p-6 shadow-sm" data-seo-hs-form>
                @csrf
                @if ($snippet->exists)
                    @method('PATCH')
                @endif

                <div class="seo-hs-grid">
                    <div class="seo-hs-field seo-hs-field--wide">
                        <label for="seo-hs-name" class="block text-sm font-medium text-gray-700">{{ __('seo::ui.header_snippet_name') }}</label>
                        <input id="seo-hs-name" name="name" value="{{ old('name', $snippet->name) }}" maxlength="255" required class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    </div>

                    <div class="seo-hs-field">
                        <label for="seo-hs-show-on" class="block text-sm font-medium text-gray-700">{{ __('seo::ui.header_snippet_show_on') }}</label>
                        <select id="seo-hs-show-on" name="show_on" data-seo-hs-show-on class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            @foreach (['all' => 'header_snippet_all_pages', 'selected' => 'header_snippet_selected_pages'] as $value => $labelKey)
                                <option value="{{ $value }}" @selected(old('show_on', $snippet->show_on ?? 'all') === $value)>{{ __('seo::ui.'.$labelKey) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="seo-hs-field">
                        <label for="seo-hs-sort" class="block text-sm font-medium text-gray-700">{{ __('seo::ui.header_snippet_sort_order') }}</label>
                        <input id="seo-hs-sort" type="number" name="sort_order" value="{{ old('sort_order', $snippet->sort_order ?? 0) }}" min="-1000" max="10000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $snippet->is_active ?? true))>
                    {{ __('seo::ui.header_snippet_active') }}
                </label>

                <div class="seo-hs-field">
                    <label for="seo-hs-code" class="block text-sm font-medium text-gray-700">{{ __('seo::ui.header_snippet_code') }}</label>
                    <textarea id="seo-hs-code" name="code" rows="10" required spellcheck="false" placeholder="{{ __('seo::ui.header_snippet_code_placeholder') }}" class="seo-hs-code mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-sm">{{ old('code', $snippet->code) }}</textarea>
                </div>

                <div class="seo-hs-targets-panel" data-seo-hs-panel data-seo-hs-search-url="{{ route('admin.plugins.seo.header-snippets.pages') }}" data-seo-hs-empty="{{ __('seo::ui.header_snippet_search_empty') }}" data-seo-hs-path-invalid="{{ __('seo::ui.header_snippet_path_invalid') }}" data-seo-hs-remove="{{ __('seo::ui.header_snippet_remove') }}">
                    <label for="seo-hs-targets-raw" class="block text-sm font-medium text-gray-700">{{ __('seo::ui.header_snippet_targets') }}</label>
                    <textarea id="seo-hs-targets-raw" name="targets" rows="3" class="seo-hs-code seo-hs-raw mt-1 block w-full rounded-md border-gray-300 font-mono text-xs shadow-sm">{{ old('targets', json_encode($snippet->targets ?: [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) }}</textarea>

                    <div class="seo-hs-picker">
                        <div class="seo-hs-picker-row">
                            <select data-seo-hs-kind class="rounded-md border-gray-300 text-sm shadow-sm" aria-label="{{ __('seo::ui.header_snippet_search_pages') }}">
                                <option value="all">{{ __('seo::ui.header_snippet_filter_all') }}</option>
                                <option value="content">{{ __('seo::ui.header_snippet_filter_content') }}</option>
                                <option value="route">{{ __('seo::ui.header_snippet_filter_route') }}</option>
                                <option value="path">{{ __('seo::ui.header_snippet_filter_path') }}</option>
                            </select>
                            <input type="text" data-seo-hs-search placeholder="{{ __('seo::ui.header_snippet_search_placeholder') }}" autocomplete="off" class="seo-hs-search rounded-md border-gray-300 text-sm shadow-sm">
                        </div>
                        <div class="seo-hs-selected" data-seo-hs-selected></div>
                        <div class="seo-hs-results" data-seo-hs-results></div>
                        <div class="seo-hs-path-row">
                            <input type="text" data-seo-hs-path placeholder="{{ __('seo::ui.header_snippet_path_placeholder') }}" autocomplete="off" dir="ltr" class="seo-hs-path rounded-md border-gray-300 font-mono text-sm shadow-sm">
                            <button type="button" data-seo-hs-add-path class="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('seo::ui.header_snippet_add_path') }}</button>
                        </div>
                        <p class="seo-hs-error" data-seo-hs-error hidden></p>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <button type="submit" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">{{ __('seo::ui.save') }}</button>
                    <a href="{{ route('admin.plugins.seo.header-snippets.index') }}" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">{{ __('seo::ui.cancel') }}</a>
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
