<?php

namespace Modules\ArtInpaChat;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UserDeletionParticipant implements \App\Platform\Core\Contracts\UserDeletionParticipant
{
    public function pluginSlug(): string { return 'art-inpa-chat'; }
    public function blockers(User $user): array { return []; }
    public function cleanup(User $user): void
    {
        foreach (['usage', 'conversations', 'profiles'] as $table) {
            DB::table('art_chat_'.$table)->where('user_id', $user->getKey())->delete();
        }
    }
}
