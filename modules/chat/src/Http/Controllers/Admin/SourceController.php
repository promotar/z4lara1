<?php

namespace Modules\Chat\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Chat\Services\SourceFetcher;
use Modules\Chat\Services\SourceIndexer;
use Modules\Chat\Support\ChatSettings;
use Throwable;

final class SourceController extends Controller
{
    public function __construct(
        private readonly SourceFetcher $fetcher,
        private readonly SourceIndexer $indexer,
        private readonly ChatSettings $settings,
    ) {}

    public function index(): View
    {
        $sources = DB::table('chat_sources')->orderByDesc('id')->get();
        $counts = DB::table('chat_source_chunks')
            ->selectRaw('source_id, COUNT(*) as total')
            ->groupBy('source_id')
            ->pluck('total', 'source_id');

        $settings = $this->settings->current();

        return view('chat::admin.sources.index', [
            'sources' => $sources,
            'chunkCounts' => $counts,
            'lastSync' => $settings['last_content_sync_at'] ?? null,
            'syncError' => $settings['content_sync_error'] ?? null,
            'logs' => DB::table('chat_sync_logs')->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function create(): View
    {
        return view('chat::admin.sources.form', ['source' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        [$values, $ready] = $this->prepare($data);

        $id = DB::table('chat_sources')->insertGetId($values + [
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $source = DB::table('chat_sources')->where('id', $id)->first();
        $result = $ready ? $this->indexer->index($source) : ['chunks' => 0, 'embedded' => 0];

        $message = __('chat::admin.source_saved', ['chunks' => $result['chunks']]);

        if (($values['status'] ?? '') === 'error') {
            return back()->withInput()->with('error', $message.' '.__('chat::admin.fetch_failed', ['error' => $values['error'] ?? '']));
        }

        return redirect()->route('admin.plugins.chat.sources.index')->with('status', $message);
    }

    public function edit(string $source): View
    {
        $row = $this->find($source);

        return view('chat::admin.sources.form', ['source' => $row]);
    }

    public function update(Request $request, string $source): RedirectResponse
    {
        $row = $this->find($source);
        $data = $this->validated($request);
        [$values, $ready] = $this->prepare($data, $row);

        DB::table('chat_sources')->where('id', $row->id)->update($values + ['updated_at' => now()]);

        if ($ready) {
            $this->indexer->index(DB::table('chat_sources')->where('id', $row->id)->first());
        }

        $message = __('chat::admin.source_saved', ['chunks' => $ready ? DB::table('chat_source_chunks')->where('source_id', $row->id)->count() : 0]);

        if (($values['status'] ?? '') === 'error') {
            return back()->withInput()->with('error', $message.' '.__('chat::admin.fetch_failed', ['error' => $values['error'] ?? '']));
        }

        return redirect()->route('admin.plugins.chat.sources.index')->with('status', $message);
    }

    public function destroy(string $source): RedirectResponse
    {
        $row = $this->find($source);

        DB::table('chat_source_chunks')->where('source_id', $row->id)->delete();
        DB::table('chat_sources')->where('id', $row->id)->delete();

        return back()->with('status', __('chat::admin.source_deleted'));
    }

    public function refetch(string $source): RedirectResponse
    {
        $row = $this->find($source);

        if ((string) $row->type !== 'url' || trim((string) $row->url) === '') {
            return back()->with('error', __('chat::admin.url_required'));
        }

        try {
            $text = $this->fetcher->fetch((string) $row->url);
        } catch (Throwable $exception) {
            DB::table('chat_sources')->where('id', $row->id)->update([
                'status' => 'error',
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'updated_at' => now(),
            ]);

            return back()->with('error', __('chat::admin.fetch_failed', ['error' => $exception->getMessage()]));
        }

        DB::table('chat_sources')->where('id', $row->id)->update([
            'content' => $text,
            'status' => 'ready',
            'error' => null,
            'fetched_at' => now(),
            'updated_at' => now(),
        ]);

        $result = $this->indexer->index(DB::table('chat_sources')->where('id', $row->id)->first());

        return back()->with('status', __('chat::admin.source_refetched', ['chunks' => $result['chunks']]));
    }

    public function reindexAll(): RedirectResponse
    {
        $chunks = 0;
        $embedded = 0;

        foreach (DB::table('chat_sources')->where('enabled', true)->get() as $source) {
            $result = $this->indexer->index($source);
            $chunks += $result['chunks'];
            $embedded += $result['embedded'];
        }

        return back()->with('status', __('chat::admin.sources_reindexed', ['chunks' => $chunks, 'embedded' => $embedded]));
    }

    /** @return array<string,mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', 'in:text,url'],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:500000'],
            'url' => ['nullable', 'string', 'max:2000'],
            'enabled' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array{0:array<string,mixed>,1:bool}
     */
    private function prepare(array $data, ?object $existing = null): array
    {
        $type = (string) $data['type'];
        $values = [
            'type' => $type,
            'title' => trim((string) $data['title']),
            'enabled' => (bool) ($data['enabled'] ?? false),
            'status' => 'ready',
            'error' => null,
        ];

        if ($type === 'url') {
            $url = trim((string) ($data['url'] ?? ''));
            $values['url'] = $url;
            $values['content'] = $existing?->content;

            if ($url === '') {
                $values['status'] = 'error';
                $values['error'] = __('chat::admin.url_required');

                return [$values, false];
            }

            try {
                $values['content'] = $this->fetcher->fetch($url);
                $values['fetched_at'] = now();
            } catch (Throwable $exception) {
                $values['status'] = 'error';
                $values['error'] = mb_substr($exception->getMessage(), 0, 500);

                return [$values, false];
            }

            return [$values, true];
        }

        $content = trim((string) ($data['content'] ?? ''));
        $values['url'] = null;
        $values['content'] = $content;

        if ($content === '') {
            $values['status'] = 'error';
            $values['error'] = __('chat::admin.content_required');

            return [$values, false];
        }

        return [$values, true];
    }

    private function find(string $source): object
    {
        $row = DB::table('chat_sources')->where('id', (int) $source)->first();
        abort_if($row === null, 404);

        return $row;
    }
}
