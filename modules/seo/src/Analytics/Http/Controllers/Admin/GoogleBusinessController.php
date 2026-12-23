<?php

namespace Modules\Seo\Analytics\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Seo\Analytics\Services\GbpPublisher;
use Modules\Seo\Analytics\Services\GoogleBusinessService;
use Modules\Seo\Analytics\Support\GbpSettings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class GoogleBusinessController extends Controller
{
    public function __construct(
        private readonly GbpSettings $settings,
        private readonly GoogleBusinessService $google,
        private readonly GbpPublisher $publisher,
    ) {
    }

    public function index(Request $request): View
    {
        $settings = $this->settings->current();
        $locations = $this->settings->locations();
        $contentType = $request->string('content_type')->toString() === 'product' ? 'product' : 'post';
        $search = trim($request->string('search')->toString());

        if ($contentType === 'post') {
            $query = DB::table('blog_posts');
            $columns = ['id', 'title', 'slug', 'status', 'published_at', 'updated_at'];
            if (Schema::hasColumn('blog_posts', 'featured_image')) {
                $columns[] = 'featured_image';
            }
            $query->select($columns)->where('status', 'published');
            if (Schema::hasColumn('blog_posts', 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            if (Schema::hasColumn('blog_posts', 'visibility')) {
                $query->where(function ($q): void {
                    $q->whereNull('visibility')->orWhere('visibility', 'public');
                });
            }
            if ($search !== '') {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like): void {
                    $q->where('title', 'like', $like)->orWhere('slug', 'like', $like);
                });
            }
            $rows = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();
        } else {
            $query = DB::table('store_products as p')
                ->join('store_product_translations as t', function ($join): void {
                    $join->on('t.product_id', '=', 'p.id')->on('t.locale', '=', 'p.default_locale');
                })
                ->select([
                    'p.id',
                    't.name as title',
                    't.slug',
                    'p.internal_code',
                    'p.status',
                    'p.published_at',
                    'p.updated_at',
                ])
                ->where('p.status', 'published')
                ->whereIn('p.type_code', ['simple', 'variable', 'digital', 'service']);
            if (Schema::hasColumn('store_products', 'archived_at')) {
                $query->whereNull('p.archived_at');
            }
            if ($search !== '') {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like): void {
                    $q->where('t.name', 'like', $like)
                        ->orWhere('t.slug', 'like', $like)
                        ->orWhere('p.internal_code', 'like', $like);
                });
            }
            $rows = $query->orderByDesc('p.updated_at')->orderByDesc('p.id')->paginate(15)->withQueryString();
        }

        $ids = collect($rows->items())->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $lastPublications = [];
        $publicationCounts = [];
        if ($ids !== [] && Schema::hasTable('analytics_gbp_publications')) {
            $publications = DB::table('analytics_gbp_publications')
                ->where('content_type', $contentType)
                ->whereIn('content_id', $ids)
                ->orderByDesc('id')
                ->get();
            foreach ($publications as $publication) {
                $key = (int) $publication->content_id;
                $publicationCounts[$key] = ($publicationCounts[$key] ?? 0) + 1;
                if (! isset($lastPublications[$key])) {
                    $lastPublications[$key] = $publication;
                }
            }
        }
        foreach ($rows->items() as $row) {
            $row->last_publication = $lastPublications[(int) $row->id] ?? null;
            $row->publication_count = $publicationCounts[(int) $row->id] ?? 0;
        }

        $recentPublications = Schema::hasTable('analytics_gbp_publications')
            ? DB::table('analytics_gbp_publications')->orderByDesc('id')->limit(20)->get()
            : collect();

        return view('analytics::admin.gbp.index', [
            'settings' => $settings,
            'locations' => $locations,
            'contentType' => $contentType,
            'search' => $search,
            'rows' => $rows,
            'recentPublications' => $recentPublications,
            'redirectUri' => $this->google->redirectUri(),
            'configured' => $this->settings->isConfigured(),
        ]);
    }

    public function guide(): View
    {
        return view('analytics::admin.gbp.guide', [
            'redirectUri' => $this->google->redirectUri(),
            'siteOrigin' => rtrim(url('/'), '/'),
            'settings' => $this->settings->current(),
        ]);
    }

    public function guideImage(string $image): BinaryFileResponse
    {
        $allowed = [
            '01-connection',
            '02-account-location',
            '03-manual-publish',
            '04-publications',
        ];
        abort_unless(in_array($image, $allowed, true), 404);
        $path = dirname(__DIR__, 5).'/resources/assets/images/gbp-guide/'.$image.'.webp';
        abort_unless(is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'auto_publish_articles' => ['nullable', 'boolean'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'clear_secret' => ['nullable', 'boolean'],
        ]);

        $this->settings->update([
            'enabled' => $request->boolean('enabled'),
            'auto_publish_articles' => $request->boolean('auto_publish_articles'),
            'client_id' => $data['client_id'] ?? null,
            'client_secret' => $data['client_secret'] ?? null,
            'clear_secret' => $request->boolean('clear_secret'),
        ], $request->user()?->getAuthIdentifier() ? (int) $request->user()->getAuthIdentifier() : null);

        return redirect()->route('admin.plugins.analytics.gbp.index')->with('status', __('analytics::admin.gbp_settings_saved'));
    }

    public function storeLocations(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account_name' => ['nullable', 'string', 'max:191'],
            'locations' => ['nullable', 'array'],
            'locations.*.name' => ['required_with:locations', 'string', 'max:191'],
            'locations.*.title' => ['nullable', 'string', 'max:255'],
            'locations.*.address' => ['nullable', 'string', 'max:500'],
            'location_name' => ['nullable', 'string', 'max:191'],
            'location_title' => ['nullable', 'string', 'max:255'],
        ]);

        $added = 0;
        $accountForSettings = null;
        $accountInput = trim((string) ($data['account_name'] ?? ''));

        try {
            if (! empty($data['locations']) && is_array($data['locations'])) {
                foreach ($data['locations'] as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $name = trim((string) ($item['name'] ?? ''));
                    if ($name === '') {
                        continue;
                    }
                    $location = $this->google->normalizeLocationName($name, $accountInput);
                    if (preg_match('#^(accounts/\d+)/locations/\d+$#', $location, $matches) !== 1) {
                        throw new \RuntimeException(__('analytics::admin.gbp_location_invalid'));
                    }
                    $title = trim((string) ($item['title'] ?? ''));
                    $address = trim((string) ($item['address'] ?? ''));
                    $this->settings->linkLocation($matches[1], $location, $title !== '' ? $title : null, $address !== '' ? $address : null);
                    $accountForSettings = $matches[1];
                    $added++;
                }
            } else {
                $locationValue = trim((string) ($data['location_name'] ?? ''));
                if ($accountInput === '' || $locationValue === '') {
                    throw new \RuntimeException(__('analytics::admin.gbp_location_invalid'));
                }
                $account = $this->google->normalizeAccountName($accountInput);
                $location = $this->google->normalizeLocationName($locationValue, $account);
                if (preg_match('#^(accounts/\d+)/locations/\d+$#', $location, $matches) !== 1) {
                    throw new \RuntimeException(__('analytics::admin.gbp_location_invalid'));
                }
                $title = trim((string) ($data['location_title'] ?? ''));
                $this->settings->linkLocation($matches[1], $location, $title !== '' ? $title : null, null);
                $accountForSettings = $matches[1];
                $added = 1;
            }

            if ($added === 0) {
                throw new \RuntimeException(__('analytics::admin.gbp_no_locations_selected'));
            }
            if ($accountForSettings !== null) {
                $this->settings->rememberAccount($accountForSettings);
            }
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('analytics::admin.gbp_locations_linked', ['count' => $added]));
    }

    public function toggleLocation(int $location): RedirectResponse
    {
        $row = $this->settings->toggleLocation($location);
        if ($row === null) {
            abort(404);
        }

        return back()->with('status', __('analytics::admin.gbp_location_toggled'));
    }

    public function destroyLocation(int $location): RedirectResponse
    {
        if (! $this->settings->deleteLocation($location)) {
            abort(404);
        }

        return back()->with('status', __('analytics::admin.gbp_location_removed'));
    }

    public function connect(): RedirectResponse
    {
        $settings = $this->settings->current(true);
        if (trim((string) ($settings['client_id'] ?? '')) === '' || trim((string) ($settings['client_secret'] ?? '')) === '') {
            return redirect()->route('admin.plugins.analytics.gbp.index')->with('error', __('analytics::admin.gbp_client_required'));
        }
        $state = Str::random(40);
        session(['analytics_gbp_oauth_state' => $state]);
        try {
            return redirect()->away($this->google->authorizationUrl($state));
        } catch (Throwable $e) {
            return redirect()->route('admin.plugins.analytics.gbp.index')->with('error', $e->getMessage());
        }
    }

    public function callback(Request $request): RedirectResponse
    {
        $expectedState = (string) session()->pull('analytics_gbp_oauth_state', '');
        $state = (string) $request->query('state', '');
        if ($expectedState === '' || $state === '' || ! hash_equals($expectedState, $state)) {
            return redirect()->route('admin.plugins.analytics.gbp.index')->with('error', __('analytics::admin.gbp_state_invalid'));
        }
        if ($request->filled('error')) {
            $message = (string) $request->query('error_description', $request->query('error'));
            return redirect()->route('admin.plugins.analytics.gbp.index')->with('error', 'Google: '.$message);
        }
        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return redirect()->route('admin.plugins.analytics.gbp.index')->with('error', __('analytics::admin.gbp_connect_failed'));
        }
        try {
            $this->google->exchangeCode($code);
        } catch (Throwable $e) {
            return redirect()->route('admin.plugins.analytics.gbp.index')->with('error', $e->getMessage());
        }

        return redirect()->route('admin.plugins.analytics.gbp.index')->with('status', __('analytics::admin.gbp_connected'));
    }

    public function disconnect(): RedirectResponse
    {
        $this->google->clearTokens();

        return redirect()->route('admin.plugins.analytics.gbp.index')->with('status', __('analytics::admin.gbp_disconnected'));
    }

    public function accounts(): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $this->google->accounts());
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function locations(Request $request): JsonResponse
    {
        try {
            $account = trim($request->string('account')->toString());
            if ($account === '') {
                throw new \RuntimeException(__('analytics::admin.gbp_account_invalid'));
            }

            return response()->json(['ok' => true] + $this->google->locations($account));
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    public function publish(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'content_type' => ['required', 'in:post,product'],
            'content_id' => ['required', 'integer', 'min:1'],
        ]);
        $contentType = (string) $data['content_type'];
        $contentId = (int) $data['content_id'];
        $userId = $request->user()?->getAuthIdentifier();
        try {
            $result = $this->publisher->publish($contentType, $contentId, 'manual', $userId ? (int) $userId : null);
            $response = back();
            if ($result['published'] > 0) {
                $response = $response->with('status', __('analytics::admin.gbp_published_multi', [
                    'title' => $result['title'],
                    'count' => $result['published'],
                    'total' => $result['total'],
                ]));
            }
            if ($result['failed'] > 0) {
                $response = $response->with('error', __('analytics::admin.gbp_publish_partial', [
                    'count' => $result['failed'],
                    'errors' => implode(' | ', array_slice($result['errors'], 0, 3)),
                ]));
            }
            if ($result['published'] === 0 && $result['failed'] === 0) {
                $response = $response->with('error', __('analytics::admin.gbp_no_locations'));
            }

            return $response;
        } catch (Throwable $e) {
            return back()->with('error', __('analytics::admin.gbp_publish_failed', ['message' => $e->getMessage()]));
        }
    }
}
