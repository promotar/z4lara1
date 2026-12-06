<?php

namespace Modules\ArtInpaChat;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class Settings
{
    private ?array $values = null;

    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }
        $payload = DB::table('art_chat_settings')->where('id', 1)->value('payload');
        $stored = $payload ? json_decode(Crypt::decryptString($payload), true, 32, JSON_THROW_ON_ERROR) : [];

        return $this->values = array_merge([
            'enabled' => false,
            'webhook_url' => '',
            'webhook_token' => '',
            'default_plan_id' => null,
            'timeout' => 180,
            'guest_timezone' => 'Asia/Amman',
            'agent_roles' => [],
        ], $stored);
    }

    public function ready(): bool
    {
        $v = $this->all();

        return $v['enabled'] && $v['webhook_token'] !== '';
    }

    public function save(array $values): void
    {
        $values = array_merge($this->all(), $values);
        DB::table('art_chat_settings')->updateOrInsert(['id' => 1], [
            'payload' => Crypt::encryptString(json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
        ]);
        $this->values = $values;
    }
}
