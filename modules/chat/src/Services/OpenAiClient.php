<?php

namespace Modules\Chat\Services;

use RuntimeException;

/**
 * Minimal OpenAI-compatible chat client. Works with LiteLLM, OpenAI and any
 * gateway exposing POST /v1/chat/completions.
 */
final class OpenAiClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly int $timeout = 60,
    ) {}

    /** @param array<string,mixed> $settings */
    public static function fromSettings(array $settings): self
    {
        return new self(
            (string) ($settings['base_url'] ?: config('chat.api.base_url')),
            ($settings['api_key'] ?? null) !== null && $settings['api_key'] !== '' ? (string) $settings['api_key'] : null,
            (string) ($settings['model'] ?? ''),
            (int) config('chat.api.timeout', 60),
        );
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @return array{content:string,tokens:int,finish:string}
     */
    public function chat(array $messages, int $maxTokens, float $temperature, ?string $reasoningEffort = null): array
    {
        if ($this->model === '') {
            throw new RuntimeException('No chat model is configured.');
        }

        if ($this->apiKey === null || $this->apiKey === '') {
            throw new RuntimeException('The chat API key is not configured.');
        }

        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => $temperature,
            'max_tokens' => max(32, $maxTokens),
        ];

        if ($reasoningEffort !== null && $reasoningEffort !== '') {
            $payload['reasoning_effort'] = $reasoningEffort;
        }

        $body = false;
        $status = 0;
        $error = '';

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $handle = curl_init($this->endpoint());
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer '.$this->apiKey,
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);

            $body = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $error = curl_error($handle);
            curl_close($handle);

            $retry = $body === false || $status === 429 || $status >= 500;
            if (! $retry || $attempt === 2) {
                break;
            }

            usleep(800000);
        }

        if ($body === false) {
            throw new RuntimeException('Chat request failed: '.$error);
        }

        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300) {
            $message = is_array($decoded)
                ? (string) ($decoded['error']['message'] ?? $decoded['message'] ?? $body)
                : (string) $body;

            throw new RuntimeException(sprintf('Chat request failed (%d): %s', $status, mb_substr($message, 0, 300)));
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('The chat API returned invalid JSON.');
        }

        $choice = $decoded['choices'][0] ?? [];
        $content = trim((string) ($choice['message']['content'] ?? ''));
        $finish = (string) ($choice['finish_reason'] ?? '');
        $tokens = (int) ($decoded['usage']['total_tokens'] ?? 0);

        if ($content === '') {
            throw new RuntimeException(
                $finish === 'length'
                    ? 'The model returned an empty reply (token limit too low).'
                    : 'The model returned an empty reply.'
            );
        }

        if ($tokens <= 0) {
            $tokens = max(1, (int) ceil((mb_strlen($content) + 200) / 4));
        }

        return ['content' => $content, 'tokens' => $tokens, 'finish' => $finish];
    }

    /**
     * Full completion including native tool calls.
     *
     * @param  list<array<string,mixed>>  $messages
     * @param  array<string,mixed>  $options
     * @return array{message:array<string,mixed>,content:string,tool_calls:list<array<string,mixed>>,tokens:int,finish:string}
     */
    public function complete(array $messages, array $options = []): array
    {
        if ($this->model === '') {
            throw new RuntimeException('No chat model is configured.');
        }

        if ($this->apiKey === null || $this->apiKey === '') {
            throw new RuntimeException('The chat API key is not configured.');
        }

        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => (float) ($options['temperature'] ?? 0.3),
            'max_tokens' => (int) ($options['max_tokens'] ?? 2048),
        ];

        if (! empty($options['reasoning_effort'])) {
            $payload['reasoning_effort'] = (string) $options['reasoning_effort'];
        }

        if (! empty($options['json'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        if (! empty($options['tools'])) {
            $payload['tools'] = $options['tools'];
            $payload['tool_choice'] = (string) ($options['tool_choice'] ?? 'auto');
        }

        $body = false;
        $status = 0;
        $error = '';

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $handle = curl_init($this->endpoint());
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer '.$this->apiKey,
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);

            $body = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $error = curl_error($handle);
            curl_close($handle);

            $retry = $body === false || $status === 429 || $status >= 500;
            if (! $retry || $attempt === 2) {
                break;
            }

            usleep(800000);
        }

        if ($body === false) {
            throw new RuntimeException('Chat request failed: '.$error);
        }

        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300) {
            $message = is_array($decoded)
                ? (string) ($decoded['error']['message'] ?? $decoded['message'] ?? $body)
                : (string) $body;

            throw new RuntimeException(sprintf('Chat request failed (%d): %s', $status, mb_substr($message, 0, 300)));
        }

        $message = is_array($decoded) ? ($decoded['choices'][0]['message'] ?? []) : [];
        $message = is_array($message) ? $message : [];
        $content = trim((string) ($message['content'] ?? ''));
        $toolCalls = $message['tool_calls'] ?? [];
        $toolCalls = is_array($toolCalls) ? array_values($toolCalls) : [];
        $finish = (string) (($decoded['choices'][0]['finish_reason'] ?? '') ?: '');
        $tokens = (int) ($decoded['usage']['total_tokens'] ?? 0);

        if ($content === '' && $toolCalls === []) {
            throw new RuntimeException(
                $finish === 'length'
                    ? 'The model returned an empty reply (token limit too low).'
                    : 'The model returned an empty reply.'
            );
        }

        if ($tokens <= 0) {
            $tokens = max(1, (int) ceil((mb_strlen($content) + 200) / 4));
        }

        if (empty($message['role'])) {
            $message['role'] = 'assistant';
        }

        return [
            'message' => $message,
            'content' => $content,
            'tool_calls' => $toolCalls,
            'tokens' => $tokens,
            'finish' => $finish,
        ];
    }

    /**
     * @param  list<string>  $inputs
     * @return list<list<float>>
     */
    public function embed(array $inputs, string $model): array
    {
        $inputs = array_values(array_filter(array_map('strval', $inputs), static fn (string $value): bool => trim($value) !== ''));

        if ($inputs === []) {
            return [];
        }

        if ($model === '') {
            throw new RuntimeException('No embedding model is configured.');
        }

        if ($this->apiKey === null || $this->apiKey === '') {
            throw new RuntimeException('The chat API key is not configured.');
        }

        $payload = ['model' => $model, 'input' => $inputs];
        $body = false;
        $status = 0;
        $error = '';

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $handle = curl_init($this->embeddingsEndpoint());
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer '.$this->apiKey,
                    'Content-Type: application/json',
                    'Accept: application/json',
                ],
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ]);

            $body = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $error = curl_error($handle);
            curl_close($handle);

            $retry = $body === false || $status === 429 || $status >= 500;
            if (! $retry || $attempt === 2) {
                break;
            }

            usleep(800000);
        }

        if ($body === false) {
            throw new RuntimeException('Embedding request failed: '.$error);
        }

        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300) {
            $message = is_array($decoded)
                ? (string) ($decoded['error']['message'] ?? $decoded['message'] ?? $body)
                : (string) $body;

            throw new RuntimeException(sprintf('Embedding request failed (%d): %s', $status, mb_substr($message, 0, 300)));
        }

        $data = is_array($decoded) ? ($decoded['data'] ?? []) : [];
        if (! is_array($data) || $data === []) {
            throw new RuntimeException('The embedding response was empty.');
        }

        usort($data, static fn (array $a, array $b): int => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));

        $vectors = [];
        foreach ($data as $item) {
            $embedding = $item['embedding'] ?? null;
            if (! is_array($embedding) || $embedding === []) {
                throw new RuntimeException('The embedding response is malformed.');
            }
            $vectors[] = array_map('floatval', $embedding);
        }

        return $vectors;
    }

    private function endpoint(): string
    {
        return $this->apiBase().'/chat/completions';
    }

    private function embeddingsEndpoint(): string
    {
        return $this->apiBase().'/embeddings';
    }

    private function apiBase(): string
    {
        $base = rtrim(trim($this->baseUrl), '/');

        if ($base === '') {
            $base = rtrim((string) config('chat.api.base_url'), '/');
        }

        $base = (string) preg_replace('~/chat/completions$~', '', $base);

        if (preg_match('~/v\d+$~', $base) !== 1) {
            $base .= '/v1';
        }

        return $base;
    }
}
