<?php

namespace Modules\ArtInpaChat;

use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Crypt;

final class TransientStore
{
    public static function root(): string
    {
        return rtrim(config('filesystems.disks.local.root', storage_path('app/private')), '/').'/art-inpa-chat';
    }

    public function cache(): Repository
    {
        PrivateFileStore::prepareDirectory(self::root());

        return new Repository((new PrivateFileStore(app('files'), self::root().'/transient', 0600))
            ->setLockDirectory(self::root().'/locks'));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->cache()->get($key);

        return $value === null ? $default : json_decode(Crypt::decryptString($value), true, 64, JSON_THROW_ON_ERROR);
    }

    public function put(string $key, mixed $value, int $seconds = 86400): void
    {
        $this->cache()->put($key, Crypt::encryptString(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), $seconds);
    }

    public function lock(string $key, int $seconds = 240): mixed
    {
        return $this->cache()->lock($key, $seconds);
    }
}
