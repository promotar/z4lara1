<?php

namespace Modules\Seo\Analytics\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class GbpSettings
{
    /** @return array<string, mixed> */
    public function current(bool $withSecrets = false): array
    {
        $defaults = [
            'enabled' => false,
            'auto_publish_articles' => true,
            'client_id' => null,
            'client_secret' => null,
            'access_token' => null,
            'refresh_token' => null,
            'token_expires_at' => null,
            'account_name' => null,
            'location_name' => null,
            'location_title' => null,
        ];

        if (Schema::hasTable('analytics_gbp_settings')) {
            try {
                $row = DB::table('analytics_gbp_settings')->where('id', 1)->first();
                if ($row !== null) {
                    foreach ((array) $row as $key => $value) {
                        if (array_key_exists($key, $defaults) && $value !== null) {
                            $defaults[$key] = $value;
                        }
                    }
                }
            } catch (Throwable) {
            }
        }

        $defaults['enabled'] = (bool) $defaults['enabled'];
        $defaults['auto_publish_articles'] = (bool) $defaults['auto_publish_articles'];

        if ($withSecrets) {
            foreach (['client_secret', 'access_token', 'refresh_token'] as $secretKey) {
                $defaults[$secretKey] = $this->decrypt($defaults[$secretKey]);
            }
        } else {
            $defaults['has_client_secret'] = $this->decrypt($defaults['client_secret']) !== null;
            $defaults['has_access_token'] = $this->decrypt($defaults['access_token']) !== null;
            $defaults['has_refresh_token'] = $this->decrypt($defaults['refresh_token']) !== null;
            unset($defaults['client_secret'], $defaults['access_token'], $defaults['refresh_token']);
            $defaults['connected'] = $defaults['has_access_token'] || $defaults['has_refresh_token'];
            $defaults['locations_count'] = count($this->locations());
            $defaults['active_locations_count'] = count($this->activeLocations());
        }

        return $defaults;
    }

    /** @param array<string, mixed> $input */
    public function update(array $input, ?int $userId = null): void
    {
        $updates = [];
        foreach (['enabled', 'auto_publish_articles'] as $key) {
            if (array_key_exists($key, $input)) {
                $updates[$key] = (bool) $input[$key];
            }
        }
        if (array_key_exists('client_id', $input)) {
            $value = trim((string) ($input['client_id'] ?? ''));
            $updates['client_id'] = $value === '' ? null : mb_substr($value, 0, 255, 'UTF-8');
        }
        $secret = trim((string) ($input['client_secret'] ?? ''));
        if ($secret !== '') {
            $updates['client_secret'] = $this->encrypt($secret);
        } elseif (! empty($input['clear_secret'])) {
            $updates['client_secret'] = null;
        }
        foreach (['account_name' => 191, 'location_name' => 191, 'location_title' => 255] as $key => $max) {
            if (array_key_exists($key, $input)) {
                $value = trim((string) ($input[$key] ?? ''));
                $updates[$key] = $value === '' ? null : mb_substr($value, 0, $max, 'UTF-8');
            }
        }

        if ($updates === []) {
            return;
        }
        $updates['updated_by'] = $userId;
        $updates['updated_at'] = now();
        $this->persist($updates);
    }

    public function rememberAccount(string $accountName): void
    {
        $this->persist([
            'account_name' => mb_substr(trim($accountName), 0, 191, 'UTF-8'),
            'updated_at' => now(),
        ]);
    }

    public function storeTokens(string $accessToken, ?string $refreshToken, ?\Carbon\CarbonInterface $expiresAt): void
    {
        $updates = [
            'access_token' => $this->encrypt($accessToken),
            'token_expires_at' => $expiresAt,
            'updated_at' => now(),
        ];
        if ($refreshToken !== null && trim($refreshToken) !== '') {
            $updates['refresh_token'] = $this->encrypt(trim($refreshToken));
        }
        $this->persist($updates);
    }

    public function clearTokens(): void
    {
        $this->persist([
            'access_token' => null,
            'refresh_token' => null,
            'token_expires_at' => null,
            'updated_at' => now(),
        ]);
    }

    public function isConfigured(): bool
    {
        $settings = $this->current(true);

        return (bool) $settings['enabled']
            && $settings['client_id'] !== null
            && $settings['client_secret'] !== null
            && ($settings['access_token'] !== null || $settings['refresh_token'] !== null)
            && $this->activeLocations() !== [];
    }

    /**
     * @return array<int, array{id:int,account_name:string,location_name:string,title:?string,address:?string,is_active:bool,sort_order:int}>
     */
    public function locations(bool $activeOnly = false): array
    {
        if (! Schema::hasTable('analytics_gbp_locations')) {
            return [];
        }
        try {
            $query = DB::table('analytics_gbp_locations');
            if ($activeOnly) {
                $query->where('is_active', true);
            }
            $rows = $query->orderBy('sort_order')->orderBy('id')->get();
        } catch (Throwable) {
            return [];
        }

        $locations = [];
        foreach ($rows as $row) {
            $locations[] = [
                'id' => (int) $row->id,
                'account_name' => (string) $row->account_name,
                'location_name' => (string) $row->location_name,
                'title' => $row->title !== null && trim((string) $row->title) !== '' ? (string) $row->title : null,
                'address' => $row->address !== null && trim((string) $row->address) !== '' ? (string) $row->address : null,
                'is_active' => (bool) $row->is_active,
                'sort_order' => (int) ($row->sort_order ?? 0),
            ];
        }

        return $locations;
    }

    /** @return array<int, array{id:int,account_name:string,location_name:string,title:?string,address:?string,is_active:bool,sort_order:int}> */
    public function activeLocations(): array
    {
        return $this->locations(true);
    }

    /**
     * @return array{id:int,account_name:string,location_name:string,title:?string,address:?string,is_active:bool,sort_order:int}
     */
    public function linkLocation(string $accountName, string $locationName, ?string $title = null, ?string $address = null): array
    {
        if (! Schema::hasTable('analytics_gbp_locations')) {
            return [
                'id' => 0,
                'account_name' => $accountName,
                'location_name' => $locationName,
                'title' => $title,
                'address' => $address,
                'is_active' => true,
                'sort_order' => 0,
            ];
        }

        $accountName = mb_substr(trim($accountName), 0, 191, 'UTF-8');
        $locationName = mb_substr(trim($locationName), 0, 191, 'UTF-8');
        $title = $title !== null && trim($title) !== '' ? mb_substr(trim($title), 0, 255, 'UTF-8') : null;
        $address = $address !== null && trim($address) !== '' ? mb_substr(trim($address), 0, 500, 'UTF-8') : null;

        $existing = DB::table('analytics_gbp_locations')->where('location_name', $locationName)->first();
        if ($existing !== null) {
            $updates = ['account_name' => $accountName, 'is_active' => true, 'updated_at' => now()];
            if ($title !== null) {
                $updates['title'] = $title;
            }
            if ($address !== null) {
                $updates['address'] = $address;
            }
            DB::table('analytics_gbp_locations')->where('id', $existing->id)->update($updates);
            $id = (int) $existing->id;
        } else {
            $nextOrder = (int) DB::table('analytics_gbp_locations')->max('sort_order') + 1;
            $id = (int) DB::table('analytics_gbp_locations')->insertGetId([
                'account_name' => $accountName,
                'location_name' => $locationName,
                'title' => $title,
                'address' => $address,
                'is_active' => true,
                'sort_order' => $nextOrder,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ($this->locations() as $location) {
            if ($location['id'] === $id) {
                return $location;
            }
        }

        return [
            'id' => $id,
            'account_name' => $accountName,
            'location_name' => $locationName,
            'title' => $title,
            'address' => $address,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /** @return array{id:int,account_name:string,location_name:string,title:?string,address:?string,is_active:bool,sort_order:int}|null */
    public function toggleLocation(int $id): ?array
    {
        if (! Schema::hasTable('analytics_gbp_locations')) {
            return null;
        }
        $row = DB::table('analytics_gbp_locations')->where('id', $id)->first();
        if ($row === null) {
            return null;
        }
        DB::table('analytics_gbp_locations')->where('id', $id)->update([
            'is_active' => ! (bool) $row->is_active,
            'updated_at' => now(),
        ]);
        foreach ($this->locations() as $location) {
            if ($location['id'] === $id) {
                return $location;
            }
        }

        return null;
    }

    public function deleteLocation(int $id): bool
    {
        if (! Schema::hasTable('analytics_gbp_locations')) {
            return false;
        }
        $deleted = DB::table('analytics_gbp_locations')->where('id', $id)->delete();

        return $deleted > 0;
    }

    /** @param array<string, mixed> $updates */
    private function persist(array $updates): void
    {
        if (! Schema::hasTable('analytics_gbp_settings')) {
            return;
        }
        if (DB::table('analytics_gbp_settings')->where('id', 1)->exists()) {
            DB::table('analytics_gbp_settings')->where('id', 1)->update($updates);
        } else {
            $updates['created_at'] = now();
            DB::table('analytics_gbp_settings')->insert(array_merge(['id' => 1], $updates));
        }
    }

    private function encrypt(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : '';
        if ($value === '') {
            return null;
        }
        try {
            return Crypt::encryptString($value);
        } catch (Throwable) {
            return base64_encode($value);
        }
    }

    private function decrypt(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : '';
        if ($value === '') {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            $decoded = base64_decode($value, true);
            return is_string($decoded) ? $decoded : null;
        }
    }
}
