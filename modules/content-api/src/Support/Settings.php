<?php

namespace Modules\ContentApi\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    /** @return array<string, mixed> */
    public function current(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $defaults = (array) config('content-api.settings', []);
        $defaults = array_merge([
            'api_enabled' => false,
            'max_upload_kb' => 10240,
            'rate_limit_per_minute' => 120,
            'audit_enabled' => true,
            'resource_toggles' => [],
        ], $defaults);

        try {
            if (Schema::hasTable('content_api_settings')) {
                $row = DB::table('content_api_settings')->where('id', 1)->first();
                if ($row !== null) {
                    foreach ((array) $row as $key => $value) {
                        if (array_key_exists($key, $defaults) && $value !== null) {
                            $defaults[$key] = $value;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Keep defaults when the plugin is not fully installed yet.
        }

        $defaults['api_enabled'] = (bool) $defaults['api_enabled'];
        $defaults['audit_enabled'] = (bool) $defaults['audit_enabled'];
        $defaults['max_upload_kb'] = max(128, min(51200, (int) $defaults['max_upload_kb']));
        $defaults['rate_limit_per_minute'] = max(1, min(6000, (int) $defaults['rate_limit_per_minute']));

        $toggles = $defaults['resource_toggles'];
        if (is_string($toggles)) {
            $toggles = json_decode($toggles, true);
        }
        $defaults['resource_toggles'] = is_array($toggles) ? $toggles : [];

        return $this->cache = $defaults;
    }

    public function enabled(): bool
    {
        return (bool) ($this->current()['api_enabled'] ?? false);
    }

    public function auditEnabled(): bool
    {
        return (bool) ($this->current()['audit_enabled'] ?? true);
    }

    public function resourceEnabled(string $key): bool
    {
        $toggles = (array) ($this->current()['resource_toggles'] ?? []);

        return ! array_key_exists($key, $toggles) || (bool) $toggles[$key];
    }

    /** @param array<string, mixed> $input */
    public function update(array $input, ?int $userId = null): void
    {
        $updates = [];

        if (array_key_exists('api_enabled', $input)) {
            $updates['api_enabled'] = (bool) $input['api_enabled'];
        }
        if (array_key_exists('audit_enabled', $input)) {
            $updates['audit_enabled'] = (bool) $input['audit_enabled'];
        }
        if (array_key_exists('max_upload_kb', $input)) {
            $updates['max_upload_kb'] = max(128, min(51200, (int) $input['max_upload_kb']));
        }
        if (array_key_exists('rate_limit_per_minute', $input)) {
            $updates['rate_limit_per_minute'] = max(1, min(6000, (int) $input['rate_limit_per_minute']));
        }
        if (array_key_exists('resources', $input) && is_array($input['resources'])) {
            $toggles = [];
            foreach ($input['resources'] as $key => $enabled) {
                if (is_string($key) && preg_match('/^[a-z0-9-]+$/', $key) === 1) {
                    $toggles[$key] = (bool) $enabled;
                }
            }
            $updates['resource_toggles'] = json_encode($toggles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        if ($updates === []) {
            return;
        }

        $updates['updated_by'] = $userId;
        $updates['updated_at'] = now();

        try {
            if (! Schema::hasTable('content_api_settings')) {
                return;
            }
            $exists = DB::table('content_api_settings')->where('id', 1)->exists();
            if ($exists) {
                DB::table('content_api_settings')->where('id', 1)->update($updates);
            } else {
                $updates['created_at'] = now();
                DB::table('content_api_settings')->insert(array_merge(['id' => 1], $updates));
            }
        } finally {
            $this->cache = null;
        }
    }
}
