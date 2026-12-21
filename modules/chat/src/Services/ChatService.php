<?php

namespace Modules\Chat\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Chat\Support\ChatSettings;
use Throwable;

final class ChatService
{
    public function __construct(
        private readonly ChatSettings $settings,
        private readonly SourceRetriever $retriever,
        private readonly ChatHistoryService $history,
    ) {}

    /** @return array<string,mixed> */
    public function bootstrap(Request $request): array
    {
        $user = $request->user();
        $config = $this->settings->publicConfig(
            app()->getLocale(),
            $user === null ? (string) $request->session()->get('chat.guest_name', '') : null,
        );

        if ($user !== null) {
            $conversations = $this->history->conversations((int) $user->id);
            $active = (int) $request->session()->get('chat.conversation_id', 0);

            if ($active <= 0 || $this->history->findOwned($active, (int) $user->id) === null) {
                $active = $conversations !== [] ? (int) $conversations[0]['id'] : 0;
            }

            if ($active > 0) {
                $request->session()->put('chat.conversation_id', $active);
            }

            $config['authenticated'] = true;
            $config['user_name'] = trim((string) ($user->name ?? ''));
            $config['guest_name'] = null;
            $config['conversations'] = $conversations;
            $config['active_conversation_id'] = $active;
            $config['history'] = $active > 0 ? $this->history->messages($active, (int) $user->id, 40) : [];
        } else {
            $history = $request->session()->get('chat.history', []);
            $history = is_array($history) ? array_slice($history, -20) : [];

            $config['authenticated'] = false;
            $config['user_name'] = null;
            $config['conversations'] = [];
            $config['active_conversation_id'] = 0;
            $config['history'] = array_values(array_filter(array_map(static function (mixed $turn): ?array {
                if (! is_array($turn)) {
                    return null;
                }

                $role = (string) ($turn['role'] ?? '');
                $content = trim((string) ($turn['content'] ?? ''));

                if (! in_array($role, ['user', 'assistant'], true) || $content === '') {
                    return null;
                }

                return ['role' => $role, 'content' => mb_substr($content, 0, 4000)];
            }, $history)));
        }

        $settings = $this->settings->current();
        $used = (int) $request->session()->get('chat.tokens', 0);
        $limit = (int) ($settings['session_token_limit'] ?? 0);

        $config['used_tokens'] = $used;
        $config['token_limit'] = $limit;
        $config['limit_reached'] = $limit > 0 && $used >= $limit;

        return $config;
    }

    /**
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    public function reply(array $input, Request $request): array
    {
        $settings = $this->settings->current();

        if (! $settings['enabled']) {
            return ['ok' => false, 'code' => 503, 'message' => __('chat::front.disabled')];
        }

        $user = $request->user();
        $name = trim(strip_tags((string) ($input['name'] ?? '')));
        $name = mb_substr($name, 0, 60);

        $message = trim((string) ($input['message'] ?? ''));
        if ($message === '') {
            return ['ok' => false, 'code' => 422, 'message' => __('chat::front.empty')];
        }

        $maxChars = max(200, (int) $settings['max_input_chars']);
        if (mb_strlen($message) > $maxChars) {
            $message = mb_substr($message, 0, $maxChars);
        }

        $conversationId = 0;

        if ($user === null) {
            if ($name !== '') {
                $request->session()->put('chat.guest_name', $name);
            }

            $guestName = trim((string) $request->session()->get('chat.guest_name', ''));

            if ($guestName === '') {
                return [
                    'ok' => false,
                    'code' => 422,
                    'needs_name' => true,
                    'message' => __('chat::front.name_required'),
                ];
            }

            $history = $request->session()->get('chat.history', []);
            $history = is_array($history) ? $history : [];
            $displayName = $guestName;
            $nameLabel = 'اسم الزائر';
        } else {
            $conversationId = (int) ($input['conversation_id'] ?? $request->session()->get('chat.conversation_id', 0));
            $conversation = $this->history->findOwned($conversationId, (int) $user->id);

            if ($conversation === null) {
                $conversationId = $this->history->create((int) $user->id, $this->conversationTitle($message));
            }

            $history = $this->history->messages($conversationId, (int) $user->id, (int) ($settings['max_history'] ?: 40));
            $displayName = trim((string) ($user->name ?? ''));
            $nameLabel = 'اسم المستخدم';
            $request->session()->put('chat.conversation_id', $conversationId);
        }

        $rateKey = $user !== null ? 'chat:user:'.$user->id : 'chat:'.$request->session()->getId();
        $rateLimit = max(1, (int) $settings['rate_limit']);

        if (RateLimiter::tooManyAttempts($rateKey, $rateLimit)) {
            return ['ok' => false, 'code' => 429, 'message' => __('chat::front.rate_limited')];
        }

        RateLimiter::hit($rateKey, 60);

        $usedTokens = (int) $request->session()->get('chat.tokens', 0);
        $tokenLimit = (int) $settings['session_token_limit'];

        if ($tokenLimit > 0 && $usedTokens >= $tokenLimit) {
            return [
                'ok' => false,
                'code' => 200,
                'limit_reached' => true,
                'message' => __('chat::front.limit'),
            ];
        }

        $firstTurn = $history === [];

        $system = $this->settings->systemPrompt()
            ."\n\n{$nameLabel}: {$displayName}."
            ."\nلغة الواجهة: ".app()->getLocale().'.';

        $system .= $firstTurn
            ? "\nهذه أول رسالة في المحادثة: عرّف بنفسك باسمك مرة واحدة باختصار، ثم أجب عن الرسالة."
            : "\nهذا رد متابعة. ابدأ مباشرة بالمعلومة دون أي ترحيب أو تعريف بنفسك، ولا تكتب عبارات مثل «أهلاً» أو «أنا أمل» أو «يسعدني».";

        $sources = [];
        $reply = null;
        $tokensUsed = 0;

        if ((bool) ($settings['sources_enabled'] ?? false)) {
            if ((bool) ($settings['tool_mode'] ?? true)) {
                // Let the model decide the mode first: search sources, chat, or
                // out of scope. This is a general rubric, not a phrase list.
                $decision = $this->classify($message, $history, $settings);
                $tokensUsed += (int) $decision['tokens'];

                if ($decision['mode'] === 'out_of_scope') {
                    $reply = __('chat::front.out_of_scope');
                } elseif ($decision['mode'] === 'list') {
                    $items = $this->retriever->latest(
                        (string) ($decision['origin'] ?? 'all'),
                        app()->getLocale(),
                        15,
                    );

                    if ($items === []) {
                        $reply = __('chat::front.no_sources_answer');
                    } else {
                        $system .= "\n\n".config('chat.list_prompt')."\n\n".$this->buildListContext($items);

                        foreach ($items as $item) {
                            $sources[(int) $item['source_id']] = [
                                'title' => (string) $item['title'],
                                'url' => $item['url'],
                                'type' => (string) $item['type'],
                            ];
                        }
                    }
                } elseif ($decision['mode'] === 'search') {
                    $query = $decision['query'] !== '' ? $decision['query'] : $message;
                    $chunks = $this->retriever->retrieve($query, $settings);

                    if ($chunks === []) {
                        $reply = __('chat::front.no_sources_answer');
                    } else {
                        $system .= "\n\n".config('chat.sources_prompt')."\n\n".$this->buildSourceContext($chunks);

                        foreach ($chunks as $chunk) {
                            $sources[(int) $chunk['source_id']] = [
                                'title' => (string) $chunk['title'],
                                'url' => $chunk['url'],
                                'type' => (string) $chunk['type'],
                            ];
                        }
                    }
                }
            } else {
                $chunks = $this->retriever->retrieve($message, $settings);

                if ($chunks === []) {
                    $reply = __('chat::front.no_sources_answer');
                } else {
                    $system .= "\n\n".config('chat.sources_prompt')."\n\n".$this->buildSourceContext($chunks);

                    foreach ($chunks as $chunk) {
                        $sources[(int) $chunk['source_id']] = [
                            'title' => (string) $chunk['title'],
                            'url' => $chunk['url'],
                            'type' => (string) $chunk['type'],
                        ];
                    }
                }
            }
        }

        $agentPrompt = trim((string) ($settings['agent_prompt'] ?? ''));
        if ($agentPrompt !== '') {
            $system .= "\n\n".$agentPrompt;
        }

        if ($reply === null) {
            $messages = [['role' => 'system', 'content' => $system]];

            foreach ($history as $turn) {
                if (! is_array($turn)) {
                    continue;
                }
                $role = (string) ($turn['role'] ?? '');
                $content = trim((string) ($turn['content'] ?? ''));
                if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
                    $messages[] = ['role' => $role, 'content' => $content];
                }
            }

            $messages[] = ['role' => 'user', 'content' => $message];

            $client = OpenAiClient::fromSettings($settings);
            $result = $client->chat(
                $messages,
                (int) ($settings['max_tokens_per_reply'] ?: 512),
                (float) $settings['temperature'],
                (string) ($settings['reasoning_effort'] ?? ''),
            );

            $reply = $result['content'];
            $tokensUsed = (int) $result['tokens'];
        }

        $sources = array_values($sources);
        $reply = $this->cleanReplyText((string) $reply);

        if (! $firstTurn) {
            $reply = $this->stripIntroduction($reply);
        }

        $reply = mb_substr($reply, 0, 6000);

        if ($user !== null) {
            $this->history->append($conversationId, (int) $user->id, 'user', mb_substr($message, 0, $maxChars));
            $this->history->append($conversationId, (int) $user->id, 'assistant', $reply, ['sources' => $sources]);

            $conversation = $this->history->findOwned($conversationId, (int) $user->id);
            if ($conversation !== null && trim((string) ($conversation->title ?? '')) === '') {
                $this->history->setTitle($conversationId, $this->conversationTitle($message));
            }
        } else {
            $history[] = ['role' => 'user', 'content' => mb_substr($message, 0, $maxChars)];
            $history[] = ['role' => 'assistant', 'content' => $reply];

            $maxHistory = max(0, (int) $settings['max_history']);
            $history = $maxHistory > 0 ? array_slice($history, -$maxHistory) : [];

            $request->session()->put('chat.history', $history);
        }

        $usedTokens += (int) $tokensUsed;
        $request->session()->put('chat.tokens', $usedTokens);

        return [
            'ok' => true,
            'reply' => $reply,
            'tokens' => (int) $tokensUsed,
            'used' => $usedTokens,
            'remaining' => $tokenLimit > 0 ? max(0, $tokenLimit - $usedTokens) : null,
            'limit_reached' => $tokenLimit > 0 && $usedTokens >= $tokenLimit,
            'sources' => $sources,
            'conversation_id' => $user !== null ? $conversationId : null,
        ];
    }

    private function conversationTitle(string $message): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $message));

        return $title !== '' ? mb_substr($title, 0, 80) : __('chat::front.new_chat');
    }

    /**
     * Removes a repeated greeting/self-introduction from follow-up replies.
     */
    private function stripIntroduction(string $reply): string
    {
        $reply = trim($reply);

        $reply = preg_replace('/^(?:أهلاً|مرحباً)[^\n]*\n+/u', '', $reply) ?? $reply;
        $reply = preg_replace('/^أنا (?:أمل|المساعد)[^\n]*\n+/u', '', $reply) ?? $reply;

        $paragraphs = preg_split("/\n{2,}/u", $reply) ?: [$reply];
        $removed = 0;

        while ($paragraphs !== [] && $removed < 2) {
            $first = trim((string) $paragraphs[0]);

            if ($first !== '' && mb_strlen($first) < 320 && preg_match('/(أهلاً|مرحباً|أنا أمل|المساعدة الذكية|يسعدني)/u', $first) === 1) {
                array_shift($paragraphs);
                $removed++;
                continue;
            }

            break;
        }

        $result = trim(implode("\n\n", $paragraphs));

        return $result !== '' ? $result : trim($reply);
    }

    /**
     * Removes any "source:" wording the model may still add. Links stay.
     */
    private function cleanReplyText(string $reply): string
    {
        $reply = preg_replace('/\s*\((?:ال)?مصدر[^)]*\)/u', '', $reply) ?? $reply;
        $reply = preg_replace('/\s*\[(?:ال)?مصدر[^\]]*\]/u', '', $reply) ?? $reply;
        $reply = preg_replace('/^\s*(?:ال)?مصادر?\s*:.*$/mu', '', $reply) ?? $reply;
        $reply = preg_replace('/^\s*(?:Source|Sources)\s*:.*$/mi', '', $reply) ?? $reply;
        $reply = preg_replace("/\n{3,}/u", "\n\n", $reply) ?? $reply;

        return trim($reply);
    }

    /**
     * Model-driven router: search / chat / out_of_scope.
     *
     * @param  list<array<string,mixed>>  $history
     * @param  array<string,mixed>  $settings
     * @return array{mode:string,query:string,tokens:int}
     */
    private function classify(string $message, array $history, array $settings): array
    {
        $prompt = trim((string) ($settings['planner_prompt'] ?? ''));
        if ($prompt === '') {
            $prompt = (string) config('chat.planner_prompt');
        }

        $messages = [['role' => 'system', 'content' => $prompt]];

        foreach (array_slice($history, -6) as $turn) {
            if (! is_array($turn)) {
                continue;
            }
            $role = (string) ($turn['role'] ?? '');
            $content = trim((string) ($turn['content'] ?? ''));
            if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
                $messages[] = ['role' => $role, 'content' => mb_substr($content, 0, 1200)];
            }
        }

        $messages[] = ['role' => 'user', 'content' => $message];

        // The router must always return JSON; never let a reasoning model burn
        // the whole budget on hidden reasoning.
        $effort = (string) ($settings['reasoning_effort'] ?? '');
        if ($effort === '') {
            $effort = 'none';
        }

        try {
            $client = OpenAiClient::fromSettings($settings);
            $result = $client->complete($messages, [
                'temperature' => 0.0,
                'max_tokens' => 300,
                'reasoning_effort' => $effort,
                'json' => true,
            ]);

            $content = trim((string) $result['content']);
            $data = json_decode($content, true);
            if (! is_array($data) && preg_match('/\{.*\}/s', $content, $matches) === 1) {
                $data = json_decode($matches[0], true);
            }

            $mode = is_array($data) ? (string) ($data['mode'] ?? '') : '';
            if (! in_array($mode, ['search', 'chat', 'list', 'out_of_scope'], true)) {
                $mode = $this->guessMode($message);
            }

            return [
                'mode' => $mode,
                'query' => trim((string) (is_array($data) ? ($data['query'] ?? '') : '')),
                'origin' => trim((string) (is_array($data) ? ($data['origin'] ?? 'all') : 'all')),
                'tokens' => (int) $result['tokens'],
            ];
        } catch (Throwable $exception) {
            Log::warning('Chat planner failed; using fallback.', ['error' => $exception->getMessage()]);

            return [
                'mode' => $this->guessMode($message),
                'query' => '',
                'origin' => 'all',
                'tokens' => 0,
            ];
        }
    }

    /**
     * Deterministic fallback only when the planner output is unusable.
     */
    private function guessMode(string $message): string
    {
        $wantsList = preg_match('/(أحدث|احدث|آخر|اخر|كل|جميع|قائمة|اعرض|أعرض|استعرض|متاح)/u', $message) === 1;
        $wantsContent = preg_match('/(دورات|دورة|دبلومات|دبلوم|مقالات|مقالة|منتجات|منتج|لوحات|لوحة|صفحات|صفحة)/u', $message) === 1;

        if ($wantsList && $wantsContent) {
            return 'list';
        }

        return preg_match('/[?؟]/u', $message) === 1 ? 'search' : 'chat';
    }

    /**
     * Dated outline used for "latest / list" answers.
     *
     * @param  list<array<string,mixed>>  $items
     */
    private function buildListContext(array $items): string
    {
        $lines = [];

        foreach ($items as $item) {
            $date = $item['date'] !== null ? mb_substr((string) $item['date'], 0, 10) : '-';
            $line = '- نُشر في '.$date.': '.$item['title'];

            if (! empty($item['url'])) {
                $line .= ' — '.$item['url'];
            }

            if (! empty($item['content'])) {
                $line .= "\n  ".mb_substr((string) $item['content'], 0, 200);
            }

            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    /**
     * Legacy native-tool loop (kept for reference; the router above is used).
     *
     * @param  list<array<string,mixed>>  $history
     * @param  array<string,mixed>  $settings
     * @return array{reply:string,sources:list<array<string,mixed>>,tokens:int}
     */
    private function runToolLoop(string $system, array $history, string $message, array $settings): array
    {
        $toolPrompt = trim((string) ($settings['agent_prompt'] ?? ''));
        if ($toolPrompt === '') {
            $toolPrompt = (string) config('chat.tool_prompt');
        }

        $system .= "\n\n".$toolPrompt
            ."\n\nقاعدة ثابتة: لا تجب من معرفة خارجية. استخدم نتائج الأداة فقط، وإذا لم تجد نتائج كافية فقل إن المعلومات غير متوفرة.";

        $messages = [['role' => 'system', 'content' => $system]];

        foreach ($history as $turn) {
            if (! is_array($turn)) {
                continue;
            }
            $role = (string) ($turn['role'] ?? '');
            $content = trim((string) ($turn['content'] ?? ''));
            if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }

        $messages[] = ['role' => 'user', 'content' => $message];

        $client = OpenAiClient::fromSettings($settings);
        $tools = [$this->toolDefinition()];
        $maxIterations = max(1, min(5, (int) ($settings['max_tool_iterations'] ?? 3)));
        $tokens = 0;
        $sources = [];
        $reply = '';
        $lastContent = '';
        $toolCalled = false;
        $hadResults = false;

        for ($iteration = 0; $iteration < $maxIterations; $iteration++) {
            $options = [
                'temperature' => (float) $settings['temperature'],
                'max_tokens' => (int) ($settings['max_tokens_per_reply'] ?: 512),
                'reasoning_effort' => (string) ($settings['reasoning_effort'] ?? ''),
            ];

            // The last turn is always a plain completion: the model must answer
            // from the tool results it already has instead of searching again.
            if ($iteration < $maxIterations - 1) {
                $options['tools'] = $tools;
                $options['tool_choice'] = 'auto';
            }

            $result = $client->complete($messages, $options);

            $tokens += (int) $result['tokens'];
            $lastContent = trim((string) $result['content']);
            $calls = $result['tool_calls'];

            if ($calls === []) {
                $reply = $lastContent;
                break;
            }

            $toolCalled = true;

            if ($iteration === $maxIterations - 1) {
                $reply = $lastContent;
                break;
            }

            $messages[] = $result['message'];

            foreach ($calls as $call) {
                $callId = (string) ($call['id'] ?? '');
                $name = (string) ($call['function']['name'] ?? '');
                $arguments = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
                $arguments = is_array($arguments) ? $arguments : [];

                $query = trim((string) ($arguments['query'] ?? ''));
                if ($query === '') {
                    $query = $message;
                }

                $topK = (int) ($arguments['top_k'] ?? ($settings['retrieval_top_k'] ?? 6));
                $topK = max(1, min(10, $topK));

                if ($name !== 'search_sources') {
                    $toolResult = ['error' => 'unknown_tool'];
                } else {
                    $chunks = array_slice($this->retriever->retrieve($query, $settings), 0, $topK);

                    if ($chunks !== []) {
                        $hadResults = true;
                    }

                    foreach ($chunks as $chunk) {
                        $sources[(int) $chunk['source_id']] = [
                            'title' => (string) $chunk['title'],
                            'url' => $chunk['url'],
                            'type' => (string) $chunk['type'],
                        ];
                    }

                    $toolResult = [
                        'query' => $query,
                        'count' => count($chunks),
                        'results' => array_map(static fn (array $chunk): array => [
                            'title' => (string) $chunk['title'],
                            'url' => $chunk['url'],
                            'content' => mb_substr((string) $chunk['content'], 0, 1500),
                        ], $chunks),
                    ];
                }

                $messages[] = [
                    'role' => 'tool',
                    'tool_call_id' => $callId,
                    'content' => json_encode($toolResult, JSON_UNESCAPED_UNICODE),
                ];
            }
        }

        $reply = $this->cleanReply($reply);

        // The model searched but the sources had nothing: never let it invent
        // an answer or return an empty JSON object.
        if ($toolCalled && ! $hadResults) {
            return [
                'reply' => __('chat::front.no_sources_answer'),
                'sources' => [],
                'tokens' => $tokens,
            ];
        }

        if ($reply === '') {
            try {
                $final = $client->complete($messages, [
                    'temperature' => (float) $settings['temperature'],
                    'max_tokens' => (int) ($settings['max_tokens_per_reply'] ?: 512),
                    'reasoning_effort' => (string) ($settings['reasoning_effort'] ?? ''),
                ]);
                $tokens += (int) $final['tokens'];
                $reply = $this->cleanReply((string) $final['content']);
            } catch (Throwable $exception) {
                Log::warning('Chat final answer after tools failed.', ['error' => $exception->getMessage()]);
            }
        }

        if ($reply === '') {
            $reply = __('chat::front.no_sources_answer');
        }

        return ['reply' => $reply, 'sources' => array_values($sources), 'tokens' => $tokens];
    }

    private function cleanReply(string $reply): string
    {
        $reply = trim($reply);

        if (in_array($reply, ['', '{}', '[]', 'null', '""', "''"], true)) {
            return '';
        }

        return $reply;
    }

    /** @return array<string,mixed> */
    private function toolDefinition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'search_sources',
                'description' => 'ابحث في مصادر المنصة (نصوص وروابط) عن مقاطع مطابقة للسؤال. استخدمها قبل الإجابة عن أي سؤال معلوماتي.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'نص البحث بالعربية أو الإنجليزية'],
                        'top_k' => ['type' => 'integer', 'description' => 'عدد المقاطع المطلوبة', 'minimum' => 1, 'maximum' => 10],
                    ],
                    'required' => ['query'],
                ],
            ],
        ];
    }

    /**
     * @param  list<array<string,mixed>>  $chunks
     */
    private function buildSourceContext(array $chunks): string
    {
        $limit = max(1000, (int) config('chat.sources.max_context_chars', 7000));
        $context = '';
        $index = 0;

        foreach ($chunks as $chunk) {
            $index++;
            $block = '['.$index.'] المصدر: '.$chunk['title'];

            if (! empty($chunk['url'])) {
                $block .= ' — '.$chunk['url'];
            }

            $block .= "\n".$chunk['content']."\n\n";

            if (mb_strlen($context) + mb_strlen($block) > $limit) {
                break;
            }

            $context .= $block;
        }

        return trim($context);
    }
}
