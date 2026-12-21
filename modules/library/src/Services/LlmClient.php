<?php

namespace Modules\Library\Services;

use RuntimeException;

/**
 * Minimal OpenAI-compatible client for the platform's LiteLLM gateway
 * (OpenAI-compatible API): chat completions and embeddings.
 */
final class LlmClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly int $timeout = 300,
    ) {}

    /** @param array<string,mixed> $config */
    public static function fromConfig(array $config): self
    {
        $stage = (string) ($config['stage'] ?? 'rewrite');
        $defaults = (array) config('library.ai.stages.'.$stage, []);
        $options = array_replace($defaults, (array) ($config['options'] ?? []));

        return new self(
            (string) ($config['base_url'] ?: config('library.ai.base_url', '')),
            ($config['api_key'] ?? null) !== null && $config['api_key'] !== '' ? (string) $config['api_key'] : null,
            (string) ($config['model'] ?? ''),
            (int) ($options['timeout'] ?? config('library.ai.timeout', 300)),
        );
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @param  array<string,mixed>  $options
     */
    public function chat(array $messages, array $options = []): string
    {
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => (float) ($options['temperature'] ?? 0.2),
            'max_tokens' => (int) ($options['max_tokens'] ?? 4096),
        ];

        if (! empty($options['json'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        if (! empty($options['reasoning_effort'])) {
            $payload['reasoning_effort'] = (string) $options['reasoning_effort'];
        }

        $response = $this->post('/chat/completions', $payload);

        $content = $response['choices'][0]['message']['content'] ?? null;

        if (! is_string($content) || trim($content) === '') {
            $finish = (string) ($response['choices'][0]['finish_reason'] ?? '');

            throw new RuntimeException(
                'The model returned an empty response'
                .($finish === 'length' ? ' (truncated: increase max_tokens).' : '.')
            );
        }

        return $content;
    }

    /**
     * @param  list<array{role:string,content:string}>  $messages
     * @param  array<string,mixed>  $options
     * @return array<string,mixed>
     */
    public function chatJson(array $messages, array $options = []): array
    {
        $content = $this->chat($messages, $options + ['json' => true]);

        return $this->decodeJson($content);
    }

    /**
     * @param  list<string>  $inputs
     * @return list<list<float>>
     */
    public function embed(array $inputs): array
    {
        $inputs = array_values(array_filter(array_map('strval', $inputs), fn (string $v): bool => trim($v) !== ''));

        if ($inputs === []) {
            return [];
        }

        $response = $this->post('/embeddings', [
            'model' => $this->model,
            'input' => $inputs,
        ]);

        $data = $response['data'] ?? [];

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

    /** @return list<float> */
    public function embedOne(string $text): array
    {
        $vectors = $this->embed([$text]);

        return $vectors[0] ?? [];
    }

    /** @return array<string,mixed> */
    private function post(string $path, array $payload): array
    {
        if ($this->model === '') {
            throw new RuntimeException('No model is configured for this stage.');
        }

        $url = $this->url($path);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($this->apiKey !== null) {
            $headers[] = 'Authorization: Bearer '.$this->apiKey;
        }

        $body = false;
        $status = 0;
        $error = '';

        // One retry for connection/DNS/timeout or a transient upstream error.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => $headers,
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

            usleep(900000);
        }

        if ($body === false) {
            throw new RuntimeException('Model request failed: '.$error);
        }

        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300) {
            $message = is_array($decoded)
                ? (string) ($decoded['error']['message'] ?? $decoded['message'] ?? $body)
                : (string) $body;
            throw new RuntimeException(sprintf('Model request failed (%d): %s', $status, mb_substr($message, 0, 300)));
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('The model returned invalid JSON.');
        }

        return $decoded;
    }

    private function url(string $path): string
    {
        $base = rtrim($this->baseUrl, '/');
        if (! preg_match('~/v\d+$~', $base)) {
            $base .= '/v1';
        }

        return $base.'/'.ltrim($path, '/');
    }

    /** @return array<string,mixed> */
    private function decodeJson(string $content): array
    {
        $trimmed = trim($content);
        $trimmed = preg_replace('/^```(?:json)?\s*/i', '', $trimmed) ?? $trimmed;
        $trimmed = preg_replace('/\s*```$/', '', $trimmed) ?? $trimmed;

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{.*\}/s', $trimmed, $matches) === 1) {
            $decoded = json_decode($matches[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('The model did not return valid JSON.');
    }
}
