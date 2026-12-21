<?php

use App\Models\User;
use App\Platform\Core\Services\PermissionManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('roles')) {
            return;
        }

        if (User::query()->exists()) {
            return;
        }

        $account = config('platform_bootstrap.default_super_admin');
        $email = trim((string) ($account['email'] ?? ''));
        $password = trim((string) ($account['password'] ?? ''));

        if ($email === '' || $password === '') {
            return;
        }

        $user = User::query()->forceCreate([
            'name' => $account['name'],
            'email' => $email,
            'email_verified_at' => now(),
            'password' => $password,
        ]);

        app(PermissionManager::class)->assignSuperAdmin($user);
    }

    public function down(): void
    {
        //
    }
};
