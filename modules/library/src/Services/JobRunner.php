<?php

namespace Modules\Library\Services;

/**
 * Starts background CLI work without requiring a queue worker. The platform
 * image has proc_open enabled; the webhook should never block on model calls.
 */
final class JobRunner
{
    public function dispatch(int $jobId): bool
    {
        return $this->spawn('library:ingest', ['--job' => (string) $jobId]);
    }

    /** @param array<string,string> $options */
    public function spawn(string $command, array $options = [], ?string $logSuffix = null): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }

        $artisan = base_path('artisan');
        if (! is_file($artisan)) {
            return false;
        }

        // Under mod_php PHP_BINARY points at Apache; PHP_BINDIR.'/php' is the CLI.
        $php = is_file(PHP_BINDIR.'/php') ? PHP_BINDIR.'/php' : 'php';
        $parts = [escapeshellarg($php), escapeshellarg($artisan), $command];

        foreach ($options as $key => $value) {
            $parts[] = escapeshellarg($key).'='.escapeshellarg($value);
        }

        $log = storage_path('logs/library-'.($logSuffix ?? preg_replace('/\W+/', '-', $command)).'.log');
        $line = implode(' ', $parts);
        $wrapped = 'setsid sh -c '.escapeshellarg($line.' >> '.escapeshellarg($log).' 2>&1').' > /dev/null 2>&1 &';

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($wrapped, $descriptors, $pipes);
        if (! is_resource($process)) {
            return false;
        }

        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        proc_close($process);

        return true;
    }
}
