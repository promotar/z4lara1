<?php

namespace Modules\Library\Services;

final class Chunker
{
    public function plain(string $html): string
    {
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $text = preg_replace('/<\/?(p|div|br|h[1-6]|li|tr|blockquote)[^>]*>/i', "\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    /** @return list<string> */
    public function splitText(string $text, int $maxChars = 1200, int $overlap = 150): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $maxChars = max(300, $maxChars);
        $overlap = max(0, min($overlap, (int) ($maxChars / 3)));

        $sentences = preg_split('/(?<=[.!?؟…:؛])\s+/u', $text) ?: [$text];
        $chunks = [];
        $buffer = '';

        $flush = function () use (&$buffer, &$chunks): void {
            $value = trim($buffer);
            if ($value !== '') {
                $chunks[] = $value;
            }
            $buffer = '';
        };

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if ($sentence === '') {
                continue;
            }

            if (mb_strlen($sentence) > $maxChars) {
                foreach ($this->splitLongSentence($sentence, $maxChars) as $part) {
                    $buffer .= ($buffer === '' ? '' : ' ').$part;
                    $flush();
                    $buffer = $overlap > 0 ? $this->tail($part, $overlap) : '';
                }
                continue;
            }

            $candidate = $buffer === '' ? $sentence : $buffer.' '.$sentence;
            if (mb_strlen($candidate) > $maxChars) {
                $last = trim($buffer);
                $flush();
                $buffer = $overlap > 0 ? $this->tail($last, $overlap) : '';
                $buffer .= ($buffer === '' ? '' : ' ').$sentence;
            } else {
                $buffer = $candidate;
            }
        }

        $flush();

        return $chunks;
    }

    /** @return list<string> */
    public function splitHtml(string $html, int $maxChars = 1200, int $overlap = 150): array
    {
        return $this->splitText($this->plain($html), $maxChars, $overlap);
    }

    /** @return list<string> */
    private function splitLongSentence(string $sentence, int $maxChars): array
    {
        $words = preg_split('/\s+/u', $sentence) ?: [$sentence];
        $parts = [];
        $buffer = '';

        foreach ($words as $word) {
            $candidate = $buffer === '' ? $word : $buffer.' '.$word;
            if (mb_strlen($candidate) > $maxChars && $buffer !== '') {
                $parts[] = $buffer;
                $buffer = $word;
            } else {
                $buffer = $candidate;
            }
        }

        if ($buffer !== '') {
            $parts[] = $buffer;
        }

        return $parts;
    }

    private function tail(string $text, int $length): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        return mb_substr($text, max(0, mb_strlen($text) - $length));
    }
}
