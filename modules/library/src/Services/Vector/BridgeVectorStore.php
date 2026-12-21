<?php

namespace Modules\Library\Services\Vector;

use RuntimeException;

/**
 * Talks to the small pgvector bridge (tools/vector-bridge) over HTTP, because
 * the platform's PHP image does not ship pdo_pgsql.
 */
final class BridgeVectorStore implements VectorStore
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $token = null,
        private readonly int $timeout = 60,
    ) {}

    public function upsert(string $collection, array $items): void
    {
        if ($items === []) {
            return;
        }

        $this->post('/upsert', [
            'collection' => $collection,
            'items' => $items,
        ]);
    }

    public function deleteLesson(string $collection, int $lessonId): void
    {
        $this->post('/delete', [
            'collection' => $collection,
            'filter' => ['lesson_id' => $lessonId],
        ]);
    }

    public function search(string $collection, array $embedding, int $limit = 8, array $filter = []): array
    {
        $response = $this->post('/search', [
            'collection' => $collection,
            'embedding' => $embedding,
            'limit' => $limit,
            'filter' => $filter,
        ]);

        $results = $response['results'] ?? [];

        return is_array($results) ? $results : [];
    }

    public function health(): array
    {
        try {
            $response = $this->request('GET', '/health');

            return ['ok' => true, 'message' => (string) ($response['message'] ?? 'Vector bridge is reachable.')];
        } catch (\Throwable $exception) {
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
            throw new RuntimeException(sprintf('Vector bridge returned HTTP %d: %s', $status, mb_substr($message, 0, 300)));
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('The vector bridge returned invalid JSON.');
        }

        return $decoded;
    }
}
