<?php

namespace Modules\Chat\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\Chat\Services\OpenAiClient;
use Modules\Chat\Services\SyncRunner;
use Modules\Chat\Support\ChatSettings;
use Throwable;

final class ChatAdminController extends Controller
{
    public function __construct(private readonly ChatSettings $settings) {}

    public function index(): View
    {
        $settings = $this->settings->current();

        return view('chat::admin.settings', [
            'settings' => $settings,
            'maskedKey' => $this->settings->maskedKey(),
            'maskedEmbeddingKey' => $this->settings->maskedEmbeddingKey(),
            'maskedVectorToken' => $this->settings->maskedVectorToken(),
            'sourcesCount' => DB::table('chat_sources')->count(),
            'lastSync' => $settings['last_content_sync_at'] ?? null,
            'syncError' => $settings['content_sync_error'] ?? null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'chat_name' => ['nullable', 'string', 'max:120'],
            'welcome_message' => ['nullable', 'string', 'max:2000'],
            'placeholder' => ['nullable', 'string', 'max:160'],
            'accent_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'position' => ['nullable', 'in:right,left'],
            'base_url' => ['nullable', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_key' => ['nullable', 'boolean'],
            'model' => ['nullable', 'string', 'max:160'],
            'reasoning_effort' => ['nullable', 'string', 'max:10'],
            'max_tokens_per_reply' => ['nullable', 'integer', 'min:32', 'max:8192'],
            'session_token_limit' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:2'],
            'system_prompt' => ['nullable', 'string', 'max:5000'],
            'max_history' => ['nullable', 'integer', 'min:0', 'max:50'],
            'max_input_chars' => ['nullable', 'integer', 'min:200', 'max:20000'],
            'rate_limit' => ['nullable', 'integer', 'min:1', 'max:300'],
            'sources_enabled' => ['nullable', 'boolean'],
            'embedding_model' => ['nullable', 'string', 'max:160'],
            'retrieval_top_k' => ['nullable', 'integer', 'min:1', 'max:20'],
            'min_similarity' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'tool_mode' => ['nullable', 'boolean'],
            'agent_prompt' => ['nullable', 'string', 'max:5000'],
            'planner_prompt' => ['nullable', 'string', 'max:5000'],
            'max_tool_iterations' => ['nullable', 'integer', 'min:1', 'max:5'],
            'sync_blog' => ['nullable', 'boolean'],
            'sync_courses' => ['nullable', 'boolean'],
            'sync_pages' => ['nullable', 'boolean'],
            'sync_products' => ['nullable', 'boolean'],
            'sync_artworks' => ['nullable', 'boolean'],
            'embedding_base_url' => ['nullable', 'string', 'max:255'],
            'embedding_api_key' => ['nullable', 'string', 'max:500'],
            'clear_embedding_key' => ['nullable', 'boolean'],
            'vector_bridge_url' => ['nullable', 'string', 'max:255'],
            'vector_bridge_token' => ['nullable', 'string', 'max:500'],
            'clear_vector_token' => ['nullable', 'boolean'],
        ]);

        $data['enabled'] = $request->boolean('enabled');
        $data['sources_enabled'] = $request->boolean('sources_enabled');
        $data['tool_mode'] = $request->boolean('tool_mode');
        $data['clear_key'] = $request->boolean('clear_key');
        $data['sync_blog'] = $request->boolean('sync_blog');
        $data['sync_courses'] = $request->boolean('sync_courses');
        $data['sync_pages'] = $request->boolean('sync_pages');
        $data['sync_products'] = $request->boolean('sync_products');
        $data['sync_artworks'] = $request->boolean('sync_artworks');
        $data['clear_embedding_key'] = $request->boolean('clear_embedding_key');
        $data['clear_vector_token'] = $request->boolean('clear_vector_token');

        $this->settings->update($data);

        return back()->with('status', __('chat::admin.saved'));
    }

    public function syncContent(Request $request, SyncRunner $runner): RedirectResponse
    {
        $only = (string) $request->input('only', 'all');
        if (! in_array($only, ['all', 'blog', 'lms', 'pages', 'products', 'artworks'], true)) {
            $only = 'all';
        }

        $started = $runner->run($only);

        return back()->with(
            $started ? 'status' : 'error',
            $started ? __('chat::admin.sync_started') : __('chat::admin.sync_failed'),
        );
    }

    public function test(): RedirectResponse
    {
        try {
            $settings = $this->settings->current();
            $client = OpenAiClient::fromSettings($settings);
            $result = $client->chat([
                ['role' => 'system', 'content' => 'Reply with the single word: OK'],
                ['role' => 'user', 'content' => 'ping'],
            ], 128, 0.2, (string) ($settings['reasoning_effort'] ?? ''));

            return back()->with('status', __('chat::admin.test_ok', [
                'model' => $client->model(),
                'reply' => mb_substr($result['content'], 0, 60),
            ]));
        } catch (Throwable $exception) {
            return back()->with('error', __('chat::admin.test_failed', [
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]));
        }
    }
}
