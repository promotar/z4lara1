<?php

namespace Modules\Chat\Services;

use Modules\Chat\Support\ChatSettings;
use RuntimeException;
use Throwable;

/**
 * pgvector access through the platform's vector bridge. The chat plugin keeps
 * its own collection so it never mixes with the Library index.
 */
final class ChatVectorStore
{
    public const COLLECTION = 'chat_prod';

    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $token = null,
        private readonly int $timeout = 120,
    ) {}

    public static function fromSettings(ChatSettings $settings): ?self
    {
        $url = $settings->vectorUrl();
        if ($url === '') {
            return null;
        }

        return new self($url, $settings->vectorToken());
    }

    /**
     * @param  list<array{id:string,content:string,embedding:list<float>,metadata:array<string,mixed>}>  $items
     */
    public function upsert(array $items): void
    {
        if ($items === []) {
            return;
        }

        $this->post('/upsert', [
            'collection' => self::COLLECTION,
            'items' => $items,
        ]);
    }

    public function deleteSource(int $sourceId): void
    {
        $this->post('/delete', [
            'collection' => self::COLLECTION,
            'filter' => ['source_id' => $sourceId],
        ]);
    }

    /**
     * @param  list<float>  $embedding
     * @return list<array<string,mixed>>
     */
    public function search(array $embedding, int $limit = 6): array
    {
        $response = $this->post('/search', [
            'collection' => self::COLLECTION,
            'embedding' => $embedding,
            'limit' => $limit,
            'filter' => [],
        ]);

        $results = $response['results'] ?? [];

        return is_array($results) ? $results : [];
    }

    /** @return array{ok:bool,message:string} */
    public function health(): array
    {
        try {
            $response = $this->request('GET', '/health');

            return ['ok' => true, 'message' => (string) ($response['message'] ?? 'Vector bridge is reachable.')];
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }
    }

    /** @param array<string,mixed> $payload */
    private function post(string $path, array $payload): array
    {
        return $this->request('POST', $path, $payload);
    }

    /** @param array<string,mixed>|null $payload */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $url = rtrim($this->baseUrl, '/').$path;
        $headers = ['Accept: application/json'];
        if ($this->token !== null && $this->token !== '') {
            $headers[] = 'Authorization: Bearer '.$this->token;
        }
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($payload !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
        }

        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($body === false) {
            throw new RuntimeException('Vector bridge request failed: '.$error);
        }

        $decoded = json_decode((string) $body, true);

        if ($status < 200 || $status >= 300) {
            $message = is_array($decoded) ? (string) ($decoded['error'] ?? $body) : (string) $body;

            throw new RuntimeException(sprintf('Vector bridge HTTP %d: %s', $status, mb_substr($message, 0, 300)));
        }

        return is_array($decoded) ? $decoded : [];
    }
}
