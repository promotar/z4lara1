<?php

namespace Modules\ArtInpaChat;

/** Private, bounded diagnostics. Never store messages, credentials, URLs or exception text. */
final class ErrorTrace
{
    public static function path(): string
    {
        return TransientStore::root().'/diagnostics/errors.jsonl';
    }

    public static function record(string $code, array $context = []): void
    {
        $handle = null;
        try {
            PrivateFileStore::prepareDirectory(TransientStore::root());
            PrivateFileStore::prepareDirectory(dirname(self::path()));
            if (is_link(self::path())) return;
            $handle = @fopen(self::path(), 'c+');
            if (! $handle || ! flock($handle, LOCK_EX)) return;
            if (! @chmod(self::path(), 0600)) return;
            $entry = ['time' => gmdate('c'), 'error' => preg_match('/^[a-z0-9_]{1,64}$/D', $code) ? $code : 'unknown_error'];
            foreach (['request_id', 'chat_id'] as $key) {
                if (is_string($context[$key] ?? null) && \Illuminate\Support\Str::isUuid($context[$key])) $entry[$key] = $context[$key];
            }
            foreach (['http_status', 'upstream_status', 'elapsed_ms', 'connect_ms', 'curl_errno', 'timeout_seconds', 'retry_after', 'attempt', 'source_line'] as $key) {
                if (is_int($context[$key] ?? null) && $context[$key] >= 0) $entry[$key] = $context[$key];
            }
            if (is_string($context['exception_type'] ?? null) && preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,99}$/D', $context['exception_type'])) $entry['exception_type'] = $context['exception_type'];
            if (is_string($context['source_file'] ?? null) && preg_match('/^[A-Za-z0-9_.-]{1,100}\.php$/D', $context['source_file'])) $entry['source_file'] = $context['source_file'];
            if (in_array($context['operation'] ?? '', ['art_inpa.chat.v1', 'art_inpa.history.v1'], true)) $entry['operation'] = $context['operation'];
            $lines = [];
            // Ring buffer even when an old file contains more than 100 lines.
            while (($line = fgets($handle, 4096)) !== false) {
                if (! str_ends_with($line, "\n")) { while (($tail = fgets($handle, 4096)) !== false && ! str_ends_with($tail, "\n")) {} continue; }
                if (json_decode($line, true) === null) continue;
                $lines[] = $line;
                if (count($lines) > 99) array_shift($lines);
            }
            $lines[] = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
            rewind($handle);
            ftruncate($handle, 0);
            $remaining = implode('', $lines);
            while ($remaining !== '') {
                $written = fwrite($handle, $remaining);
                if ($written === false || $written === 0) break;
                $remaining = substr($remaining, $written);
            }
            fflush($handle);
        } catch (\Throwable) {
            // Diagnostics must never break a chat or fall back to a public/general log.
        } finally {
            if (is_resource($handle)) { flock($handle, LOCK_UN); fclose($handle); }
        }
    }

    public static function lines(): array
    {
        if (is_link(self::path()) || ! is_file(self::path())) return [];
        $handle = @fopen(self::path(), 'r');
        if (! $handle) return [];
        try {
            if (! flock($handle, LOCK_SH)) return [];
            $lines = [];
            while (($line = fgets($handle, 4096)) !== false) {
                $lines[] = rtrim($line);
                if (count($lines) > 100) array_shift($lines);
            }
            return $lines;
        } finally { flock($handle, LOCK_UN); fclose($handle); }
    }
}
