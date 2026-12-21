<?php

namespace Modules\Chat\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Persistent, owner-only conversation history for signed-in users. Guests never
 * reach this service; their memory stays in the session.
 */
final class ChatHistoryService
{
    /** @return list<array{id:int,title:string,updated_at:?string}> */
    public function conversations(int $userId): array
    {
        if (! Schema::hasTable('ai_conversations')) {
            return [];
        }

        return DB::table('ai_conversations')
            ->where('user_id', $userId)
            ->where('plugin', 'chat')
            ->orderByDesc('updated_at')
            ->limit(40)
            ->get(['id', 'title', 'updated_at'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'title' => trim((string) ($row->title ?? '')) ?: __('chat::front.new_chat'),
                'updated_at' => $row->updated_at !== null ? (string) $row->updated_at : null,
            ])
            ->values()
            ->all();
    }

    public function findOwned(int $conversationId, int $userId): ?object
    {
        if ($conversationId <= 0 || ! Schema::hasTable('ai_conversations')) {
            return null;
        }

        return DB::table('ai_conversations')
            ->where('id', $conversationId)
            ->where('user_id', $userId)
            ->where('plugin', 'chat')
            ->first();
    }

    /** @return list<array{role:string,content:string}> */
    public function messages(int $conversationId, int $userId, int $limit = 40): array
    {
        if ($conversationId <= 0 || ! Schema::hasTable('ai_messages')) {
            return [];
        }

        $rows = DB::table('ai_messages')
            ->where('conversation_id', $conversationId)
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit(max(1, $limit))
            ->get(['role', 'content'])
            ->reverse()
            ->values();

        $messages = [];
        foreach ($rows as $row) {
            $role = (string) ($row->role ?? '');
            $content = trim((string) ($row->content ?? ''));

            if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }

        return $messages;
    }

    public function create(int $userId, string $title = ''): int
    {
        if (! Schema::hasTable('ai_conversations')) {
            return 0;
        }

        return (int) DB::table('ai_conversations')->insertGetId([
            'user_id' => $userId,
            'plugin' => 'chat',
            'title' => $title !== '' ? mb_substr($title, 0, 120) : null,
            'metadata' => json_encode(['source' => 'chat-widget'], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param array<string,mixed> $metadata */
    public function append(int $conversationId, int $userId, string $role, string $content, array $metadata = []): void
    {
        if ($conversationId <= 0 || ! Schema::hasTable('ai_messages')) {
            return;
        }

        DB::table('ai_messages')->insert([
            'conversation_id' => $conversationId,
            'user_id' => $userId,
            'role' => $role,
            'intent' => null,
            'content' => $content,
            'attachments' => null,
            'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ai_conversations')->where('id', $conversationId)->update(['updated_at' => now()]);
    }

    public function setTitle(int $conversationId, string $title): void
    {
        if ($conversationId <= 0 || ! Schema::hasTable('ai_conversations')) {
            return;
        }

        DB::table('ai_conversations')->where('id', $conversationId)->update([
            'title' => mb_substr($title, 0, 120),
            'updated_at' => now(),
        ]);
    }
}
