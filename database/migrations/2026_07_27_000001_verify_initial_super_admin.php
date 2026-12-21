<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('users')
            || ! Schema::hasTable('roles')
            || ! Schema::hasTable('model_has_roles')
        ) {
            return;
        }

        try {
            $owner = User::query()
                ->role('super-admin')
                ->orderBy('id')
                ->first();
        } catch (RoleDoesNotExist) {
            // A fresh installer run creates the owner after migrations and
            // syncs default roles later; there is no initial owner to verify.
            return;
        }

        if ($owner !== null && $owner->email_verified_at === null) {
            $owner->forceFill(['email_verified_at' => now()])->save();
        }
    }

    public function down(): void
    {
        // Email verification is an identity fact and must not be rolled back.
    }
};
