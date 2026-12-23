<?php

namespace Modules\Seo\Analytics\Services;

use Illuminate\Http\Request;

final class SourceClassifier
{
    /**
     * @return array{
     *   channel:string, referrer_type:string, referrer_url:?string, referrer_host:?string,
     *   search_engine:?string, search_query:?string, utm_source:?string, utm_medium:?string, utm_campaign:?string
     * }
     */
    public function classify(Request $request, ?string $sessionChannel = null): array
    {
        $siteHost = $this->normalizeHost($request->getHost());
        $referrerUrl = trim((string) $request->headers->get('referer', ''));
        $referrerHost = null;
        $referrerQuery = [];
        $externalReferrer = null;

        if ($referrerUrl !== '' && preg_match('#^https?://#i', $referrerUrl) === 1) {
            $parts = parse_url($referrerUrl);
            if (is_array($parts) && ! empty($parts['host'])) {
                $referrerHost = $this->normalizeHost((string) $parts['host']);
                if (! empty($parts['query'])) {
                    parse_str((string) $parts['query'], $referrerQuery);
                }
                $isInternal = $referrerHost === $siteHost
                    || str_ends_with($referrerHost, '.'.$siteHost)
                    || str_ends_with($siteHost, '.'.$referrerHost);
                if (! $isInternal) {
                    $externalReferrer = $referrerHost;
                }
            }
        }

        $utmSource = $this->queryString($request, 'utm_source', 191);
        $utmMedium = $this->queryString($request, 'utm_medium', 191);
        $utmCampaign = $this->queryString($request, 'utm_campaign', 191);
        $utmMediumLower = $utmMedium !== null ? mb_strtolower($utmMedium) : '';

        $searchEngineFromReferrer = $externalReferrer !== null
            ? $this->detectSearchEngine($externalReferrer)
            : null;
        $searchEngineFromUtm = $utmSource !== null
            ? $this->detectSearchEngine($utmSource)
            : null;

        $utmOrganic = $utmMediumLower !== ''
            && (str_contains($utmMediumLower, 'organic') || str_contains($utmMediumLower, 'search'));
        $paidOrTagged = $utmMediumLower !== ''
            && preg_match('/cpc|ppc|paid|display|social|email|affiliate|referral|banner|video|influencer/', $utmMediumLower) === 1;

        $searchEngine = $searchEngineFromReferrer ?? $searchEngineFromUtm;
        $searchQuery = null;
        if ($searchEngineFromReferrer !== null) {
            foreach (['q', 'query', 'p', 'text', 'wd', 'word', 'search'] as $key) {
                if (isset($referrerQuery[$key]) && is_scalar($referrerQuery[$key])) {
                    $searchQuery = $this->clean((string) $referrerQuery[$key], 255);
                    break;
                }
            }
        }

        $referrerType = 'direct';
        $channel = 'direct';
        $outReferrerHost = $referrerHost;

        if ($externalReferrer !== null) {
            if ($searchEngineFromReferrer !== null && ! $paidOrTagged) {
                $channel = 'organic';
                $referrerType = 'search';
            } else {
                $channel = 'referral';
                $referrerType = 'external';
            }
        } elseif ($utmMediumLower === 'direct' && $utmSource === null) {
            $channel = 'direct';
            $referrerType = 'direct';
        } elseif ($utmOrganic || ($utmMediumLower === '' && $searchEngineFromUtm !== null && ! $paidOrTagged)) {
            $channel = 'organic';
            $referrerType = 'campaign';
            if ($outReferrerHost === null) {
                $outReferrerHost = $this->hostLike($utmSource);
            }
        } elseif ($utmSource !== null || $utmMedium !== null || $paidOrTagged) {
            $channel = 'referral';
            $referrerType = 'campaign';
            if ($outReferrerHost === null) {
                $outReferrerHost = $this->hostLike($utmSource);
            }
        } elseif ($referrerHost !== null) {
            // Internal navigation inherits the landing channel of the visit.
            $channel = in_array($sessionChannel, ['direct', 'organic', 'referral'], true)
                ? $sessionChannel
                : 'direct';
            $referrerType = 'internal';
            $outReferrerHost = null;
        } else {
            $channel = 'direct';
            $referrerType = 'direct';
            $outReferrerHost = null;
        }

        return [
            'channel' => $channel,
            'referrer_type' => $referrerType,
            'referrer_url' => $referrerUrl !== '' ? mb_substr($referrerUrl, 0, 2048, 'UTF-8') : null,
            'referrer_host' => $outReferrerHost !== null ? mb_substr($outReferrerHost, 0, 191, 'UTF-8') : null,
            'search_engine' => $searchEngine,
            'search_query' => $searchQuery,
            'utm_source' => $utmSource,
            'utm_medium' => $utmMedium,
            'utm_campaign' => $utmCampaign,
        ];
    }

    private function normalizeHost(string $host): string
    {
        $host = mb_strtolower(trim($host));
        $host = rtrim($host, '.');
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return $host;
    }

    private function hostLike(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || ! str_contains($value, '.')) {
            return null;
        }
        if (preg_match('#^https?://#i', $value) === 1) {
            $value = (string) (parse_url($value, PHP_URL_HOST) ?: '');
        }

        $host = $this->normalizeHost(preg_replace('#/.*$#', '', $value) ?? $value);

        return preg_match('/^[a-z0-9.-]+$/', $host) === 1 ? $host : null;
    }

    private function detectSearchEngine(string $hostOrSource): ?string
    {
        $candidate = $this->hostLike($hostOrSource) ?? mb_strtolower(trim($hostOrSource));
        if ($candidate === '') {
            return null;
        }

        foreach ((array) config('analytics.search_engines', []) as $name => $pattern) {
            if (is_string($pattern) && @preg_match($pattern, $candidate) === 1) {
                return (string) $name;
            }
            if (mb_strtolower((string) $name) === $candidate) {
                return (string) $name;
            }
        }

        return null;
    }

    private function queryString(Request $request, string $key, int $max): ?string
    {
        $value = $request->query($key);
        if (! is_scalar($value)) {
            return null;
        }

        return $this->clean((string) $value, $max);
    }

    private function clean(string $value, int $max): ?string
    {
        $value = strip_tags($value);
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value) ?? $value;
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max, 'UTF-8');
    }
}
