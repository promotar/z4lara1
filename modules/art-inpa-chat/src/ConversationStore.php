<?php

namespace Modules\ArtInpaChat;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ConversationStore
{
    public function __construct(private readonly TransientStore $temporary) {}
    public function guest(Identity $actor): array
    {
        return $this->temporary->get('guest:'.$actor->id, ['used' => 0, 'chats' => []]);
    }
    public function putGuest(Identity $actor, array $state): void
    {
        $this->temporary->put('guest:'.$actor->id, $state, $actor->ttl());
    }
    public function listing(Identity $actor, int $page = 1): array
    {
        if ($actor->userId === null) return ['data' => array_reverse(array_values($this->guest($actor)['chats'])), 'next_page' => null];
        $rows = DB::table('art_chat_conversations')->where('user_id', $actor->userId)
            ->orderByDesc('updated_at')->orderBy('chat_id')->offset(($page - 1) * 30)->limit(31)->get();
        return ['data' => $rows->take(30)->all(), 'next_page' => $rows->count() > 30 ? $page + 1 : null];
    }
    public function owned(Identity $actor, string $chatId): array
    {
        $chat = $actor->userId === null ? ($this->guest($actor)['chats'][$chatId] ?? null)
            : DB::table('art_chat_conversations')->where('user_id', $actor->userId)->where('chat_id', $chatId)->first();
        if (! $chat) throw new ChatError('chat_not_found', 'المحادثة غير متاحة لهذا الحساب.', 404);
        $chat = (array) $chat;
        AgentCatalog::authorize($chat['agent_id'], $actor);
        return $chat;
    }
    public function create(Identity $actor, string $agentId): array
    {
        AgentCatalog::authorize($agentId, $actor);
        $chat = ['chat_id' => (string) Str::uuid(), 'agent_id' => $agentId, 'title' => 'محادثة جديدة',
            'has_messages' => false, 'created_at' => now()->toDateTimeString(), 'updated_at' => now()->toDateTimeString()];
        if ($actor->userId === null) {
            $chat['title'] = 'زائر — محادثة جديدة';
            $state = $this->guest($actor);
            if ($state['used'] >= 3) throw new ChatError('guest_limit', 'استنفدت أسئلتك الثلاثة. سجّل الدخول لتتمكن من المتابعة.', 429);
            foreach ($state['chats'] as $existing) {
                if (! $existing['has_messages'] && $existing['agent_id'] === $agentId) return $existing;
            }
            $state['chats'][$chat['chat_id']] = $chat;
            $this->putGuest($actor, $state);
        } else {
            DB::table('art_chat_conversations')->insert($chat + ['user_id' => $actor->userId]);
        }
        return $chat;
    }
    public function update(Identity $actor, string $chatId, array $values): void
    {
        $this->owned($actor, $chatId);
        $values['updated_at'] = now()->toDateTimeString();
        if ($actor->userId === null) {
            if (isset($values['title']) && ! str_starts_with($values['title'], 'زائر — ')) {
                $values['title'] = 'زائر — '.mb_substr($values['title'], 0, 152);
            }
            $state = $this->guest($actor);
            $state['chats'][$chatId] = array_merge($state['chats'][$chatId], $values);
            $this->putGuest($actor, $state);
        } else {
            DB::table('art_chat_conversations')->where('user_id', $actor->userId)->where('chat_id', $chatId)->update($values);
        }
    }
}
