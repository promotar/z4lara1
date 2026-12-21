<?php

namespace Modules\Library\Services;

use Modules\Library\Support\IngestSettings;
use RuntimeException;

final class TranscriptReader
{
    public function __construct(private readonly IngestSettings $settings) {}

    /** @param array<string,mixed> $payload */
    public function read(array $payload): string
    {
        $inline = trim((string) ($payload['text']['full_text'] ?? ''));
        if ($inline !== '') {
            return $inline;
        }

        $txtUrl = trim((string) ($payload['files']['txt']['url'] ?? ''));
        if ($txtUrl !== '') {
            $body = $this->fetch($txtUrl);
            if ($this->looksLikeVtt($body)) {
                return $this->parseVtt($body);
            }

            return trim($body);
        }

        $vttUrl = trim((string) ($payload['files']['vtt']['url'] ?? ''));
        if ($vttUrl !== '') {
            return $this->parseVtt($this->fetch($vttUrl));
        }

        throw new RuntimeException('The webhook did not include readable transcript text.');
    }

    public function fetch(string $url): string
    {
        $this->assertAllowed($url);

        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => 'Platform-Library/1.0',
            CURLOPT_MAXFILESIZE => 16 * 1024 * 1024,
        ]);

        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($body === false) {
            throw new RuntimeException('Unable to read transcript file: '.$error);
        }

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException(sprintf('Transcript file returned HTTP %d.', $status));
        }

        return (string) $body;
    }

    public function parseVtt(string $vtt): string
    {
        $vtt = str_replace(["\r\n", "\r"], "\n", $vtt);
        $lines = explode("\n", $vtt);
        $paragraphs = [];
        $buffer = '';
        $lastLine = '';

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || $line === 'WEBVTT' || str_starts_with($line, 'NOTE') || str_starts_with($line, 'STYLE') || str_starts_with($line, 'REGION')) {
                if ($buffer !== '') {
                    $paragraphs[] = $buffer;
                    $buffer = '';
                }
                continue;
            }

            if (str_contains($line, '-->') || preg_match('/^\d+$/', $line) === 1) {
                continue;
            }

            $line = preg_replace('/<[^>]+>/', '', $line) ?? $line;
            $line = html_entity_decode($line, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $line = trim($line);

            if ($line === '' || $line === $lastLine) {
                continue;
            }

            $buffer .= ($buffer === '' ? '' : ' ').$line;
            $lastLine = $line;
        }

        if ($buffer !== '') {
            $paragraphs[] = $buffer;
        }

        $text = implode("\n\n", $paragraphs);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private function looksLikeVtt(string $body): bool
    {
        return str_starts_with(ltrim($body), 'WEBVTT') || str_contains(substr($body, 0, 400), '-->');
    }

    private function assertAllowed(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('The transcript URL is not a valid http(s) URL.');
        }

        $allowed = $this->settings->allowedHosts();
        if ($allowed !== [] && ! in_array($host, $allowed, true)) {
            throw new RuntimeException('The transcript host is not in the allowed list: '.$host);
        }
    }
}
