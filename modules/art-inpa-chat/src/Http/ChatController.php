<?php

namespace Modules\ArtInpaChat\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ArtInpaChat\{AgentCatalog, ChatService, ConversationStore, Identity, Quota, Settings, TokenCounter};

final class ChatController
{
    public function __construct(private readonly ChatService $service, private readonly ConversationStore $chats, private readonly Quota $quota) {}

    private function actor(Request $request): Identity
    {
        return $request->attributes->get('chat_actor');
    }

    public function state(Request $request): mixed
    {
        $actor = $this->actor($request);
        return response()->json([
            'identity' => $actor->id, 'authenticated' => $actor->userId !== null,
            'csrf_token' => csrf_token(), 'ready' => app(Settings::class)->ready(),
            'agents' => AgentCatalog::all($actor), 'chats' => $this->chats->listing($actor),
            'custom_instructions' => $actor->userId !== null ? $this->quota->profile($actor->userId)->custom_instructions : '',
            'quota' => $actor->userId !== null ? $this->quota->summary($actor->userId) : ['guest_remaining' => max(0, 3 - $this->chats->guest($actor)['used'])],
            'login_url' => route('login', [], false), 'message_token_limit' => 5000, 'tokenizer' => 'cl100k_base',
        ]);
    }

    public function conversations(Request $request): mixed
    {
        $v = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        return response()->json($this->chats->listing($this->actor($request), (int) ($v['page'] ?? 1)));
    }

    public function create(Request $request): mixed
    {
        $v = $request->validate(['agent_id' => ['required', 'string', 'max:64']]);
        $actor = $this->actor($request);
        return response()->json($this->service->synchronized($actor, fn () => $this->chats->create($actor, $v['agent_id'])), 201);
    }

    public function rename(Request $request, string $chat): mixed
    {
        $v = $request->validate(['title' => ['required', 'string', 'max:160']]);
        $actor = $this->actor($request);
        $this->service->synchronized($actor, fn () => $this->chats->update($actor, $chat, ['title' => $v['title']]));
        return response()->json(['ok' => true]);
    }

    public function send(Request $request): mixed
    {
        $v = $request->validate([
            'chat_id' => ['required', 'uuid'], 'request_id' => ['required', 'uuid'],
            'message' => ['required', 'string', 'max:30000'], 'search_history' => ['sometimes', 'boolean'],
        ]);
        return response()->json($this->service->send($this->actor($request), $v));
    }

    public function history(Request $request, string $chat): mixed
    {
        $v = $request->validate(['page' => ['required', 'integer', 'min:1', 'max:100000'],
            'snapshot_max_message_id' => ['nullable', 'string', 'regex:/^[0-9]{1,20}$/']]);
        $v['page'] = (int) $v['page'];
        abort_if($v['page'] > 1 && empty($v['snapshot_max_message_id']), 422, 'snapshot_max_message_id is required.');
        return response()->json($this->service->history($this->actor($request), $chat, $v));
    }

    public function pending(Request $request, string $chat): mixed
    {
        $actor = $this->actor($request);
        $this->chats->owned($actor, $chat);
        return response()->json(['pending' => $this->service->pending($actor, $chat)]);
    }

    public function preferences(Request $request): mixed
    {
        abort_unless($request->user(), 401);
        $v = $request->validate(['custom_instructions' => ['nullable', 'string', 'max:250']]);
        $this->quota->profile((int) $request->user()->id);
        DB::table('art_chat_profiles')->where('user_id', $request->user()->id)
            ->update(['custom_instructions' => $v['custom_instructions'] ?? '', 'updated_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function tokens(Request $request): mixed
    {
        $v = $request->validate(['message' => ['nullable', 'string', 'max:30000']]);
        return response()->json(['tokens' => app(TokenCounter::class)->count($v['message'] ?? ''), 'limit' => 5000]);
    }
}
