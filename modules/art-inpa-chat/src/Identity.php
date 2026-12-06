<?php

namespace Modules\ArtInpaChat;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class Identity
{
    public function __construct(public readonly string $id, public readonly ?int $userId, public readonly string $role, public readonly array $roles = []) {}

    public static function from(Request $request): self
    {
        if ($user = $request->user()) {
            $roles = method_exists($user, 'getRoleNames') ? $user->getRoleNames()->sort()->values()->all() : [];
            return new self('user-'.$user->getKey(), (int) $user->getKey(), (string) ($roles[0] ?? 'user'), $roles);
        }

        $prefix = 'guest-'.now(app(Settings::class)->all()['guest_timezone'])->format('Ymd').'-';
        $cookie = (string) $request->cookie('art_inpa_chat_guest', '');
        if (! str_starts_with($cookie, $prefix) || ! Str::isUuid(substr($cookie, strlen($prefix)))) {
            $cookie = $prefix.Str::uuid();
        }

        return new self($cookie, null, 'guest');
    }

    public function ttl(): int
    {
        $now = now(app(Settings::class)->all()['guest_timezone']);
        return max(1, (int) ceil($now->diffInSeconds($now->copy()->addDay()->startOfDay())));
    }
}
