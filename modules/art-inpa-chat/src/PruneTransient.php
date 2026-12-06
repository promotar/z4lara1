<?php

namespace Modules\ArtInpaChat;

use Illuminate\Console\Command;

final class PruneTransient extends Command
{
    protected $signature = 'art-inpa-chat:prune';
    protected $description = 'Remove expired temporary chat data; never deletes upstream messages or platform records.';

    public function handle(): int
    {
        $removed = 0;
        foreach (['transient', 'locks'] as $directory) {
            $root = TransientStore::root().'/'.$directory;
            if (! is_dir($root) || is_link($root)) continue;
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (! $file->isFile() || $file->isLink()) continue;
                $handle = fopen($file->getPathname(), 'r+');
                if (! $handle) continue;
                if (flock($handle, LOCK_EX | LOCK_NB)) {
                    $expires = fread($handle, 10);
                    if (strlen($expires) === 10 && ctype_digit($expires) && (int) $expires <= time()) {
                        if (unlink($file->getPathname())) $removed++;
                    }
                    flock($handle, LOCK_UN);
                }
                fclose($handle);
            }
        }
        $this->info('Expired temporary entries removed: '.$removed);
        return self::SUCCESS;
    }
}
