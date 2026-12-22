<?php

namespace Modules\ContentApi\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Modules\ContentApi\Resources\ResourceRegistry;

final class TokenService
{
    public function __construct(private readonly ResourceRegistry $resources)
    {
    }

    /**
     * @param list<string> $scopes
     * @return array{token:string, record:object}
     */
    public function create(string $name, array $scopes, ?int $expiresInDays = null, ?int $createdBy = null): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Token name is required and must not exceed 120 characters.');
        }

        $allowed = $this->resources->allowedScopes();
        $scopes = array_values(array_unique(array_filter(array_map(
            static fn (mixed $scope): string => trim((string) $scope),
            $scopes,
        ))));

        if (in_array('*', $scopes, true)) {
            $scopes = ['*'];
        } else {
            $scopes = array_values(array_intersect($scopes, $allowed));
        }

        if ($scopes === []) {
            throw new InvalidArgumentException('Choose at least one valid token scope.');
        }

        if ($expiresInDays !== null) {
            $expiresInDays = max(1, min(3650, $expiresInDays));
        }

        $plain = 'z4ca_'.bin2hex(random_bytes(24));
        $now = now();
        $expiresAt = $expiresInDays !== null ? $now->copy()->addDays($expiresInDays) : null;

        $id = DB::table('content_api_tokens')->insertGetId([
            'name' => $name,
            'token_prefix' => substr($plain, 0, 12),
            'token_hash' => hash('sha256', $plain),
            'scopes' => json_encode($scopes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_by' => $createdBy,
            'expires_at' => $expiresAt,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $record = DB::table('content_api_tokens')->where('id', $id)->first();
        if ($record === null) {
            throw new \RuntimeException('The API token could not be created.');
        }

        return ['token' => $plain, 'record' => $record];
    }

    public function findActive(string $plain): ?object
    {
        $plain = trim($plain);
        if ($plain === '' || strlen($plain) < 24 || ! str_starts_with($plain, 'z4ca_')) {
            return null;
        }

        if (! Schema::hasTable('content_api_tokens')) {
            return null;
        }

        $record = DB::table('content_api_tokens')
            ->where('token_hash', hash('sha256', $plain))
            ->first();

        if ($record === null || $record->revoked_at !== null) {
            return null;
        }

        if ($record->expires_at !== null && now()->greaterThan($record->expires_at)) {
            return null;
        }

        DB::table('content_api_tokens')
            ->where('id', $record->id)
            ->update(['last_used_at' => now(), 'updated_at' => now()]);

        return $record;
    }

    /** @return list<object> */
    public function all(): array
    {
        if (! Schema::hasTable('content_api_tokens')) {
            return [];
        }

        return DB::table('content_api_tokens')
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    public function revoke(int $id): bool
    {
        if (! Schema::hasTable('content_api_tokens')) {
            return false;
        }

        return DB::table('content_api_tokens')
            ->where('id', $id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]) > 0;
    }

    public function delete(int $id): bool
    {
        if (! Schema::hasTable('content_api_tokens')) {
            return false;
        }

        return DB::table('content_api_tokens')->where('id', $id)->delete() > 0;
    }

    public function allows(object $token, string $scope): bool
    {
        $scopes = json_decode((string) ($token->scopes ?? '[]'), true);
        $scopes = is_array($scopes) ? $scopes : [];

        if (in_array('*', $scopes, true) || in_array($scope, $scopes, true)) {
            return true;
        }

        if (str_contains($scope, ':')) {
            [$resource] = explode(':', $scope, 2);

            return in_array($resource.':*', $scopes, true);
        }

        return false;
    }

    public function isExpired(object $token): bool
    {
        return $token->expires_at !== null && now()->greaterThan($token->expires_at);
    }

    /** @return list<string> */
    public function scopesOf(object $token): array
    {
        $scopes = json_decode((string) ($token->scopes ?? '[]'), true);

        return is_array($scopes) ? array_values(array_map('strval', $scopes)) : [];
    }
}
