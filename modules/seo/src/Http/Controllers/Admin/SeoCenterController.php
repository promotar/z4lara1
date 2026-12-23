<?php

namespace Modules\Seo\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\Core\Localization\PlatformLocale;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Seo\Models\SeoAuditIssue;
use Modules\Seo\Models\SeoAuditRun;
use Modules\Seo\Models\SeoHeaderSnippet;
use Modules\Seo\Models\SeoRedirect;
use Modules\Seo\Models\SeoSchemaTemplate;
use Modules\Seo\Models\SeoSetting;
use Modules\Seo\Models\SeoSitemapChunk;
use Modules\Seo\Models\SeoSitemapRun;
use Modules\Seo\Services\SeoAuditEngine;
use Modules\Seo\Services\SeoContentTypeRegistry;
use Modules\Seo\Services\SeoDefaults;
use Modules\Seo\Services\SeoKeywordExtractor;
use Modules\Seo\Services\SeoModuleSettings;
use Modules\Seo\Services\SeoSiteResolver;
use Throwable;

final class SeoCenterController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $can = static function (string $permission) use ($user): bool {
            if ($permission === '' || $user === null) {
                return true;
            }

            return method_exists($user, 'can') ? $user->can($permission) : true;
        };

        $allTabs = [
            'overview' => ['label' => __('seo::ui.dashboard'), 'permission' => 'seo.view', 'icon' => 'S'],
            'general' => ['label' => __('seo::ui.settings'), 'permission' => 'seo.settings', 'icon' => 'G'],
            'modules' => ['label' => __('seo::ui.modules'), 'permission' => 'seo.settings', 'icon' => 'M'],
            'sitemap' => ['label' => __('seo::ui.sitemap'), 'permission' => 'seo.sitemap', 'icon' => 'P'],
            'schemas' => ['label' => __('seo::ui.schemas'), 'permission' => 'seo.settings', 'icon' => 'J'],
            'redirects' => ['label' => __('seo::ui.redirects'), 'permission' => 'seo.redirects', 'icon' => 'R'],
            'snippets' => ['label' => __('seo::ui.header_snippets'), 'permission' => 'seo.settings', 'icon' => 'H'],
            'audit' => ['label' => __('seo::ui.audit'), 'permission' => 'seo.audit', 'icon' => 'A'],
        ];

        $tabs = array_filter($allTabs, static fn (array $tab): bool => $can($tab['permission']));
        if ($tabs === []) {
            abort(403);
        }

        $tab = trim((string) $request->query('tab', 'overview'));
        if (! isset($tabs[$tab])) {
            $tab = (string) array_key_first($tabs);
        }

        $seoSites = app(SeoSiteResolver::class);
        $siteId = $seoSites->id();

        $data = [
            'tab' => $tab,
            'tabs' => $tabs,
            'siteId' => $siteId,
        ];

        switch ($tab) {
            case 'overview':
                $data += $this->overviewData($siteId);
                break;
            case 'general':
                $data += $this->generalData($siteId);
                break;
            case 'modules':
                $data += $this->modulesData($request);
                break;
            case 'sitemap':
                $data += $this->sitemapData($siteId);
                break;
            case 'schemas':
                $data += $this->schemasData();
                break;
            case 'redirects':
                $data += $this->redirectsData($request);
                break;
            case 'snippets':
                $data += $this->snippetsData($siteId);
                break;
            case 'audit':
                $data += $this->auditData($request, $siteId);
                break;
        }

        return view('seo::admin.center', $data);
    }

    /** @return array<string, mixed> */
    private function overviewData(int $siteId): array
    {
        $counts = ['indexable' => 0, 'active_redirects' => 0, 'open_issues' => 0];
        $sitemap = ['enabled' => true, 'status' => 'never_generated', 'urls' => 0, 'last_generated' => null];
        $issueSummary = collect();

        try {
            $counts['indexable'] = app(SeoContentTypeRegistry::class)->indexableCount();
            $counts['active_redirects'] = SeoRedirect::query()->where('site_id', $siteId)->where('is_active', true)->count();
            $counts['open_issues'] = SeoAuditIssue::query()->where('site_id', $siteId)->where('status', 'open')->count();
            $sitemap['enabled'] = (bool) SeoSetting::valueFor($siteId, 'seo', 'sitemap', 'enabled', '', true);
            $run = SeoSitemapRun::query()->where('site_id', $siteId)->latest('id')->first();
            if ($run !== null) {
                $sitemap['status'] = (string) $run->status;
                $sitemap['urls'] = (int) $run->urls_count;
                $sitemap['last_generated'] = $run->completed_at;
            }
            $issueSummary = SeoAuditIssue::query()
                ->where('site_id', $siteId)
                ->where('status', 'open')
                ->selectRaw('type, count(*) as total')
                ->groupBy('type')
                ->orderByDesc('total')
                ->limit(5)
                ->get();
        } catch (Throwable $exception) {
            report($exception);
        }

        return compact('counts', 'sitemap', 'issueSummary');
    }

    /** @return array<string, mixed> */
    private function generalData(int $siteId): array
    {
        $defaults = app(SeoDefaults::class);
        $disallow = [];
        try {
            $disallow = (array) SeoSetting::valueFor($siteId, 'seo', 'robots', 'disallow', '', []);
        } catch (Throwable $exception) {
            report($exception);
        }

        return [
            'settings' => $defaults->forSite($siteId),
            'robotsDisallow' => implode("\n", array_map('strval', $disallow)),
        ];
    }

    /** @return array<string, mixed> */
    private function modulesData(Request $request): array
    {
        $modules = [];
        $fields = SeoModuleSettings::FIELDS;
        $availableLocales = [];
        $activeLocale = '';
        try {
            $types = app(SeoContentTypeRegistry::class);
            $settings = app(SeoModuleSettings::class);
            $keywords = app(SeoKeywordExtractor::class);
            $locales = app(PlatformLocale::class);
            $availableLocales = $locales->languages();
            $requestedLocale = (string) $request->query('locale', '');
            $activeLocale = $requestedLocale !== '' && array_key_exists($requestedLocale, $availableLocales)
                ? $requestedLocale
                : $locales->defaultCode();
            if (! array_key_exists($activeLocale, $availableLocales)) {
                $activeLocale = (string) array_key_first($availableLocales);
            }

            $groups = collect($types->all())->groupBy('module');
            foreach ($groups as $slug => $definitions) {
                $fieldsByLocale = [];
                foreach (array_keys($availableLocales) as $locale) {
                    $fieldsByLocale[$locale] = $settings->forModule((string) $slug, $locale);
                }
                $sampleKeywords = [];
                $firstType = (string) $definitions->keys()->first();
                try {
                    $sample = $firstType !== '' ? $types->records($firstType)?->first() : null;
                    if ($sample !== null) {
                        $text = implode(' ', array_filter([
                            (string) ($sample->title ?? ''),
                            (string) ($sample->short_description ?? ''),
                            (string) ($sample->seo_description ?? ''),
                            (string) ($sample->meta_description ?? ''),
                            strip_tags((string) ($sample->description ?? $sample->excerpt ?? $sample->content ?? '')),
                        ]));
                        $sampleKeywords = $keywords->extract($text, 3);
                    }
                } catch (Throwable $exception) {
                    report($exception);
                }
                $modules[] = [
                    'slug' => (string) $slug,
                    'label' => $settings->label((string) $slug),
                    'types' => $definitions->pluck('label')->filter()->unique()->values()->all(),
                    'fields' => $fieldsByLocale[$activeLocale] ?? $settings->defaults(),
                    'fields_by_locale' => $fieldsByLocale,
                    'sample_keywords' => $sampleKeywords,
                ];
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return [
            'modules' => $modules,
            'fields' => $fields,
            'locales' => $availableLocales,
            'locale' => $activeLocale,
            'modulesCount' => count($modules),
        ];
    }

    /** @return array<string, mixed> */
    private function sitemapData(int $siteId): array
    {
        $types = app(SeoContentTypeRegistry::class);
        $run = null;
        $chunks = collect();
        $settings = [
            'enabled' => true,
            'max_urls' => (int) config('seo.sitemap.max_urls', 50000),
            'include_images' => false,
            'include_featured_images' => true,
            'exclude_attachments' => true,
            'types' => [],
        ];
        $contentTypes = [];
        try {
            $contentTypes = $types->labels();
            $settings = [
                'enabled' => (bool) SeoSetting::valueFor($siteId, 'seo', 'sitemap', 'enabled', '', true),
                'max_urls' => (int) SeoSetting::valueFor($siteId, 'seo', 'sitemap', 'max_urls', '', config('seo.sitemap.max_urls', 50000)),
                'include_images' => (bool) SeoSetting::valueFor($siteId, 'seo', 'sitemap', 'include_images', '', false),
                'include_featured_images' => (bool) SeoSetting::valueFor($siteId, 'seo', 'sitemap', 'include_featured_images', '', true),
                'exclude_attachments' => (bool) SeoSetting::valueFor($siteId, 'seo', 'sitemap', 'exclude_attachments', '', true),
                'types' => array_merge(
                    $types->defaultSettings(),
                    (array) SeoSetting::valueFor($siteId, 'seo', 'sitemap', 'types', '', []),
                ),
            ];
            $run = SeoSitemapRun::query()->where('site_id', $siteId)->latest('id')->first();
            if ($run !== null) {
                $chunks = SeoSitemapChunk::query()
                    ->where('site_id', $siteId)
                    ->where('run_id', $run->id)
                    ->orderBy('chunk_index')
                    ->get();
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return compact('run', 'chunks', 'settings', 'contentTypes');
    }

    /** @return array<string, mixed> */
    private function schemasData(): array
    {
        $templates = null;
        try {
            $templates = SeoSchemaTemplate::query()
                ->orderByDesc('is_active')
                ->orderByDesc('priority')
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString();
        } catch (Throwable $exception) {
            report($exception);
        }

        return compact('templates');
    }

    /** @return array<string, mixed> */
    private function redirectsData(Request $request): array
    {
        $redirects = null;
        $search = trim((string) $request->query('search', ''));
        try {
            $redirects = SeoRedirect::query()
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('from_path', 'like', '%'.$search.'%')
                            ->orWhere('to_path', 'like', '%'.$search.'%');
                    });
                })
                ->orderByDesc('priority')
                ->orderBy('from_path')
                ->paginate(15)
                ->withQueryString();
        } catch (Throwable $exception) {
            report($exception);
        }

        return compact('redirects', 'search');
    }

    /** @return array<string, mixed> */
    private function snippetsData(int $siteId): array
    {
        $snippets = collect();
        try {
            $snippets = SeoHeaderSnippet::query()
                ->where('site_id', $siteId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        } catch (Throwable $exception) {
            report($exception);
        }

        return compact('snippets');
    }

    /** @return array<string, mixed> */
    private function auditData(Request $request, int $siteId): array
    {
        $issues = null;
        $lastRun = null;
        $lastErrors = 0;
        $lastWarnings = 0;
        $lastUrls = 0;
        $issueSummaries = collect();
        $runs = collect();
        $contentTypes = [];
        $status = trim((string) $request->query('status', 'open'));
        $type = trim((string) $request->query('type', ''));
        $search = trim((string) $request->query('search', ''));

        try {
            $contentTypes = app(SeoContentTypeRegistry::class)->labels();
            $lastRun = SeoSetting::valueFor($siteId, 'seo', 'audit', 'last_run', '', null);
            $lastErrors = (int) SeoSetting::valueFor($siteId, 'seo', 'audit', 'last_errors', '', 0);
            $lastWarnings = (int) SeoSetting::valueFor($siteId, 'seo', 'audit', 'last_warnings', '', 0);
            $lastUrls = (int) SeoSetting::valueFor($siteId, 'seo', 'audit', 'last_urls', '', 0);
            $issueSummaries = SeoAuditIssue::query()
                ->where('site_id', $siteId)
                ->where('status', 'open')
                ->selectRaw('type, count(*) as total')
                ->groupBy('type')
                ->orderByDesc('total')
                ->get();
            $issues = SeoAuditIssue::query()
                ->where('site_id', $siteId)
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($type !== '', fn ($query) => $query->where('type', $type))
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('url', 'like', '%'.$search.'%')
                            ->orWhere('message', 'like', '%'.$search.'%');
                    });
                })
                ->orderByDesc('detected_at')
                ->paginate(15)
                ->withQueryString();
            $runs = SeoAuditRun::query()->where('site_id', $siteId)->orderByDesc('id')->limit(5)->get();
        } catch (Throwable $exception) {
            report($exception);
        }

        return compact(
            'issues', 'issueSummaries', 'contentTypes', 'lastRun', 'lastErrors',
            'lastWarnings', 'runs', 'lastUrls', 'status', 'type', 'search',
        );
    }
}
