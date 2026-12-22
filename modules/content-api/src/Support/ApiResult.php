<?php

namespace Modules\ContentApi\Support;

final readonly class ApiResult
{
    /** @param array<string, mixed> $meta */
    public function __construct(
        public mixed $data,
        public array $meta = [],
        public int $status = 200,
    ) {
    }

    /** @param array<string, mixed> $meta */
    public static function ok(mixed $data, array $meta = [], int $status = 200): self
    {
        return new self($data, $meta, $status);
    }

    /** @param array<string, mixed> $meta */
    public static function created(mixed $data, array $meta = []): self
    {
        return new self($data, $meta, 201);
    }
}
