<?php

namespace Modules\ArtAssistant\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

final class ArtistContext
{
    public function context(int $coreUserId): ?object
    {
        if ($coreUserId <= 0) {
            return null;
        }

        if (class_exists(\Modules\Exhibition\Application\Dashboard\ArtistDashboardAccess::class)) {
            try {
                return app(\Modules\Exhibition\Application\Dashboard\ArtistDashboardAccess::class)->context($coreUserId);
            } catch (Throwable) {
                return null;
            }
        }

        $row = DB::table('exhibition_artist_identities as identities')
            ->join('exhibition_artist_applications as applications', 'applications.core_user_id', '=', 'identities.core_user_id')
            ->where('identities.core_user_id', $coreUserId)
            ->whereIn('applications.state', ['approved', 'contract_pending', 'active'])
            ->whereIn('identities.state', ['active', 'restricted'])
            ->select('identities.id as artist_identity_id', 'identities.public_id as artist_public_id', 'identities.state as account_state')
            ->first();

        return $row ?: null;
    }

    public function canUse(int $coreUserId): bool
    {
        return $this->context($coreUserId) !== null;
    }
}
