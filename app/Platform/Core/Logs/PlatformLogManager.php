<?php

namespace App\Platform\Core\Logs;

use Illuminate\Support\Facades\Log;

class PlatformLogManager
{
    public function success(string $message, array $context = []): void
    {
        $this->write(storage_path('logs/platform-success.log'), 'SUCCESS', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->write(storage_path('logs/platform-error.log'), 'ERROR', $message, $context);
    }

    private function write(string $path, string $level, string $message, array $context): void
    {
        $this->rotateWhenOversized($path);

        $entry = sprintf('[%s] %s: %s %s', now()->toDateTimeString(), $level, $message, $context === [] ? '' : json_encode($context, JSON_UNESCAPED_SLASHES));

        try {
            file_put_contents($path, rtrim($entry).PHP_EOL, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $exception) {
            Log::warning('Platform log write failed.', [
                'path' => $path,
                'level' => $level,
                'message' => $message,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * Keep the platform logs bounded: rotate once the file passes the limit.
     * The previous file is kept as "<name>.1" (replaced on the next rotation).
     */
    private function rotateWhenOversized(string $path): void
    {
        $limit = (int) config('platform.log_max_bytes', 20 * 1024 * 1024);

        if ($limit <= 0 || ! is_file($path)) {
            return;
        }

        clearstatcache(true, $path);

        if ((int) @filesize($path) < $limit) {
            return;
        }

        @rename($path, $path.'.1');
    }
}
