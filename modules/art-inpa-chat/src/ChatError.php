<?php

namespace Modules\ArtInpaChat;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ChatError extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422, public readonly bool $retryable = false, public int $retryAfter = 0, public readonly array $diagnostics = [])
    {
        parent::__construct($message);
    }

    public function render(Request $request): JsonResponse
    {
        $response = response()->json([
            'error' => $this->errorCode,
            'message' => $this->getMessage(),
            'retryable' => $this->retryable,
            'retry_after' => max(0, $this->retryAfter),
            'retry_at' => time() + max(0, $this->retryAfter),
            'server_time' => time(),
        ], $this->status)->header('Cache-Control', 'no-store, private');
        if ($this->retryAfter > 0) $response->headers->set('Retry-After', (string) $this->retryAfter);
        return $response;
    }

    public function report(): bool
    {
        // Expected failures are returned safely, not logged with request payloads.
        return true;
    }
}
