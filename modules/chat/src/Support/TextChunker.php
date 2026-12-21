<?php

namespace Modules\Chat\Support;

final class TextChunker
{
    /** @return list<string> */
    public function split(string $text, int $maxChars = 1200, int $overlap = 150): array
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
                foreach ($this->splitLong($sentence, $maxChars) as $part) {
                    $buffer .= ($buffer === '' ? '' : ' ').$part;
                    $flush();
                    $buffer = $overlap > 0 ? mb_substr($part, max(0, mb_strlen($part) - $overlap)) : '';
                }
                continue;
            }

            $candidate = $buffer === '' ? $sentence : $buffer.' '.$sentence;

            if (mb_strlen($candidate) > $maxChars) {
                $last = trim($buffer);
                $flush();
                $buffer = $overlap > 0 ? mb_substr($last, max(0, mb_strlen($last) - $overlap)) : '';
                $buffer .= ($buffer === '' ? '' : ' ').$sentence;
            } else {
                $buffer = $candidate;
            }
        }

        $flush();

        return $chunks;
    }

    /** @return list<string> */
    private function splitLong(string $text, int $maxChars): array
    {
        $words = preg_split('/\s+/u', $text) ?: [$text];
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
}
