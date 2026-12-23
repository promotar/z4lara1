<?php

namespace Modules\Seo\Analytics\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\Seo\Analytics\Support\GbpSettings;
use RuntimeException;

final class GoogleBusinessService
{
    public function __construct(private readonly GbpSettings $settings)
    {
    }

    public function redirectUri(): string
    {
        return route('admin.plugins.analytics.gbp.callback');
    }

    public function authorizationUrl(string $state): string
    {
        $settings = $this->settings->current(true);
        $clientId = trim((string) ($settings['client_id'] ?? ''));
        if ($clientId === '') {
            throw new RuntimeException(__('analytics::admin.gbp_client_required'));
        }

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => (string) config('analytics.gbp.scope', 'https://www.googleapis.com/auth/business.manage'),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);

        return (string) config('analytics.gbp.auth_url').'?'.$query;
    }

    public function exchangeCode(string $code): void
    {
        $settings = $this->settings->current(true);
        $clientId = trim((string) ($settings['client_id'] ?? ''));
        $clientSecret = trim((string) ($settings['client_secret'] ?? ''));
        if ($clientId === '' || $clientSecret === '') {
            throw new RuntimeException(__('analytics::admin.gbp_client_required'));
        }

        $response = Http::asForm()->acceptJson()->timeout(30)->post((string) config('analytics.gbp.token_url'), [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
        $data = $this->decode($response);
        $access = trim((string) ($data['access_token'] ?? ''));
        if ($access === '') {
            throw new RuntimeException(__('analytics::admin.gbp_connect_failed'));
        }
        $refresh = isset($data['refresh_token']) ? (string) $data['refresh_token'] : null;
        $expiresIn = (int) ($data['expires_in'] ?? 3600);
        $this->settings->storeTokens($access, $refresh, now()->addSeconds(max(60, $expiresIn)));
    }

    /** @return array{accounts:list<array{name:string,account_name:string,type:string}>} */
    public function accounts(): array
    {
        $base = (string) config('analytics.gbp.accounts_url');
        $items = [];
        $pageToken = null;
        for ($page = 0; $page < 10; $page++) {
            $query = ['pageSize' => 100];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }
            $data = $this->apiRequest('GET', $base, $query);
            foreach ((array) ($data['accounts'] ?? []) as $account) {
                if (! is_array($account) || empty($account['name'])) {
                    continue;
                }
                $items[] = [
                    'name' => (string) $account['name'],
                    'account_name' => (string) ($account['accountName'] ?? $account['name']),
                    'type' => (string) ($account['type'] ?? ''),
                ];
            }
            $pageToken = isset($data['nextPageToken']) && is_string($data['nextPageToken']) ? $data['nextPageToken'] : null;
            if ($pageToken === null) {
                break;
            }
        }

        return ['accounts' => $items];
    }

    /** @return array{locations:list<array{name:string,title:string,address:?string}>} */
    public function locations(string $accountName): array
    {
        $account = $this->normalizeAccountName($accountName);
        $base = str_replace('{account}', $account, (string) config('analytics.gbp.locations_url'));
        $items = [];
        $pageToken = null;
        for ($page = 0; $page < 10; $page++) {
            $query = [
                'readMask' => 'name,title,storefrontAddress,phoneNumbers,websiteUri',
                'pageSize' => 100,
            ];
            if ($pageToken !== null) {
                $query['pageToken'] = $pageToken;
            }
            $data = $this->apiRequest('GET', $base, $query);
            foreach ((array) ($data['locations'] ?? []) as $location) {
                if (! is_array($location) || empty($location['name'])) {
                    continue;
                }
                $locationName = (string) $location['name'];
                if (! str_starts_with($locationName, 'accounts/')) {
                    $locationName = $account.'/'.$locationName;
                }
                $address = null;
                if (isset($location['storefrontAddress']) && is_array($location['storefrontAddress'])) {
                    $lines = array_merge(
                        (array) ($location['storefrontAddress']['addressLines'] ?? []),
                        array_filter([
                            $location['storefrontAddress']['locality'] ?? null,
                            $location['storefrontAddress']['administrativeArea'] ?? null,
                            $location['storefrontAddress']['postalCode'] ?? null,
                        ]),
                    );
                    $lines = array_values(array_filter(array_map(static fn ($v): string => trim((string) $v), $lines)));
                    $address = $lines !== [] ? implode(', ', $lines) : null;
                }
                $items[] = [
                    'name' => $locationName,
                    'title' => (string) ($location['title'] ?? $locationName),
                    'address' => $address,
                ];
            }
            $pageToken = isset($data['nextPageToken']) && is_string($data['nextPageToken']) ? $data['nextPageToken'] : null;
            if ($pageToken === null) {
                break;
            }
        }

        return ['locations' => $items];
    }

    /** @return array<string, mixed> */
    public function publishLocalPost(string $locationName, string $summary, ?string $imageUrl, ?string $ctaUrl, ?string $languageCode = null): array
    {
        $location = $this->normalizeLocationName($locationName);
        $summary = trim($summary);
        if (mb_strlen($summary, 'UTF-8') > 1500) {
            $summary = rtrim(mb_substr($summary, 0, 1497, 'UTF-8')).'...';
        }
        if ($summary === '') {
            throw new RuntimeException(__('analytics::admin.gbp_content_empty'));
        }

        $body = [
            'languageCode' => $this->languageCode($languageCode),
            'topicType' => 'STANDARD',
            'summary' => $summary,
        ];
        if ($ctaUrl !== null && preg_match('#^https?://#i', $ctaUrl) === 1) {
            $body['callToAction'] = [
                'actionType' => 'LEARN_MORE',
                'url' => $ctaUrl,
            ];
        }
        if ($imageUrl !== null && preg_match('#^https?://#i', $imageUrl) === 1) {
            $body['media'] = [[
                'mediaFormat' => 'PHOTO',
                'sourceUrl' => $imageUrl,
            ]];
        }

        $url = str_replace('{location}', $location, (string) config('analytics.gbp.local_posts_url'));

        return $this->apiRequest('POST', $url, $body);
    }

    public function normalizeAccountName(string $value): string
    {
        $value = trim($value);
        if (preg_match('#^accounts/(\d+)$#', $value, $matches) === 1) {
            return 'accounts/'.$matches[1];
        }
        if (ctype_digit($value)) {
            return 'accounts/'.$value;
        }
        throw new RuntimeException(__('analytics::admin.gbp_account_invalid'));
    }

    public function normalizeLocationName(string $value, string $accountName = ''): string
    {
        $value = trim($value);
        if (preg_match('#^accounts/(\d+)/locations/(\d+)$#', $value, $matches) === 1) {
            return 'accounts/'.$matches[1].'/locations/'.$matches[2];
        }
        if ($accountName === '') {
            throw new RuntimeException(__('analytics::admin.gbp_location_invalid'));
        }
        $account = $this->normalizeAccountName($accountName);
        if (preg_match('#^locations/(\d+)$#', $value, $matches) === 1) {
            return $account.'/locations/'.$matches[1];
        }
        if (ctype_digit($value)) {
            return $account.'/locations/'.$value;
        }
        throw new RuntimeException(__('analytics::admin.gbp_location_invalid'));
    }

    public function clearTokens(): void
    {
        $this->settings->clearTokens();
    }

    /** @param array<string, mixed> $options @return array<string, mixed> */
    private function apiRequest(string $method, string $url, array $options = []): array
    {
        $token = $this->ensureAccessToken();
        $response = $this->send($method, $url, $options, $token);
        if ($response->status() === 401) {
            $token = $this->ensureAccessToken(true);
            $response = $this->send($method, $url, $options, $token);
        }

        return $this->decode($response);
    }

    /** @param array<string, mixed> $options */
    private function send(string $method, string $url, array $options, string $token): Response
    {
        $request = Http::withToken($token)->acceptJson()->timeout(30);

        return strtoupper($method) === 'GET'
            ? $request->get($url, $options)
            : $request->post($url, $options);
    }

    private function ensureAccessToken(bool $forceRefresh = false): string
    {
        $settings = $this->settings->current(true);
        $accessToken = $settings['access_token'] ?? null;
        $expiresAt = $settings['token_expires_at'] ?? null;
        $notExpired = $expiresAt === null || now()->addSeconds(60)->lessThan($expiresAt);
        if (! $forceRefresh && is_string($accessToken) && $accessToken !== '' && $notExpired) {
            return $accessToken;
        }

        $refreshToken = trim((string) ($settings['refresh_token'] ?? ''));
        $clientId = trim((string) ($settings['client_id'] ?? ''));
        $clientSecret = trim((string) ($settings['client_secret'] ?? ''));
        if ($refreshToken === '' || $clientId === '' || $clientSecret === '') {
            throw new RuntimeException(__('analytics::admin.gbp_not_connected'));
        }

        $response = Http::asForm()->acceptJson()->timeout(30)->post((string) config('analytics.gbp.token_url'), [
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);
        $data = $this->decode($response);
        $newAccess = trim((string) ($data['access_token'] ?? ''));
        if ($newAccess === '') {
            throw new RuntimeException(__('analytics::admin.gbp_token_failed'));
        }
        $newRefresh = isset($data['refresh_token']) && is_string($data['refresh_token']) && trim($data['refresh_token']) !== ''
            ? $data['refresh_token']
            : null;
        $expiresIn = (int) ($data['expires_in'] ?? 3600);
        $this->settings->storeTokens($newAccess, $newRefresh, now()->addSeconds(max(60, $expiresIn)));

        return $newAccess;
    }

    /** @return array<string, mixed> */
    private function decode(Response $response): array
    {
        $data = $response->json();
        if (! $response->successful()) {
            $message = '';
            if (is_array($data)) {
                $message = (string) ($data['error']['message'] ?? $data['error_description'] ?? $data['message'] ?? '');
                if ($message === '' && isset($data['error']) && is_string($data['error'])) {
                    $message = $data['error'];
                }
            }
            if ($message === '') {
                $message = 'HTTP '.$response->status();
            }
            throw new RuntimeException('Google Business API: '.mb_substr($message, 0, 400));
        }

        return is_array($data) ? $data : [];
    }

    private function languageCode(?string $languageCode): string
    {
        $code = trim((string) $languageCode);
        if ($code === '') {
            try {
                $code = (string) app(\App\Platform\Core\Localization\PlatformLocale::class)->defaultCode();
            } catch (\Throwable) {
                $code = (string) config('app.locale', 'en');
            }
        }
        $code = strtolower(trim($code));
        if (preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/', $code) !== 1) {
            $code = 'en';
        }

        return $code;
    }
}
