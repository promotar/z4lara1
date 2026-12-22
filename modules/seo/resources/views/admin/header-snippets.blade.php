<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('seo::ui.header_snippets') }}</h2>
            <a href="{{ route('admin.plugins.seo.header-snippets.create') }}" class="rounded-md bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-800">{{ __('seo::ui.add_header_snippet') }}</a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-6 px-4 sm:px-6 lg:px-8">
            @if (session('status'))
                <div class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>
            @endif

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                @if ($snippets->isEmpty())
                    <p class="px-4 py-6 text-sm text-gray-500">{{ __('seo::ui.header_snippet_no_records') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="seo-hs-table min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-start font-semibold text-gray-600">{{ __('seo::ui.header_snippet_name') }}</th>
                                    <th class="px-4 py-3 text-start font-semibold text-gray-600">{{ __('seo::ui.header_snippet_code') }}</th>
                                    <th class="px-4 py-3 text-start font-semibold text-gray-600">{{ __('seo::ui.header_snippet_pages') }}</th>
                                    <th class="px-4 py-3 text-start font-semibold text-gray-600">{{ __('seo::ui.status') }}</th>
                                    <th class="px-4 py-3 text-start font-semibold text-gray-600">{{ __('seo::ui.header_snippet_sort_order') }}</th>
                                    <th class="px-4 py-3 text-end font-semibold text-gray-600">{{ __('seo::ui.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($snippets as $snippet)
                                    <tr>
                                        <td class="px-4 py-3 align-top">
                                            <strong class="font-semibold text-gray-900">{{ $snippet->name }}</strong>
                                        </td>
                                        <td class="px-4 py-3 align-top">
                                            <code class="seo-hs-code-preview">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', trim((string) $snippet->code)) ?? '', 90) }}</code>
                                        </td>
                                        <td class="px-4 py-3 align-top">
                                            @if ($snippet->show_on === 'all')
                                                <span class="rounded-full bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-800">{{ __('seo::ui.header_snippet_all_pages_label') }}</span>
                                            @else
                                                @php $targets = is_array($snippet->targets) ? $snippet->targets : []; @endphp
                                                <div class="seo-hs-target-chips">
                                                    @foreach (array_slice($targets, 0, 3) as $target)
                                                        @php
                                                            $label = is_array($target)
                                                                ? ($target['label'] ?? ($target['value'] ?? (($target['type'] ?? '') . ' #' . ($target['id'] ?? ''))))
                                                                : (string) $target;
                                                        @endphp
                                                        <span class="seo-hs-target-chip">{{ $label }}</span>
                                                    @endforeach
                                                    @if (count($targets) > 3)
                                                        <span class="seo-hs-target-chip">+{{ count($targets) - 3 }}</span>
                                                    @endif
                                                </div>
                                                <small class="mt-1 block text-xs text-gray-500">{{ __('seo::ui.header_snippet_selected_count', ['count' => count($targets)]) }}</small>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 align-top">
                                            <span class="rounded-full px-2 py-1 text-xs font-semibold {{ $snippet->is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                                                {{ $snippet->is_active ? __('seo::ui.active') : __('seo::ui.inactive') }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 align-top text-gray-700">{{ (int) $snippet->sort_order }}</td>
                                        <td class="px-4 py-3 align-top text-end">
                                            <div class="flex flex-wrap justify-end gap-3">
                                                <form method="POST" action="{{ route('admin.plugins.seo.header-snippets.toggle', $snippet) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="font-semibold text-gray-700 hover:text-gray-950">{{ $snippet->is_active ? __('seo::ui.disable') : __('seo::ui.enable') }}</button>
                                                </form>
                                                <a href="{{ route('admin.plugins.seo.header-snippets.edit', $snippet) }}" class="font-semibold text-gray-700 hover:text-gray-950">{{ __('seo::ui.edit') }}</a>
                                                <form method="POST" action="{{ route('admin.plugins.seo.header-snippets.destroy', $snippet) }}" onsubmit="return confirm('{{ __('seo::ui.header_snippet_delete_confirm') }}');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="font-semibold text-red-600 hover:text-red-800">{{ __('seo::ui.delete') }}</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
