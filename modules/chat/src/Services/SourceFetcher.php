<?php

namespace Modules\Chat\Services;

use RuntimeException;

final class SourceFetcher
{
    public function fetch(string $url): string
    {
        $url = trim($url);
        $this->assertAllowed($url);

        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => (int) config('chat.sources.fetch_timeout', 20),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'Platform-Chat/1.0',
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,text/plain;q=0.9,*/*;q=0.5'],
            CURLOPT_MAXFILESIZE => (int) config('chat.sources.fetch_max_bytes', 2097152),
        ]);

        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $type = strtolower((string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE));
        $error = curl_error($handle);
        curl_close($handle);

        if ($body === false) {
            throw new RuntimeException('Could not fetch the URL: '.$error);
        }

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('The URL returned HTTP '.$status.'.');
        }

        $maxBytes = (int) config('chat.sources.fetch_max_bytes', 2097152);
        if (strlen((string) $body) > $maxBytes) {
            throw new RuntimeException('The page is larger than the allowed size.');
        }

        if ($type !== '' && ! preg_match('~^(text/html|application/xhtml\+xml|text/plain|text/xml|application/xml)~i', $type)) {
            throw new RuntimeException('Unsupported content type: '.$type);
        }

        $text = $this->extract((string) $body);
        if (mb_strlen($text) < 30) {
            throw new RuntimeException('No readable text was found on the page.');
        }

        return $text;
    }

    private function extract(string $html): string
    {
        $html = preg_replace('/<(script|style|noscript|svg|iframe|template)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $html = preg_replace('/<(br|hr)\s*\/?>/i', "\n", $html) ?? $html;
        $html = preg_replace('/<\/(p|div|li|h[1-6]|tr|blockquote|section|article)>/i', "\n", $html) ?? $html;
        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Enter a valid http(s) URL.');
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            throw new RuntimeException('Local URLs are not allowed.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new RuntimeException('Private network URLs are not allowed.');
        }
    }
}
