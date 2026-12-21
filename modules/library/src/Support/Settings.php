<?php

namespace Modules\Library\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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
            'api_enabled' => false,
            'api_key_hash' => null,
            'api_key_prefix' => null,
            'require_key_for_read' => false,
            'auto_publish' => false,
            'words_per_page' => (int) config('library.pages.words_per_page', 300),
            'results_per_page' => (int) config('library.search.results_per_page', 20),
            'min_query_length' => (int) config('library.search.min_query_length', 2),
            'enable_prefix' => true,
            'enable_near' => true,
            'near_distance' => (int) config('library.search.near_distance', 3),
            'show_summaries' => true,
            'books_per_page' => 12,
            'default_status' => 'draft',
        ];

        if (Schema::hasTable('library_settings')) {
            $row = DB::table('library_settings')->where('id', 1)->first();
            if ($row !== null) {
                foreach ((array) $row as $key => $value) {
                    if (array_key_exists($key, $defaults) && $value !== null) {
                        $defaults[$key] = $value;
                    }
                }
            }
        }

        foreach (['api_enabled', 'require_key_for_read', 'auto_publish', 'enable_prefix', 'enable_near', 'show_summaries'] as $flag) {
            $defaults[$flag] = (bool) $defaults[$flag];
        }
        foreach (['words_per_page', 'results_per_page', 'min_query_length', 'near_distance', 'books_per_page'] as $number) {
            $defaults[$number] = (int) $defaults[$number];
        }

        return $this->cache = $defaults;
    }

    public function enabled(): bool
    {
        return (bool) ($this->current()['api_enabled'] ?? false);
    }

    public function requireKeyForRead(): bool
    {
        return (bool) ($this->current()['require_key_for_read'] ?? false);
    }

    public function autoPublish(): bool
    {
        return (bool) ($this->current()['auto_publish'] ?? false);
    }

    /** @param array<string,mixed> $input */
    public function update(array $input): void
    {
        $updates = [];
        foreach (['api_enabled', 'require_key_for_read', 'auto_publish', 'enable_prefix', 'enable_near', 'show_summaries'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $updates[$flag] = (bool) $input[$flag];
            }
        }
        foreach (['words_per_page', 'results_per_page', 'min_query_length', 'near_distance', 'books_per_page'] as $number) {
            if (array_key_exists($number, $input)) {
                $updates[$number] = max(0, (int) $input[$number]);
            }
        }
        if (array_key_exists('default_status', $input)) {
            $status = (string) $input['default_status'];
            if (in_array($status, ['draft', 'published', 'archived'], true)) {
                $updates['default_status'] = $status;
            }
        }

        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table('library_settings')->where('id', 1)->update($updates);
            $this->cache = null;
        }
    }

    /** Generate a fresh key, enable the API and return the plaintext (shown once). */
    public function generateKey(): string
    {
        $key = 'lib_'.Str::random(48);
        $this->storeKey($key);

        return $key;
    }

    public function storeKey(string $key): void
    {
        DB::table('library_settings')->where('id', 1)->update([
            'api_enabled' => true,
            'api_key_hash' => hash('sha256', $key),
            'api_key_prefix' => mb_substr($key, 0, 12),
            'updated_at' => now(),
        ]);
        $this->cache = null;
    }

    public function disableApi(): void
    {
        DB::table('library_settings')->where('id', 1)->update([
            'api_enabled' => false,
            'updated_at' => now(),
        ]);
        $this->cache = null;
    }

    public function revokeKey(): void
    {
        DB::table('library_settings')->where('id', 1)->update([
            'api_key_hash' => null,
            'api_key_prefix' => null,
            'api_enabled' => false,
            'updated_at' => now(),
        ]);
        $this->cache = null;
    }

    public function hasKey(): bool
    {
        return (string) ($this->current()['api_key_hash'] ?? '') !== '';
    }

    public function keyPrefix(): ?string
    {
        $prefix = (string) ($this->current()['api_key_prefix'] ?? '');

        return $prefix !== '' ? $prefix : null;
    }

    public function verifyKey(?string $key): bool
    {
        $key = trim((string) $key);
        if ($key === '') {
            return false;
        }
        $hash = (string) ($this->current()['api_key_hash'] ?? '');
        if ($hash === '') {
            return false;
        }

        return hash_equals($hash, hash('sha256', $key));
    }
}
