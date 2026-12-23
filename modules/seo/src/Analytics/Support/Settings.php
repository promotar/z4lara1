<?php

namespace Modules\Seo\Analytics\Support;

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

        $defaults = array_merge([
            'tracking_enabled' => true,
            'track_authenticated' => true,
            'exclude_bots' => true,
            'respect_dnt' => false,
            'geo_enabled' => true,
            'edge_headers_enabled' => true,
            'geo_endpoint' => null,
            'geo_timeout_ms' => 1200,
            'geo_mmdb_path' => null,
            'retention_days' => 0,
            'dashboard_days' => 30,
        ], (array) config('analytics.settings', []));

        try {
            if (Schema::hasTable('analytics_settings')) {
                $row = DB::table('analytics_settings')->where('id', 1)->first();
                if ($row !== null) {
                    foreach ((array) $row as $key => $value) {
                        if (array_key_exists($key, $defaults) && $value !== null) {
                            $defaults[$key] = $value;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Keep defaults before installation is complete.
        }

        foreach ([
            'tracking_enabled', 'track_authenticated', 'exclude_bots', 'respect_dnt',
            'geo_enabled', 'edge_headers_enabled',
        ] as $boolKey) {
            $defaults[$boolKey] = (bool) $defaults[$boolKey];
        }
        $defaults['geo_timeout_ms'] = max(200, min(5000, (int) $defaults['geo_timeout_ms']));
        $defaults['retention_days'] = max(0, min(3650, (int) $defaults['retention_days']));
        $defaults['dashboard_days'] = in_array((int) $defaults['dashboard_days'], [7, 30, 90, 365, 730], true)
            ? (int) $defaults['dashboard_days']
            : 30;
        $defaults['geo_endpoint'] = is_string($defaults['geo_endpoint']) && trim($defaults['geo_endpoint']) !== ''
            ? trim($defaults['geo_endpoint'])
            : null;
        $defaults['geo_mmdb_path'] = is_string($defaults['geo_mmdb_path']) && trim($defaults['geo_mmdb_path']) !== ''
            ? trim($defaults['geo_mmdb_path'])
            : null;

        return $this->cache = $defaults;
    }

    public function enabled(): bool
    {
        return (bool) ($this->current()['tracking_enabled'] ?? true);
    }

    /** @param array<string, mixed> $input */
    public function update(array $input, ?int $userId = null): void
    {
        $updates = [];
        foreach (['tracking_enabled', 'track_authenticated', 'exclude_bots', 'respect_dnt', 'geo_enabled', 'edge_headers_enabled'] as $key) {
            if (array_key_exists($key, $input)) {
                $updates[$key] = (bool) $input[$key];
            }
        }
        if (array_key_exists('geo_timeout_ms', $input)) {
            $updates['geo_timeout_ms'] = max(200, min(5000, (int) $input['geo_timeout_ms']));
        }
        if (array_key_exists('retention_days', $input)) {
            $updates['retention_days'] = max(0, min(3650, (int) $input['retention_days']));
        }
        if (array_key_exists('dashboard_days', $input)) {
            $updates['dashboard_days'] = in_array((int) $input['dashboard_days'], [7, 30, 90, 365, 730], true)
                ? (int) $input['dashboard_days']
                : 30;
        }
        foreach (['geo_endpoint', 'geo_mmdb_path'] as $key) {
            if (array_key_exists($key, $input)) {
                $value = trim((string) ($input[$key] ?? ''));
                $updates[$key] = $value === '' ? null : $value;
            }
        }

        if ($updates === []) {
            return;
        }

        $updates['updated_by'] = $userId;
        $updates['updated_at'] = now();

        try {
            if (! Schema::hasTable('analytics_settings')) {
                return;
            }
            if (DB::table('analytics_settings')->where('id', 1)->exists()) {
                DB::table('analytics_settings')->where('id', 1)->update($updates);
            } else {
                $updates['created_at'] = now();
                DB::table('analytics_settings')->insert(array_merge(['id' => 1], $updates));
            }
        } finally {
            $this->cache = null;
        }
    }
}
