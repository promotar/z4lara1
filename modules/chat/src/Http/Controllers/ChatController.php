<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Services\ChatHistoryService;
use Modules\Chat\Services\ChatService;
use Modules\Chat\Support\ChatSettings;
use Throwable;

final class ChatController extends Controller
{
    public function __construct(
        private readonly ChatSettings $settings,
        private readonly ChatService $chat,
        private readonly ChatHistoryService $history,
    ) {}

    public function bootstrap(Request $request): JsonResponse
    {
        return response()
            ->json(['ok' => true, 'data' => $this->chat->bootstrap($request)])
            ->header('Cache-Control', 'no-store');
    }

    public function message(Request $request): JsonResponse
    {
        $settings = $this->settings->current();
        $maxChars = max(200, (int) $settings['max_input_chars']);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.($maxChars + 200)],
            'name' => ['nullable', 'string', 'max:60'],
            'conversation_id' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $result = $this->chat->reply($data, $request);
        } catch (Throwable $exception) {
            Log::warning('Chat request failed.', ['error' => $exception->getMessage()]);

            return response()
                ->json(['ok' => false, 'message' => __('chat::front.error')], 500)
                ->header('Cache-Control', 'no-store');
        }

        $status = (int) ($result['code'] ?? 200);
        unset($result['code']);

        return response()
            ->json($result, $status)
            ->header('Cache-Control', 'no-store');
    }

    public function conversation(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['ok' => false, 'message' => __('chat::front.login_required')], 401);
        }

        $conversationId = (int) $request->input('id', 0);

        if ($conversationId > 0) {
            if ($this->history->findOwned($conversationId, (int) $user->id) === null) {
                return response()->json(['ok' => false, 'message' => __('chat::front.error')], 404);
            }
        } else {
            $conversationId = $this->history->create((int) $user->id, '');
        }

        $request->session()->put('chat.conversation_id', $conversationId);

        return response()
            ->json([
                'ok' => true,
                'conversation_id' => $conversationId,
                'messages' => $this->history->messages($conversationId, (int) $user->id, 40),
                'conversations' => $this->history->conversations((int) $user->id),
            ])
            ->header('Cache-Control', 'no-store');
    }
}
