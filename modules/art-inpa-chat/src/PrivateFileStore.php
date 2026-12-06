<?php

namespace Modules\ArtInpaChat;

use Illuminate\Cache\FileLock;
use Illuminate\Cache\FileStore;

final class PrivateFileStore extends FileStore
{
    public static function prepareDirectory(string $directory): void
    {
        try {
            if (is_link($directory)) {
                throw new \RuntimeException('Symbolic links are not allowed in chat storage.');
            }
            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new \RuntimeException('Unable to create chat storage.');
            }
            clearstatcache(true, $directory);
            if ((fileperms($directory) & 0777) !== 0700 && ! chmod($directory, 0700)) {
                throw new \RuntimeException('Unable to secure chat storage.');
            }
        } catch (\Throwable) {
            throw new ChatError('storage_unavailable', 'تعذّر فتح المحادثة بسبب صلاحيات التخزين المؤقت. يرجى إبلاغ إدارة الموقع للتحقق من صلاحيات مجلد التخزين.', 503);
        }
    }

    protected function ensureCacheDirectoryExists($path)
    {
        $root = rtrim($this->directory, '/');
        $directory = dirname($path);
        if (! str_starts_with($directory, $root.'/') && $directory !== $root) {
            throw new \LogicException('Cache directory must be inside its configured root.');
        }
        self::prepareDirectory($root);
        $relative = ltrim(substr($directory, strlen($root)), '/');
        foreach ($relative === '' ? [] : explode('/', $relative) as $part) {
            $root .= '/'.$part;
            self::prepareDirectory($root);
        }
    }

    protected function getPayload($key)
    {
        // Repair legacy directory modes before reading, so existing quota data is not lost.
        $this->ensureCacheDirectoryExists($this->path($key));

        return parent::getPayload($key);
    }

    public function lock($name, $seconds = 0, $owner = null)
    {
        // The base implementation also prepares the parent of lockDirectory.
        // Keep all directory changes within this plugin's own cache/lock roots.
        return new FileLock(
            new self($this->files, $this->lockDirectory ?? $this->directory, 0600),
            "file-store-lock:{$name}",
            $seconds,
            $owner
        );
    }
}
