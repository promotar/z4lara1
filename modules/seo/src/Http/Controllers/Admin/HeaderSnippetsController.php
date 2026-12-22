<?php

namespace Modules\Seo\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Seo\Models\SeoHeaderSnippet;
use Modules\Seo\Services\HeaderSnippetTargetSearch;
use Modules\Seo\Services\SeoSiteResolver;

final class HeaderSnippetsController extends Controller
{
    public function index(SeoSiteResolver $sites): View
    {
        $snippets = SeoHeaderSnippet::query()
            ->where('site_id', $sites->id())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('seo::admin.header-snippets', compact('snippets'));
    }

    public function create(): View
    {
        $snippet = new SeoHeaderSnippet([
            'is_active' => true,
            'show_on' => 'all',
            'sort_order' => 0,
            'targets' => [],
        ]);

        return view('seo::admin.header-snippets-form', compact('snippet'));
    }

    public function store(Request $request, SeoSiteResolver $sites): RedirectResponse
    {
        $data = $this->validated($request);
        $siteId = $sites->id();

        SeoHeaderSnippet::query()->create(array_merge($data, [
            'site_id' => $siteId,
            'created_by' => $request->user()?->id,
            'updated_by' => $request->user()?->id,
        ]));

        return redirect()
            ->route('admin.plugins.seo.header-snippets.index')
            ->with('status', __('seo::ui.header_snippet_saved'));
    }

    public function edit(SeoHeaderSnippet $snippet, SeoSiteResolver $sites): View
    {
        $this->assertSite($snippet, $sites);

        return view('seo::admin.header-snippets-form', compact('snippet'));
    }

    public function update(Request $request, SeoHeaderSnippet $snippet, SeoSiteResolver $sites): RedirectResponse
    {
        $this->assertSite($snippet, $sites);
        $data = $this->validated($request);

        $snippet->fill(array_merge($data, ['updated_by' => $request->user()?->id]))->save();

        return redirect()
            ->route('admin.plugins.seo.header-snippets.index')
            ->with('status', __('seo::ui.header_snippet_saved'));
    }

    public function destroy(SeoHeaderSnippet $snippet, SeoSiteResolver $sites): RedirectResponse
    {
        $this->assertSite($snippet, $sites);
        $snippet->delete();

        return redirect()
            ->route('admin.plugins.seo.header-snippets.index')
            ->with('status', __('seo::ui.header_snippet_deleted'));
    }

    public function toggle(SeoHeaderSnippet $snippet, SeoSiteResolver $sites): RedirectResponse
    {
        $this->assertSite($snippet, $sites);
        $snippet->is_active = ! $snippet->is_active;
        $snippet->save();

        return back()->with('status', __('seo::ui.header_snippet_saved'));
    }

    public function pages(Request $request, HeaderSnippetTargetSearch $search): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'kind' => ['nullable', 'in:all,content,route,path'],
        ]);

        return response()->json([
            'results' => $search->search((string) ($data['q'] ?? ''), (string) ($data['kind'] ?? 'all')),
        ]);
    }

    private function assertSite(SeoHeaderSnippet $snippet, SeoSiteResolver $sites): void
    {
        abort_if((int) $snippet->site_id !== $sites->id(), 404);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50000'],
            'is_active' => ['nullable', 'boolean'],
            'show_on' => ['required', 'in:all,selected'],
            'sort_order' => ['nullable', 'integer', 'min:-1000', 'max:10000'],
            'targets' => ['nullable', 'string', 'max:200000'],
        ]);

        $showOn = (string) $data['show_on'];
        $targets = [];
        if ($showOn === 'selected') {
            $raw = trim((string) ($data['targets'] ?? ''));
            $decoded = $raw === '' ? [] : json_decode($raw, true);
            if (! is_array($decoded)) {
                throw ValidationException::withMessages(['targets' => __('seo::ui.header_snippet_targets_invalid')]);
            }
            $targets = $this->normalizeTargets($decoded);
            if ($targets === []) {
                throw ValidationException::withMessages(['targets' => __('seo::ui.header_snippet_targets_required')]);
            }
        }

        return [
            'name' => trim((string) $data['name']),
            'code' => (string) $data['code'],
            'is_active' => (bool) ($data['is_active'] ?? false),
            'show_on' => $showOn,
            'targets' => $showOn === 'selected' ? $targets : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    /** @param array<int, mixed> $items @return list<array<string, mixed>> */
    private function normalizeTargets(array $items): array
    {
        $result = [];
        $seen = [];
        foreach (array_slice($items, 0, 300) as $item) {
            if (is_string($item)) {
                if (str_starts_with($item, 'route:')) {
                    $item = ['kind' => 'route', 'value' => substr($item, 6)];
                } elseif (str_starts_with($item, 'path:')) {
                    $item = ['kind' => 'path', 'value' => substr($item, 5)];
                } else {
                    continue;
                }
            }
            if (! is_array($item)) {
                continue;
            }
            $kind = (string) ($item['kind'] ?? '');

            if ($kind === 'route') {
                $value = trim((string) ($item['value'] ?? ''));
                if ($value === '' || preg_match('/^[A-Za-z0-9_.-]{1,191}$/', $value) !== 1) {
                    continue;
                }
                if (! Route::has($value)) {
                    continue;
                }
                $key = 'route:'.$value;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $result[] = [
                    'kind' => 'route',
                    'value' => $value,
                    'label' => $this->cleanLabel($item['label'] ?? $value) ?: $value,
                    'path' => $this->cleanPath($item['path'] ?? null),
                ];
                continue;
            }

            if ($kind === 'content') {
                $type = trim((string) ($item['type'] ?? ''));
                $id = (int) ($item['id'] ?? 0);
                if ($type === '' || preg_match('/^[a-z0-9_-]{1,80}$/i', $type) !== 1 || $id <= 0) {
                    continue;
                }
                $key = 'content:'.$type.':'.$id;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $result[] = [
                    'kind' => 'content',
                    'type' => $type,
                    'id' => $id,
                    'label' => $this->cleanLabel($item['label'] ?? '') ?: ('#'.$id),
                    'path' => $this->cleanPath($item['path'] ?? null),
                    'url' => $this->cleanUrl($item['url'] ?? null),
                ];
                continue;
            }

            if ($kind === 'path') {
                $value = $this->cleanPath($item['value'] ?? $item['path'] ?? null);
                if ($value === null) {
                    continue;
                }
                $key = 'path:'.$value;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $result[] = [
                    'kind' => 'path',
                    'value' => $value,
                    'label' => $this->cleanLabel($item['label'] ?? $value) ?: $value,
                ];
            }
        }

        return $result;
    }

    private function cleanLabel(mixed $value): ?string
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)) ?? (string) $value);

        return $value === '' ? null : mb_substr($value, 0, 255, 'UTF-8');
    }

    private function cleanPath(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('#^https?://#i', $value) === 1) {
            $parsed = parse_url($value, PHP_URL_PATH);
            $value = is_string($parsed) ? $parsed : '';
        }
        if ($value === '' || ! str_starts_with($value, '/')) {
            return null;
        }
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', '', $value) ?? $value;
        if (str_contains($value, '..') || mb_strlen($value, 'UTF-8') > 2048) {
            return null;
        }

        return $value;
    }

    private function cleanUrl(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '' || preg_match('#^https?://#i', $value) !== 1 || mb_strlen($value, 'UTF-8') > 2048) {
            return null;
        }

        return $value;
    }
}
