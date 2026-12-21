<?php

namespace Modules\Chat\Services;

final class EmbeddingClient
{
    /** @param array<string,mixed> $settings */
    public static function make(array $settings): ?OpenAiClient
    {
        $model = trim((string) ($settings['embedding_model'] ?? ''));
        if ($model === '') {
            return null;
        }

        $key = trim((string) ($settings['embedding_api_key'] ?? ''));
        if ($key === '') {
            $key = trim((string) ($settings['api_key'] ?? ''));
        }
        if ($key === '') {
            return null;
        }

        $base = trim((string) ($settings['embedding_base_url'] ?? ''));
        if ($base === '') {
            $base = (string) ($settings['base_url'] ?? '');
        }

        return new OpenAiClient($base, $key, $model, (int) config('chat.api.timeout', 60));
    }
}
