<?php

namespace Modules\Library\Support;

use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Small helper for credentials at rest. Uses Laravel's encrypter (APP_KEY) and
 * falls back to the raw value when the payload was written with another key,
 * so a rotated APP_KEY never breaks the settings page.
 */
final class SecretBox
{
    public static function seal(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        try {
            return Crypt::encryptString($value);
        } catch (Throwable) {
            return $value;
        }
    }

    public static function open(?string $value): ?string
    {
        $value = (string) $value;

        if ($value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return $value;
        }
    }

    public static function mask(?string $value): ?string
    {
        $value = (string) $value;

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) <= 12) {
            return str_repeat('•', mb_strlen($value));
        }

        return mb_substr($value, 0, 6).'…'.mb_substr($value, -4);
    }
}
