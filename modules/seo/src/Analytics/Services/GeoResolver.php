<?php

namespace Modules\Seo\Analytics\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Locale;
use Modules\Seo\Analytics\Support\Settings;
use Throwable;

final class GeoResolver
{
    public function __construct(private readonly Settings $settings)
    {
    }

    /**
     * @return array{country_code:?string,country_name:?string,region:?string,city:?string,source:string}
     */
    public function resolve(?string $ip, Request $request): array
    {
        $empty = $this->emptyResult();
        $settings = $this->settings->current();
        if (! $settings['geo_enabled']) {
            return array_merge($empty, ['source' => 'disabled']);
        }

        if ($settings['edge_headers_enabled']) {
            $edge = $this->fromEdgeHeaders($request);
            if ($edge !== null) {
                return $edge;
            }
        }

        $ip = trim((string) $ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return array_merge($empty, ['source' => 'local']);
        }

        $mmdbPath = $settings['geo_mmdb_path'];
        $endpoint = $settings['geo_endpoint'];
        if ($mmdbPath === null && $endpoint === null) {
            return array_merge($empty, ['source' => 'none']);
        }

        $ipHash = $this->ipHash($ip);
        $cached = $this->fromCache($ipHash);
        if ($cached !== null) {
            return $cached;
        }

        if ($mmdbPath !== null) {
            $mmdb = $this->fromMmdb($ip, $mmdbPath);
            if ($mmdb !== null) {
                $this->storeCache($ipHash, $mmdb, (int) config('analytics.geo.cache_days', 30));
                return $mmdb;
            }
        }

        if ($endpoint !== null) {
            $endpointResult = $this->fromEndpoint($ip, $endpoint, (int) $settings['geo_timeout_ms']);
            if ($endpointResult !== null && $endpointResult['country_code'] !== null) {
                $this->storeCache($ipHash, $endpointResult, (int) config('analytics.geo.cache_days', 30));
                return $endpointResult;
            }
            $this->storeCache($ipHash, array_merge($empty, ['source' => 'failed']), 0, (int) config('analytics.geo.failure_cache_hours', 24));
        }

        return $empty;
    }

    /** @return array{country_code:?string,country_name:?string,region:?string,city:?string,source:string} */
    private function emptyResult(): array
    {
        return [
            'country_code' => null,
            'country_name' => null,
            'region' => null,
            'city' => null,
            'source' => 'none',
        ];
    }

    /** @return array{country_code:?string,country_name:?string,region:?string,city:?string,source:string}|null */
    private function fromEdgeHeaders(Request $request): ?array
    {
        $code = null;
        $region = null;
        $city = null;

        $countryHeaders = [
            'CF-IPCountry',
            'CloudFront-Viewer-Country',
            'X-Vercel-IP-Country',
            'X-AppEngine-Country',
            'X-Geo-Country',
            'X-Country-Code',
        ];
        $regionHeaders = [
            'CF-Region',
            'CF-Region-Code',
            'CloudFront-Viewer-Country-Region',
            'X-Vercel-IP-Country-Region',
            'X-AppEngine-Region',
            'X-Geo-Region',
            'X-Region',
        ];
        $cityHeaders = [
            'CloudFront-Viewer-City',
            'X-Vercel-IP-City',
            'X-AppEngine-City',
            'X-Geo-City',
            'CF-IPCity',
            'X-City',
        ];

        foreach ($countryHeaders as $header) {
            $value = $this->headerValue($request, $header, 8);
            if ($value !== null) {
                $candidate = strtoupper($value);
                if (preg_match('/^[A-Z]{2}$/', $candidate) === 1 && ! in_array($candidate, ['XX', 'T1'], true)) {
                    $code = $candidate;
                    break;
                }
            }
        }

        if ($code === null) {
            return null;
        }

        foreach ($regionHeaders as $header) {
            $value = $this->headerValue($request, $header, 150);
            if ($value !== null) {
                $region = $value;
                if (str_starts_with(strtoupper($region), $code.'-')) {
                    $region = substr($region, strlen($code) + 1);
                }
                break;
            }
        }
        foreach ($cityHeaders as $header) {
            $value = $this->headerValue($request, $header, 150);
            if ($value !== null) {
                $city = $value;
                break;
            }
        }

        return [
            'country_code' => $code,
            'country_name' => $this->countryName($code),
            'region' => $region,
            'city' => $city,
            'source' => 'headers',
        ];
    }

    /** @return array{country_code:?string,country_name:?string,region:?string,city:?string,source:string}|null */
    private function fromMmdb(string $ip, string $path): ?array
    {
        $resolvedPath = str_starts_with($path, '/') ? $path : base_path($path);
        if (! is_file($resolvedPath) || ! is_readable($resolvedPath) || ! class_exists('GeoIp2\\Database\\Reader')) {
            return null;
        }

        try {
            $reader = new \GeoIp2\Database\Reader($resolvedPath);
            $record = $reader->city($ip);
            $code = $record->country->isoCode ?: null;
            $countryName = $record->country->name ?: ($code ? $this->countryName($code) : null);
            $region = $record->mostSpecificSubdivision->name ?: null;
            $city = $record->city->name ?: null;

            if ($code === null && $region === null && $city === null) {
                return null;
            }

            return [
                'country_code' => $code !== null ? strtoupper(substr($code, 0, 2)) : null,
                'country_name' => $countryName,
                'region' => $region,
                'city' => $city,
                'source' => 'mmdb',
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array{country_code:?string,country_name:?string,region:?string,city:?string,source:string}|null */
    private function fromEndpoint(string $ip, string $endpointTemplate, int $timeoutMs): ?array
    {
        $url = str_replace('{ip}', rawurlencode($ip), $endpointTemplate);
        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        try {
            $response = Http::acceptJson()
                ->timeout((int) max(1, (int) ceil($timeoutMs / 1000)))
                ->get($url);
            if (! $response->successful()) {
                return null;
            }
            $data = $response->json();
            if (! is_array($data)) {
                return null;
            }
        } catch (Throwable) {
            return null;
        }

        $code = $data['country_code'] ?? $data['countryCode'] ?? null;
        if (! is_string($code) && isset($data['country']) && is_string($data['country']) && strlen($data['country']) === 2) {
            $code = $data['country'];
        }
        $code = is_string($code) ? strtoupper(trim($code)) : null;
        if ($code !== null && preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            $code = null;
        }
        if (in_array($code, ['XX', 'T1'], true)) {
            $code = null;
        }

        $countryName = $data['country_name'] ?? $data['countryName'] ?? null;
        if (! is_string($countryName) || trim($countryName) === '') {
            $countryName = isset($data['country']) && is_string($data['country']) && strlen(trim($data['country'])) > 2
                ? $data['country']
                : ($code !== null ? $this->countryName($code) : null);
        }
        $region = $data['regionName'] ?? $data['region_name'] ?? $data['region'] ?? $data['regionCode'] ?? null;
        $city = $data['city'] ?? $data['cityName'] ?? null;

        $clean = static function (mixed $value, int $max): ?string {
            if (! is_scalar($value)) {
                return null;
            }
            $value = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)) ?? (string) $value);
            if ($value === '') {
                return null;
            }

            return mb_substr($value, 0, $max, 'UTF-8');
        };

        return [
            'country_code' => $code,
            'country_name' => $clean($countryName, 120),
            'region' => $clean($region, 150),
            'city' => $clean($city, 150),
            'source' => 'endpoint',
        ];
    }

    /** @return array{country_code:?string,country_name:?string,region:?string,city:?string,source:string}|null */
    private function fromCache(string $ipHash): ?array
    {
        if (! Schema::hasTable('analytics_geo_cache')) {
            return null;
        }
        try {
            $row = DB::table('analytics_geo_cache')->where('ip_hash', $ipHash)->first();
            if ($row === null) {
                return null;
            }
            if ($row->expires_at !== null && now()->greaterThan($row->expires_at)) {
                DB::table('analytics_geo_cache')->where('id', $row->id)->delete();
                return null;
            }
            if ((string) ($row->source ?? '') === 'failed') {
                return $this->emptyResult();
            }

            return [
                'country_code' => $row->country_code,
                'country_name' => $row->country_name,
                'region' => $row->region,
                'city' => $row->city,
                'source' => (string) ($row->source ?? 'cache'),
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array{country_code:?string,country_name:?string,region:?string,city:?string,source:string} $geo */
    private function storeCache(string $ipHash, array $geo, int $days, ?int $hours = null): void
    {
        if (! Schema::hasTable('analytics_geo_cache')) {
            return;
        }
        try {
            $expires = $hours !== null
                ? now()->addHours(max(1, $hours))
                : now()->addDays(max(1, $days));
            DB::table('analytics_geo_cache')->updateOrInsert(
                ['ip_hash' => $ipHash],
                [
                    'country_code' => $geo['country_code'],
                    'country_name' => $geo['country_name'],
                    'region' => $geo['region'],
                    'city' => $geo['city'],
                    'source' => $geo['source'],
                    'expires_at' => $expires,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        } catch (Throwable) {
            // Geo cache is optional; never fail a page view because of it.
        }
    }

    private function headerValue(Request $request, string $name, int $max): ?string
    {
        $value = $request->headers->get($name);
        if (! is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max, 'UTF-8');
    }

    private function countryName(?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        try {
            if (class_exists(Locale::class)) {
                $name = Locale::getDisplayRegion('-'.$code, app()->getLocale());
                if (is_string($name) && $name !== '' && $name !== $code) {
                    return $name;
                }
                $english = Locale::getDisplayRegion('-'.$code, 'en');
                if (is_string($english) && $english !== '') {
                    return $english;
                }
            }
        } catch (Throwable) {
        }

        return $code;
    }

    private function ipHash(string $ip): string
    {
        $key = (string) config('app.key', '');

        return $key !== ''
            ? hash_hmac('sha256', $ip, $key)
            : hash('sha256', $ip);
    }
}
