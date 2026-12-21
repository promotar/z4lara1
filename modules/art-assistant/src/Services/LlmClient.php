<?php

namespace Modules\ArtAssistant\Services;

use Modules\ArtAssistant\Support\Settings;
use RuntimeException;
use Throwable;

final class LlmClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly int $timeout = 300,
        private readonly float $temperature = 0.3,
        private readonly int $maxTokens = 8192,
    ) {}

    public static function fromSettings(Settings $settings, bool $vision = false): self
    {
        $config = $settings->current();

        return new self(
            (string) ($config['base_url'] ?? ''),
            $settings->apiKey(),
            (string) ($vision ? ($config['vision_model'] ?: $config['model']) : $config['model']),
            (int) config('art-assistant.ai.timeout', 300),
            (float) ($config['temperature'] ?? 0.3),
            (int) ($config['max_tokens'] ?? 8192),
        );
    }

    public function model(): string
    {
        return $this->model;
    }

    /**
     * @param  list<array{role:string,content:mixed}>  $messages
     * @param  array<string,mixed>  $options
     */
    public function text(array $messages, array $options = []): string
    {
        $response = $this->post('/chat/completions', $this->payload($messages, $options));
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
     * @param  list<array{role:string,content:mixed}>  $messages
     * @param  array<string,mixed>  $options
     * @return array<string,mixed>
     */
    public function json(array $messages, array $options = []): array
    {
        return $this->decodeJson($this->text($messages, $options + ['json' => true]));
    }

    /** @return array<string,mixed> */
    public function vision(string $dataUrl, string $prompt, array $options = []): array
    {
        return $this->json([
            [
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => $prompt],
                    ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]],
                ],
            ],
        ], $options);
    }

    /** @param list<array{role:string,content:mixed}> $messages @return array<string,mixed> */
    private function payload(array $messages, array $options): array
    {
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => (float) ($options['temperature'] ?? $this->temperature),
            'max_tokens' => (int) ($options['max_tokens'] ?? $this->maxTokens),
        ];

        if (! empty($options['json'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $payload['reasoning_effort'] = 'none';

        return $payload;
    }

    /** @return array<string,mixed> */
    private function post(string $path, array $payload): array
    {
        if ($this->model === '') {
            throw new RuntimeException('No AI model is configured.');
        }

        $url = $this->url($path);
        $headers = ['Content-Type: application/json', 'Accept: application/json'];
        if ($this->apiKey !== null && $this->apiKey !== '') {
            $headers[] = 'Authorization: Bearer '.$this->apiKey;
        }

        $body = false;
        $status = 0;
        $error = '';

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
            throw new RuntimeException('AI request failed: '.$error);
        }

        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300) {
            $message = is_array($decoded)
                ? (string) ($decoded['error']['message'] ?? $decoded['message'] ?? $body)
                : (string) $body;

            throw new RuntimeException(sprintf('AI request failed (%d): %s', $status, mb_substr($message, 0, 300)));
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('The AI returned invalid JSON.');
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

        throw new RuntimeException('The AI did not return valid JSON.');
    }
}
