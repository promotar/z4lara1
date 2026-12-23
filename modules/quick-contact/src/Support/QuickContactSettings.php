<?php

namespace Modules\QuickContact\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class QuickContactSettings
{
    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    /** @return array<string, mixed> */
    public function current(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $defaults = [
            'enabled' => (bool) config('quick-contact.defaults.enabled', true),
            'whatsapp_url' => config('quick-contact.defaults.whatsapp_url'),
            'location_url' => config('quick-contact.defaults.location_url'),
            'popup_text_ar' => config('quick-contact.defaults.popup_text_ar'),
            'popup_text_en' => config('quick-contact.defaults.popup_text_en'),
        ];

        if (Schema::hasTable('quick_contact_settings')) {
            $row = DB::table('quick_contact_settings')->where('id', 1)->first();
            if ($row !== null) {
                foreach ((array) $row as $key => $value) {
                    if (array_key_exists($key, $defaults)) {
                        $defaults[$key] = $value;
                    }
                }
            }
        }

        $defaults['enabled'] = (bool) $defaults['enabled'];
        $defaults['whatsapp_url'] = self::normalizeWhatsapp($defaults['whatsapp_url']);
        $defaults['location_url'] = self::normalizeLocation($defaults['location_url']);
        foreach (['popup_text_ar', 'popup_text_en'] as $key) {
            $value = trim((string) ($defaults[$key] ?? ''));
            $defaults[$key] = $value === '' ? null : $value;
        }

        return $this->cache = $defaults;
    }

    /** @param array<string, mixed> $input */
    public function update(array $input): void
    {
        $values = [
            'enabled' => (bool) ($input['enabled'] ?? false),
            'whatsapp_url' => self::normalizeWhatsapp($input['whatsapp_url'] ?? null),
            'location_url' => self::normalizeLocation($input['location_url'] ?? null),
            'updated_at' => now(),
        ];

        foreach (['popup_text_ar', 'popup_text_en'] as $key) {
            if (array_key_exists($key, $input)) {
                $value = trim((string) $input[$key]);
                $values[$key] = $value === '' ? null : $value;
            }
        }

        if (Schema::hasTable('quick_contact_settings')) {
            DB::table('quick_contact_settings')->updateOrInsert(['id' => 1], $values + [
                'created_at' => now(),
            ]);
        }

        $this->cache = null;
    }

    /** @return array<string, mixed> */
    public function publicConfig(?string $locale = null): array
    {
        $settings = $this->current();
        $locale = $locale ?: app()->getLocale();
        $isEnglish = str_starts_with(strtolower($locale), 'en');
        $whatsapp = $settings['whatsapp_url'];
        $location = $settings['location_url'];

        $customText = trim((string) ($isEnglish ? ($settings['popup_text_en'] ?? '') : ($settings['popup_text_ar'] ?? '')));
        if ($customText === '') {
            if ($whatsapp !== null && $location !== null) {
                $customText = __('quick-contact::front.popup_both');
            } elseif ($whatsapp !== null) {
                $customText = __('quick-contact::front.popup_whatsapp');
            } elseif ($location !== null) {
                $customText = __('quick-contact::front.popup_location');
            }
        }

        return [
            'enabled' => (bool) $settings['enabled'] && ($whatsapp !== null || $location !== null),
            'whatsapp_url' => $whatsapp,
            'location_url' => $location,
            'dir' => $isEnglish ? 'ltr' : 'rtl',
            'strings' => [
                'whatsapp_label' => __('quick-contact::front.whatsapp_label'),
                'location_label' => __('quick-contact::front.location_label'),
                'popup' => $customText,
                'popup_close' => __('quick-contact::front.popup_close'),
            ],
        ];
    }

    public static function normalizeWhatsapp(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^[+]?[0-9\s\-().]{6,}$/', $value) === 1) {
            $digits = preg_replace('/\D+/', '', $value);

            return is_string($digits) && $digits !== '' ? 'https://wa.me/'.$digits : null;
        }

        return self::normalizeHttpUrl($value);
    }

    public static function normalizeLocation(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^-?\d{1,2}(?:\.\d+)?\s*,\s*-?\d{1,3}(?:\.\d+)?$/', $value) === 1) {
            $coordinates = preg_replace('/\s+/', '', $value);

            return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode((string) $coordinates);
        }

        return self::normalizeHttpUrl($value);
    }

    private static function normalizeHttpUrl(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '//')) {
            $value = 'https:'.$value;
        } elseif (preg_match('/^[a-z][a-z0-9+.-]*:\/\//i', $value) !== 1) {
            $value = 'https://'.$value;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        $host = (string) parse_url($value, PHP_URL_HOST);
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_URL) !== false ? $value : null;
    }
}
