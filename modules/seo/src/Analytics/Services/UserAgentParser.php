<?php

namespace Modules\Seo\Analytics\Services;

final class UserAgentParser
{
    /** @return array{device_type:string,browser:string,os:string,is_bot:bool} */
    public function parse(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);
        $lower = strtolower($ua);

        $botPattern = (string) config('analytics.bots', '/(bot|crawler|spider)/i');
        $isBot = $ua === '' || @preg_match($botPattern, $ua) === 1;

        $device = 'desktop';
        if ($isBot) {
            $device = 'bot';
        } elseif (preg_match('/ipad|tablet|playbook|silk/i', $ua) === 1) {
            $device = 'tablet';
        } elseif (preg_match('/mobile|android|iphone|ipod|windows phone|opera mini|iemobile/i', $ua) === 1) {
            $device = 'mobile';
        }

        $browser = 'Other';
        if (preg_match('/edg(?:e|a|ios)?\//i', $ua) === 1) {
            $browser = 'Edge';
        } elseif (preg_match('/samsungbrowser\//i', $ua) === 1) {
            $browser = 'Samsung Internet';
        } elseif (preg_match('/opr\/|opera\//i', $ua) === 1) {
            $browser = 'Opera';
        } elseif (preg_match('/firefox\/|fxios\//i', $ua) === 1) {
            $browser = 'Firefox';
        } elseif (preg_match('/chrome\/|crios\//i', $ua) === 1) {
            $browser = 'Chrome';
        } elseif (preg_match('/safari\//i', $ua) === 1) {
            $browser = 'Safari';
        } elseif (preg_match('/msie |trident\//i', $ua) === 1) {
            $browser = 'Internet Explorer';
        }

        $os = 'Other';
        if (str_contains($lower, 'windows')) {
            $os = 'Windows';
        } elseif (str_contains($lower, 'android')) {
            $os = 'Android';
        } elseif (preg_match('/iphone|ipad|ipod|ios/i', $ua) === 1) {
            $os = 'iOS';
        } elseif (str_contains($lower, 'mac os') || str_contains($lower, 'macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($lower, 'cros')) {
            $os = 'ChromeOS';
        } elseif (str_contains($lower, 'linux')) {
            $os = 'Linux';
        }

        return [
            'device_type' => $device,
            'browser' => $browser,
            'os' => $os,
            'is_bot' => $isBot,
        ];
    }
}
