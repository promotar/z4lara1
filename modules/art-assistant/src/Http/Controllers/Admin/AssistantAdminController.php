<?php

namespace Modules\ArtAssistant\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Modules\ArtAssistant\Services\LlmClient;
use Modules\ArtAssistant\Support\SecretBox;
use Modules\ArtAssistant\Support\Settings;

final class AssistantAdminController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function index(): View
    {
        $current = $this->settings->current();

        $sessions = DB::table('art_assistant_sessions as s')
            ->leftJoin('users as u', 'u.id', '=', 's.core_user_id')
            ->select('s.*', 'u.name as artist_name', 'u.display_name as artist_display_name')
            ->orderByDesc('s.id')
            ->limit(6)
            ->get();

        return view('art-assistant::admin.index', [
            'settings' => $current,
            'maskedKey' => SecretBox::mask($this->settings->apiKey()),
            'sessions' => $sessions,
            'canUseAssistant' => auth()->check() && app(\Modules\ArtAssistant\Services\ArtistContext::class)->canUse((int) auth()->id()),
            'counts' => [
                'total' => DB::table('art_assistant_sessions')->count(),
                'active' => DB::table('art_assistant_sessions')->where('state', 'active')->count(),
                'completed' => DB::table('art_assistant_sessions')->where('state', 'completed')->count(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'base_url' => ['required', 'string', 'max:255'],
            'model' => ['required', 'string', 'max:160'],
            'vision_model' => ['nullable', 'string', 'max:160'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_key' => ['nullable', 'boolean'],
            'temperature' => ['required', 'numeric', 'min:0', 'max:2'],
            'max_tokens' => ['required', 'integer', 'min:256', 'max:65536'],
            'max_upload_kb' => ['required', 'integer', 'min:1024', 'max:51200'],
            'display_max_px' => ['required', 'integer', 'min:600', 'max:6000'],
            'thumb_max_px' => ['required', 'integer', 'min:200', 'max:2000'],
        ]);

        $data['enabled'] = $request->boolean('enabled');

        $this->settings->update($data);

        return back()->with('status', __('art-assistant::admin.saved'));
    }

    public function test(): RedirectResponse
    {
        try {
            $client = LlmClient::fromSettings($this->settings);
            $text = $client->text([
                ['role' => 'user', 'content' => 'Reply with the single word: OK'],
            ], ['max_tokens' => 128]);

            $message = __('art-assistant::admin.test_ok', ['model' => $client->model(), 'reply' => mb_substr(trim($text), 0, 40)]);
        } catch (\Throwable $exception) {
            return back()->with('error', __('art-assistant::admin.test_failed').' '.$exception->getMessage());
        }

        return back()->with('status', $message);
    }

    public function sessions(Request $request): View
    {
        $state = (string) $request->query('state', '');
        $query = DB::table('art_assistant_sessions as s')
            ->leftJoin('users as u', 'u.id', '=', 's.core_user_id')
            ->select('s.*', 'u.name as artist_name', 'u.display_name as artist_display_name')
            ->orderByDesc('s.id');

        if (in_array($state, ['active', 'completed', 'cancelled'], true)) {
            $query->where('s.state', $state);
        }

        return view('art-assistant::admin.sessions', [
            'sessions' => $query->paginate(25)->withQueryString(),
            'state' => $state,
            'counts' => [
                'all' => DB::table('art_assistant_sessions')->count(),
                'active' => DB::table('art_assistant_sessions')->where('state', 'active')->count(),
                'completed' => DB::table('art_assistant_sessions')->where('state', 'completed')->count(),
                'cancelled' => DB::table('art_assistant_sessions')->where('state', 'cancelled')->count(),
            ],
        ]);
    }

    public function showSession(string $session): View
    {
        $row = DB::table('art_assistant_sessions')->where('public_id', $session)->first();
        abort_if($row === null, 404);

        $messages = DB::table('art_assistant_messages')->where('session_id', $row->id)->orderBy('id')->get();
        $answers = json_decode((string) $row->answers, true) ?: [];
        $artist = DB::table('users')->where('id', $row->core_user_id)->first();
        $artwork = $row->artwork_public_id
            ? DB::table('exhibition_artworks')->where('public_id', $row->artwork_public_id)->first(['public_id', 'title', 'state'])
            : null;

        return view('art-assistant::admin.session', [
            'session' => $row,
            'messages' => $messages,
            'answers' => $answers,
            'analysis' => json_decode((string) $row->analysis, true) ?: [],
            'artistName' => trim((string) ($artist->display_name ?? '')) !== ''
                ? (string) $artist->display_name
                : (string) ($artist->name ?? ''),
            'artwork' => $artwork,
        ]);
    }
}
