<?php

namespace Modules\Library\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class IngestSettings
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
            'publish_status' => 'draft',
            'auto_create_book' => false,
            'auto_create_chapter' => true,
            'default_book_slug' => null,
            'max_text_chars' => (int) config('library.ingest.max_text_chars', 200000),
            'vector_driver' => (string) config('library.vector.driver', 'bridge'),
            'vector_bridge_url' => (string) config('library.vector.bridge_url', ''),
            'vector_bridge_token' => (string) config('library.vector.bridge_token', ''),
            'vector_collection' => (string) config('library.vector.collection', 'library'),
            'embedding_model' => 'ollama/bge-m3',
            'embedding_dims' => (int) config('library.ai.stages.embed.dimensions', 1024),
            'allowed_hosts' => implode("\n", (array) config('library.ingest.allowed_hosts', [])),
        ];

        if (Schema::hasTable('library_ingest_settings')) {
            $row = DB::table('library_ingest_settings')->where('id', 1)->first();
            if ($row !== null) {
                foreach ((array) $row as $key => $value) {
                    if (array_key_exists($key, $defaults) && $value !== null) {
                        $defaults[$key] = $value;
                    }
                }
            }
        }

        foreach (['enabled', 'auto_create_book', 'auto_create_chapter'] as $flag) {
            $defaults[$flag] = (bool) $defaults[$flag];
        }
        foreach (['max_text_chars', 'embedding_dims'] as $number) {
            $defaults[$number] = (int) $defaults[$number];
        }

        return $this->cache = $defaults;
    }

    /** @param array<string,mixed> $input */
    public function update(array $input): void
    {
        $updates = [];

        foreach (['enabled', 'auto_create_book', 'auto_create_chapter'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $updates[$flag] = (bool) $input[$flag];
            }
        }

        if (array_key_exists('publish_status', $input) && in_array($input['publish_status'], ['draft', 'published'], true)) {
            $updates['publish_status'] = (string) $input['publish_status'];
        }

        foreach (['default_book_slug', 'vector_bridge_url', 'vector_collection', 'embedding_model'] as $key) {
            if (array_key_exists($key, $input)) {
                $value = trim((string) $input[$key]);
                $updates[$key] = $value === '' ? null : $value;
            }
        }

        foreach (['max_text_chars', 'embedding_dims'] as $key) {
            if (array_key_exists($key, $input)) {
                $updates[$key] = max(0, (int) $input[$key]);
            }
        }

        if (array_key_exists('vector_driver', $input) && in_array($input['vector_driver'], ['bridge', 'pdo', 'none'], true)) {
            $updates['vector_driver'] = (string) $input['vector_driver'];
        }

        if (array_key_exists('vector_bridge_token', $input)) {
            $token = trim((string) $input['vector_bridge_token']);
            if ($token !== '') {
                $updates['vector_bridge_token'] = SecretBox::seal($token);
            }
        }

        if (array_key_exists('allowed_hosts', $input)) {
            $lines = preg_split('/[\s,]+/', (string) $input['allowed_hosts']) ?: [];
            $lines = array_values(array_filter(array_map('trim', $lines)));
            $updates['allowed_hosts'] = implode("\n", $lines);
        }

        if ($updates !== []) {
            $updates['updated_at'] = now();
            DB::table('library_ingest_settings')->where('id', 1)->update($updates);
            $this->cache = null;
        }
    }

    public function enabled(): bool
    {
        return (bool) ($this->current()['enabled'] ?? true);
    }

    public function vectorToken(): ?string
    {
        return SecretBox::open((string) ($this->current()['vector_bridge_token'] ?? ''));
    }

    /** @return list<string> */
    public function allowedHosts(): array
    {
        $raw = (string) ($this->current()['allowed_hosts'] ?? '');
        $hosts = preg_split('/[\s,]+/', $raw) ?: [];

        return array_values(array_filter(array_map('strtolower', array_map('trim', $hosts))));
    }
}
