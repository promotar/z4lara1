<?php

namespace Modules\ArtAssistant\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Settings
{
    /** @var array<string,mixed>|null */
    private ?array $cache = null;

    /** @return array<string,mixed> */
    public function current(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $defaults = [
            'enabled' => true,
            'base_url' => (string) config('art-assistant.ai.base_url', ''),
            'model' => (string) config('art-assistant.ai.model', 'z4flash'),
            'vision_model' => (string) config('art-assistant.ai.vision_model', 'z4flash'),
            'api_key' => null,
            'temperature' => (float) config('art-assistant.ai.temperature', 0.3),
            'max_tokens' => (int) config('art-assistant.ai.max_tokens', 8192),
            'max_upload_kb' => (int) config('art-assistant.upload.max_kb', 20480),
            'display_max_px' => (int) config('art-assistant.image.display_max_px', 2000),
            'thumb_max_px' => (int) config('art-assistant.image.thumb_max_px', 600),
            'prompts' => [],
        ];

        if (Schema::hasTable('art_assistant_settings')) {
            $row = DB::table('art_assistant_settings')->where('id', 1)->first();
            if ($row !== null) {
                foreach ((array) $row as $key => $value) {
                    if (array_key_exists($key, $defaults) && $value !== null) {
                        $defaults[$key] = $value;
                    }
                }
            }
        }

        $defaults['enabled'] = (bool) $defaults['enabled'];
        $defaults['temperature'] = (float) $defaults['temperature'];
        foreach (['max_tokens', 'max_upload_kb', 'display_max_px', 'thumb_max_px'] as $number) {
            $defaults[$number] = (int) $defaults[$number];
        }
        if (is_string($defaults['prompts'])) {
            $defaults['prompts'] = json_decode($defaults['prompts'], true) ?: [];
        }

        return $this->cache = $defaults;
    }

    /** @param array<string,mixed> $input */
    public function update(array $input): void
    {
        $updates = [];

        if (array_key_exists('enabled', $input)) {
            $updates['enabled'] = (bool) $input['enabled'];
        }

        foreach (['base_url', 'model', 'vision_model'] as $key) {
            if (array_key_exists($key, $input)) {
                $value = trim((string) $input[$key]);
                $updates[$key] = $value !== '' ? $value : null;
            }
        }

        foreach (['max_tokens', 'max_upload_kb', 'display_max_px', 'thumb_max_px'] as $key) {
            if (array_key_exists($key, $input)) {
                $updates[$key] = max(0, (int) $input[$key]);
            }
        }

        if (array_key_exists('temperature', $input)) {
            $updates['temperature'] = max(0, min(2, (float) $input['temperature']));
        }

        $key = trim((string) ($input['api_key'] ?? ''));
        if ($key !== '') {
            $updates['api_key'] = SecretBox::seal($key);
        } elseif (! empty($input['clear_key'])) {
            $updates['api_key'] = null;
        }

        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table('art_assistant_settings')->where('id', 1)->update($updates);
            $this->cache = null;
        }
    }

    public function enabled(): bool
    {
        return (bool) ($this->current()['enabled'] ?? true);
    }

    public function apiKey(): ?string
    {
        return SecretBox::open((string) ($this->current()['api_key'] ?? ''));
    }
}
