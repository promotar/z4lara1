<?php

namespace Modules\Chat\Services;

/**
 * Starts the content sync in the background without needing a queue worker.
 */
final class SyncRunner
{
    public function runRecord(string $table, int $id): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }

        $artisan = base_path('artisan');
        if (! is_file($artisan)) {
            return false;
        }

        $php = is_file(PHP_BINDIR.'/php') ? PHP_BINDIR.'/php' : 'php';
        $log = storage_path('logs/chat-sync-record.log');
        $line = escapeshellarg($php).' '.escapeshellarg($artisan)
            .' chat:sync-record --table='.escapeshellarg($table).' --id='.escapeshellarg((string) $id);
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

    public function run(string $only = 'all'): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }

        $artisan = base_path('artisan');
        if (! is_file($artisan)) {
            return false;
        }

        $php = is_file(PHP_BINDIR.'/php') ? PHP_BINDIR.'/php' : 'php';
        $log = storage_path('logs/chat-sync-content.log');
        $line = escapeshellarg($php).' '.escapeshellarg($artisan).' chat:sync-content --only='.escapeshellarg($only);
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
