<?php

namespace Modules\ArtInpaChat;

/** Local package metering with cl100k_base; not Gemma inference usage. */
final class TokenCounter
{
    private static ?array $ranks = null;

    public function count(string $text): int
    {
        if (self::$ranks === null) {
            self::$ranks = [];
            $handle = fopen(dirname(__DIR__).'/resources/tokenizer/cl100k_base.tiktoken', 'r');
            if ($handle === false) {
                throw new ChatError('tokenizer_unavailable', 'تعذّر حساب حجم السؤال. لم يُرسل السؤال.', 503);
            }
            while (($line = fgets($handle)) !== false) {
                [$token, $rank] = explode(' ', trim($line));
                self::$ranks[base64_decode($token, true)] = (int) $rank;
            }
            fclose($handle);
        }
        $pattern = <<<'REGEX'
~'(?i:[sdmt]|ll|ve|re)|[^\r\n\p{L}\p{N}]?+\p{L}++|\p{N}{1,3}+| ?[^\s\p{L}\p{N}]++[\r\n]*+|\s++$|\s*[\r\n]|\s+(?!\S)|\s~u
REGEX;
        if (preg_match_all($pattern, $text, $matches) === false) {
            throw new ChatError('invalid_text', 'نص السؤال غير صالح.');
        }
        $count = 0;
        foreach ($matches[0] as $piece) {
            $count += isset(self::$ranks[$piece]) ? 1 : $this->pieceCount($piece);
        }
        return $count;
    }

    private function pieceCount(string $piece): int
    {
        $size = strlen($piece);
        if ($size < 2) return $size;
        $parts = str_split($piece);
        $next = $previous = $generation = [];
        for ($i = 0; $i < $size; $i++) {
            $next[$i] = $i + 1 < $size ? $i + 1 : -1;
            $previous[$i] = $i - 1;
            $generation[$i] = 0;
        }
        $heap = new \SplPriorityQueue;
        $enqueue = function (int $left) use (&$parts, &$next, &$generation, $heap): void {
            if ($left < 0 || ! isset($parts[$left]) || ($right = $next[$left]) < 0) return;
            $rank = self::$ranks[$parts[$left].$parts[$right]] ?? null;
            if ($rank !== null) {
                $heap->insert([$left, $right, $generation[$left], $generation[$right]], [-$rank, -$left]);
            }
        };
        for ($i = 0; $i < $size - 1; $i++) $enqueue($i);
        $count = $size;
        while (! $heap->isEmpty()) {
            [$left, $right, $lg, $rg] = $heap->extract();
            if (! isset($parts[$left], $parts[$right]) || $next[$left] !== $right || $generation[$left] !== $lg || $generation[$right] !== $rg) continue;
            $parts[$left] .= $parts[$right];
            unset($parts[$right]);
            $generation[$left]++;
            $next[$left] = $next[$right];
            if ($next[$left] >= 0) $previous[$next[$left]] = $left;
            $count--;
            $enqueue($previous[$left]);
            $enqueue($left);
        }
        return $count;
    }
}
