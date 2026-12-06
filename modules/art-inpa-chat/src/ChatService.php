<?php

namespace Modules\ArtInpaChat;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ChatService
{
    public function __construct(
        private readonly Settings $settings,
        private readonly TransientStore $temporary,
        private readonly ConversationStore $chats,
        private readonly Quota $quota,
        private readonly TokenCounter $counter,
        private readonly Gateway $gateway,
    ) {}

    public function synchronized(Identity $actor, callable $callback): mixed
    {
        $lock = $this->temporary->lock('actor:'.$actor->id, (int) $this->settings->all()['timeout'] + 90);
        if (! $lock->get()) {
            throw new ChatError('request_in_progress', 'جارٍ تجهيز الرد. انتظر اكتمال الطلب الحالي.', 409, true, 5);
        }
        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    public function pending(Identity $actor, string $chatId): ?array
    {
        $id = $this->temporary->get('pending:'.$actor->id.':'.$chatId);
        $request = $id ? $this->temporary->get('request:'.$actor->id.':'.$id) : null;
        if (! $request || in_array($request['status'], ['done', 'rejected'], true)) return null;
        return [
            'request_id' => $id, 'chat_id' => $chatId,
            'message' => $request['payload']['message'], 'retry_at' => $request['retry_at'] ?? 0,
            'attempts' => $request['attempts'],
            'can_retry' => $request['attempts'] < 5,
            'server_time' => time(),
            'retry_after' => max(0, ($request['retry_at'] ?? 0) - time()),
        ];
    }

    public function send(Identity $actor, array $input): array
    {
        if (! $this->settings->ready()) throw new ChatError('not_configured', 'المساعد غير جاهز حاليًا.', 503);
        return $this->synchronized($actor, function () use ($actor, $input) {
            $chat = $this->chats->owned($actor, $input['chat_id']);
            $fingerprint = hash('sha256', json_encode([$input['chat_id'], $chat['agent_id'], $input['message']], JSON_UNESCAPED_UNICODE));
            $key = 'request:'.$actor->id.':'.$input['request_id'];
            $state = $this->temporary->get($key);
            $ttl = $actor->userId === null ? $actor->ttl() : 86400;

            if ($state) {
                if (! hash_equals($state['fingerprint'], $fingerprint)) throw new ChatError('request_conflict', 'لا يمكن تغيير نص طلب سابق.');
                if ($state['status'] === 'done') return array_merge($state['answer'], ['reused' => true]);
                if ($state['status'] === 'rejected') throw new ChatError('request_rejected', 'رُفض هذا الطلب. يمكنك إرسال سؤال جديد.');
                if ($state['attempts'] >= 5) throw new ChatError('retry_limit', 'وصل الطلب إلى حد المحاولات. افتح السجل لاحقًا للتحقق من الرد.', 409);
                if (($state['retry_at'] ?? 0) > time()) throw new ChatError('retry_later', 'انتظر انتهاء العدّاد قبل إعادة نفس الطلب.', 429, true, $state['retry_at'] - time());
            } else {
                $pending = $this->pending($actor, $input['chat_id']);
                if ($pending) throw new ChatError('pending_request', 'يوجد سؤال معلّق في هذه المحادثة. أعد محاولته أولًا.', 409);
                if ($actor->userId !== null) {
                    if (DB::table('art_chat_usage')->where('request_id', $input['request_id'])->exists()) {
                        throw new ChatError('request_expired', 'الطلب مستخدم سابقًا. افتح سجل المحادثة للتحقق من نتيجته.', 409);
                    }
                    if (DB::table('art_chat_usage')->where('user_id', $actor->userId)->where('chat_id', $input['chat_id'])->where('status', 'reserved')->exists()) {
                        throw new ChatError('pending_request', 'يوجد سؤال معلّق. افتح السجل للتحقق من اكتماله.', 409);
                    }
                }
                $messageTokens = $this->counter->count($input['message']);
                if ($messageTokens > 5000) throw new ChatError('message_too_large', 'حد السؤال الواحد 5000 توكن. سؤالك يحتوي '.$messageTokens.' توكن؛ اختصره قبل الإرسال.');
                $custom = $actor->userId !== null ? $this->quota->profile($actor->userId)->custom_instructions : '';
                $tokens = $messageTokens + $this->counter->count($custom);
                if ($actor->userId === null) {
                    $guest = $this->chats->guest($actor);
                    if ($guest['used'] >= 3) throw new ChatError('guest_limit', 'استنفدت أسئلتك الثلاثة. سجّل الدخول لتتمكن من المتابعة.', 429);
                    $guest['used']++;
                    $this->chats->putGuest($actor, $guest);
                } else {
                    $this->quota->reserve($actor, $input, $tokens, $fingerprint);
                }
                $title = in_array($chat['title'], ['محادثة جديدة', 'زائر — محادثة جديدة'], true)
                    ? Str::limit(preg_replace('/\s+/u', ' ', strip_tags($input['message'])), 150, '') : $chat['title'];
                if ($actor->userId === null && ! str_starts_with($title, 'زائر — ')) $title = 'زائر — '.$title;
                $this->chats->update($actor, $input['chat_id'], ['title' => $title]);
                $state = [
                    'status' => 'pending', 'attempts' => 0, 'fingerprint' => $fingerprint, 'tokens' => $tokens,
                    'payload' => [
                        'operation' => 'art_inpa.chat.v1', 'agent_id' => $chat['agent_id'],
                        'request_id' => $input['request_id'], 'user_id' => $actor->id, 'role' => $actor->role,
                        'chat_id' => $input['chat_id'], 'title' => $title, 'message' => $input['message'],
                        'settings' => ['language' => app()->getLocale(), 'tone' => 'friendly', 'custom_instructions' => $custom],
                        'search_history' => (bool) ($input['search_history'] ?? false),
                    ],
                ];
            }
            $state['attempts']++;
            $state['retry_at'] = time() + (int) $this->settings->all()['timeout'] + min(60, 2 ** $state['attempts']);
            $this->temporary->put($key, $state, $ttl);
            $this->temporary->put('pending:'.$actor->id.':'.$input['chat_id'], $input['request_id'], $ttl);
            try {
                $response = $this->gateway->call($state['payload']);
            } catch (ChatError $error) {
                $error->retryAfter = $error->retryable ? max($error->retryAfter, min(60, 2 ** $state['attempts'])) : 0;
                $state['retry_at'] = time() + $error->retryAfter;
                if (! $error->retryable) {
                    $state['status'] = 'rejected';
                    if ($actor->userId === null) {
                        $guest = $this->chats->guest($actor);
                        $guest['used'] = max(0, $guest['used'] - 1);
                        $this->chats->putGuest($actor, $guest);
                    } else {
                        DB::table('art_chat_usage')->where('user_id', $actor->userId)->where('request_id', $input['request_id'])
                            ->update(['status' => 'rejected', 'updated_at' => now()]);
                    }
                }
                $this->temporary->put($key, $state, $ttl);
                throw $error;
            }
            $answer = [
                'agent_id' => $chat['agent_id'], 'chat_id' => $input['chat_id'], 'request_id' => $input['request_id'],
                'answer' => $response['answer'], 'reused' => (bool) ($response['reused'] ?? false),
                'input_tokens' => $state['tokens'],
            ];
            $state['status'] = 'done';
            $state['answer'] = $answer;
            $this->temporary->put($key, $state, $ttl);
            $this->chats->update($actor, $input['chat_id'], ['has_messages' => true]);
            if ($actor->userId !== null) {
                DB::table('art_chat_usage')->where('user_id', $actor->userId)->where('request_id', $input['request_id'])
                    ->update(['status' => 'done', 'updated_at' => now()]);
            }
            return $answer;
        });
    }

    public function history(Identity $actor, string $chatId, array $input): array
    {
        return $this->synchronized($actor, fn () => $this->readHistory($actor, $chatId, $input));
    }

    private function readHistory(Identity $actor, string $chatId, array $input): array
    {
        $chat = $this->chats->owned($actor, $chatId);
        $pending = $this->pending($actor, $chatId);
        if (! $chat['has_messages'] && ! $pending && ($actor->userId === null || ! DB::table('art_chat_usage')->where('chat_id', $chatId)->exists())) {
            return ['messages' => [], 'has_more' => false, 'page' => 1, 'snapshot_max_message_id' => '0'];
        }
        $response = $this->gateway->call([
            'operation' => 'art_inpa.history.v1', 'agent_id' => $chat['agent_id'], 'user_id' => $actor->id,
            'chat_id' => $chatId, 'page' => $input['page'],
        ] + (isset($input['snapshot_max_message_id']) ? ['snapshot_max_message_id' => $input['snapshot_max_message_id']] : []));
        // Recover a completed upstream request after a lost HTTP reply without sending another question.
        foreach ($response['messages'] as $message) {
            if ($message['sender'] !== 'assistant' || ! Str::isUuid($message['request_id'] ?? '')) continue;
            $key = 'request:'.$actor->id.':'.$message['request_id'];
            $state = $this->temporary->get($key);
            if ($state && $state['payload']['chat_id'] === $chatId && $state['status'] === 'pending') {
                $state['status'] = 'done';
                $state['answer'] = ['chat_id' => $chatId, 'agent_id' => $chat['agent_id'], 'request_id' => $message['request_id'],
                    'answer' => $message['content'], 'reused' => true, 'input_tokens' => $state['tokens']];
                $this->temporary->put($key, $state, $actor->userId === null ? $actor->ttl() : 86400);
            }
            if ($actor->userId !== null) {
                DB::table('art_chat_usage')->where('user_id', $actor->userId)->where('chat_id', $chatId)
                    ->where('request_id', $message['request_id'])->where('status', 'reserved')->update(['status' => 'done', 'updated_at' => now()]);
            }
        }
        return $response;
    }
}
