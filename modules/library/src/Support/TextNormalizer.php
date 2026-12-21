<?php

namespace Modules\Library\Support;

/**
 * Arabic/Latin aware text normalization used by the search index.
 *
 * It strips Arabic diacritics and tatweel, folds alef/ya/ta-marbuta variants,
 * lowercases Latin text and removes punctuation so that "الكتاب" and "الكتَاب"
 * (or "أحمد" and "احمد") match the same term.
 */
final class TextNormalizer
{
    public function normalize(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = (string) preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
        $text = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $text);
        $text = str_replace(['ى'], 'ي', $text);
        $text = str_replace(['ة'], 'ه', $text);
        $text = str_replace(['ؤ'], 'و', $text);
        $text = str_replace(['ئ'], 'ي', $text);
        $text = (string) preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    /** @return list<string> */
    public function tokens(string $text): array
    {
        $normalized = $this->normalize($text);
        if ($normalized === '') {
            return [];
        }

        $tokens = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($tokens) ? array_values($tokens) : [];
    }

    /**
     * @return array<string, list<int>> term => 1-based positions
     */
    public function termsWithPositions(string $text): array
    {
        $terms = [];
        $position = 0;
        foreach ($this->tokens($text) as $token) {
            $position++;
            $terms[$token][] = $position;
        }

        return $terms;
    }

    public function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    public function wordCount(string $html): int
    {
        $text = $this->plainText($html);
        if ($text === '') {
            return 0;
        }
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($words) ? count($words) : 0;
    }

    public function snippet(string $html, array $tokens, int $length = 180): string
    {
        $plain = $this->plainText($html);
        if ($plain === '') {
            return '';
        }

        $position = 0;
        foreach ($tokens as $token) {
            $found = mb_stripos($plain, $token, 0, 'UTF-8');
            if ($found !== false) {
                $position = $found;
                break;
            }
        }

        $start = max(0, $position - intdiv($length, 3));
        $snippet = mb_substr($plain, $start, $length, 'UTF-8');
        $snippet = htmlspecialchars($snippet, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }
            $snippet = (string) preg_replace(
                '/('.preg_quote($token, '/').')/iu',
                '<mark>$1</mark>',
                $snippet,
            );
        }

        return $snippet;
    }
}
