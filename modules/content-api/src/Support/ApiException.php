<?php

namespace Modules\ContentApi\Support;

use RuntimeException;

final class ApiException extends RuntimeException
{
    /** @param array<string, mixed> $details @param array<string, string> $headers */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
