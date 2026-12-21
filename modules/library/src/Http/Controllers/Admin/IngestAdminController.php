<?php

namespace Modules\Library\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Library\Services\AiConfig;
use Modules\Library\Services\JobRunner;
use Modules\Library\Services\Vector\VectorStoreFactory;
use Modules\Library\Support\IngestSettings;
use Modules\Library\Support\SecretBox;

final class IngestAdminController extends Controller
{
    public function __construct(
        private readonly AiConfig $ai,
        private readonly IngestSettings $settings,
        private readonly JobRunner $runner,
        private readonly VectorStoreFactory $vectors,
    ) {}

    public function index(): View
    {
        $stages = $this->ai->all();
        $masked = [];
        foreach ($stages as $stage => $config) {
            $masked[$stage] = SecretBox::mask($config['api_key'] ?? null);
        }

        return view('library::admin.ingest.settings', [
            'stages' => $stages,
            'maskedKeys' => $masked,
            'ingest' => $this->settings->current(),
            'vectorHealth' => $this->vectors->make()->health(),
            'recentJobs' => DB::table('library_ingest_jobs')->orderByDesc('id')->limit(8)->get(),
            'queued' => DB::table('library_ingest_jobs')->where('status', 'queued')->count(),
            'failed' => DB::table('library_ingest_jobs')->where('status', 'failed')->count(),
            'chunks' => DB::table('library_chunks')->count(),
            'embedded' => DB::table('library_chunks')->where('embedded', true)->count(),
            'books' => DB::table('library_books')->orderBy('sort_order')->orderBy('title')->get(['slug', 'title']),
            'maskedToken' => SecretBox::mask($this->settings->vectorToken()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->settings->update([
            'enabled' => $request->boolean('enabled'),
            'publish_status' => (string) $request->input('publish_status', 'draft'),
            'auto_create_book' => $request->boolean('auto_create_book'),
            'auto_create_chapter' => $request->boolean('auto_create_chapter'),
            'default_book_slug' => (string) $request->input('default_book_slug', ''),
            'max_text_chars' => (int) $request->input('max_text_chars', 200000),
            'vector_driver' => (string) $request->input('vector_driver', 'bridge'),
            'vector_bridge_url' => (string) $request->input('vector_bridge_url', ''),
            'vector_bridge_token' => (string) $request->input('vector_bridge_token', ''),
            'vector_collection' => (string) $request->input('vector_collection', 'library'),
            'embedding_model' => (string) $request->input('embedding_model', 'ollama/bge-m3'),
            'embedding_dims' => (int) $request->input('embedding_dims', 1024),
            'allowed_hosts' => (string) $request->input('allowed_hosts', ''),
        ]);

        foreach (AiConfig::STAGES as $stage) {
            $data = (array) $request->input('stages.'.$stage, []);
            $this->ai->save($stage, [
                'base_url' => (string) ($data['base_url'] ?? ''),
                'model' => (string) ($data['model'] ?? ''),
                'api_key' => (string) ($data['api_key'] ?? ''),
                'clear_key' => ! empty($data['clear_key']),
                'is_active' => ! empty($data['is_active']),
                'options' => [
                    'temperature' => $data['temperature'] ?? null,
                    'max_tokens' => $data['max_tokens'] ?? null,
                    'timeout' => $data['timeout'] ?? null,
                    'reasoning_effort' => $data['reasoning_effort'] ?? null,
                ],
            ]);
        }

        return back()->with('status', __('library::admin.settings_saved'));
    }

    public function test(Request $request): RedirectResponse
    {
        $stage = (string) $request->input('stage');
        $result = $this->ai->test($stage);

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function testVector(): RedirectResponse
    {
        $result = $this->vectors->make()->health();

        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function jobs(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $query = DB::table('library_ingest_jobs')->orderByDesc('id');

        if ($status !== '' && in_array($status, ['queued', 'processing', 'done', 'failed'], true)) {
            $query->where('status', $status);
        }

        return view('library::admin.ingest.jobs', [
            'jobs' => $query->paginate(25)->withQueryString(),
            'status' => $status,
        ]);
    }

    public function showJob(string $job): View
    {
        $row = DB::table('library_ingest_jobs')->where('public_id', $job)->first();
        abort_if($row === null, 404);

        $book = $row->book_id !== null ? DB::table('library_books')->where('id', $row->book_id)->first() : null;
        $chapter = $row->chapter_id !== null ? DB::table('library_chapters')->where('id', $row->chapter_id)->first() : null;
        $lesson = $row->lesson_id !== null ? DB::table('library_lessons')->where('id', $row->lesson_id)->first() : null;

        return view('library::admin.ingest.job', [
            'job' => $row,
            'book' => $book,
            'chapter' => $chapter,
            'lesson' => $lesson,
            'payload' => json_decode((string) $row->payload, true),
            'metadata' => json_decode((string) $row->metadata, true),
        ]);
    }

    public function retryJob(string $job): RedirectResponse
    {
        $row = DB::table('library_ingest_jobs')->where('public_id', $job)->first();
        abort_if($row === null, 404);

        if ((string) $row->status === 'processing') {
            return back()->with('error', __('library::admin.ingest_job_busy'));
        }

        DB::table('library_ingest_jobs')->where('id', $row->id)->update([
            'status' => 'queued',
            'stage' => 'queued',
            'error' => null,
            'finished_at' => null,
            'updated_at' => now(),
        ]);

        $this->runner->dispatch((int) $row->id);

        return back()->with('status', __('library::admin.ingest_job_queued'));
    }

    public function runQueued(): RedirectResponse
    {
        $jobs = DB::table('library_ingest_jobs')->where('status', 'queued')->orderBy('id')->limit(10)->get();
        $count = 0;

        foreach ($jobs as $job) {
            if ($this->runner->dispatch((int) $job->id)) {
                $count++;
            }
        }

        return back()->with('status', __('library::admin.ingest_dispatched', ['count' => $count]));
    }

    public function indexAll(): RedirectResponse
    {
        $started = $this->runner->spawn('library:index', [], 'index-all');

        return back()->with(
            $started ? 'status' : 'error',
            $started ? __('library::admin.ingest_index_started') : __('library::admin.ingest_spawn_failed'),
        );
    }

    public function normalizeOrder(): RedirectResponse
    {
        $started = $this->runner->spawn('library:normalize-order', [], 'normalize-order');

        return back()->with(
            $started ? 'status' : 'error',
            $started ? __('library::admin.ingest_order_started') : __('library::admin.ingest_spawn_failed'),
        );
    }

    public function rearchiveAll(): RedirectResponse
    {
        $started = $this->runner->spawn('library:rearchive', [], 'rearchive-all');

        return back()->with(
            $started ? 'status' : 'error',
            $started ? __('library::admin.ingest_rearchive_started') : __('library::admin.ingest_spawn_failed'),
        );
    }
}
