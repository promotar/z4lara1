<?php

namespace Modules\Chat\Support;

final class TextNormalizer
{
    private const STOPWORDS = [
        'من', 'في', 'على', 'الى', 'إلى', 'عن', 'ان', 'أن', 'إن', 'ما', 'ماذا', 'هل',
        'هذا', 'هذه', 'ذلك', 'تلك', 'هو', 'هي', 'هم', 'كان', 'كانت', 'يكون', 'مع',
        'او', 'أو', 'و', 'ثم', 'لا', 'لم', 'لن', 'قد', 'كل', 'بعض', 'بين', 'عند',
        'حتى', 'اذا', 'إذا', 'كما', 'بعد', 'قبل', 'لكن', 'حيث', 'وهو', 'وهي',
        'اي', 'أي', 'كيف', 'لماذا', 'متى', 'اين', 'أين', 'التي', 'الذي', 'الذين',
        'هناك', 'هنا', 'نحن', 'انا', 'أنا', 'انت', 'أنت', 'علي', 'عليه', 'عنها',
        'the', 'and', 'for', 'with', 'what', 'how', 'why', 'when', 'where', 'is',
        'are', 'was', 'were', 'this', 'that', 'from', 'about', 'can', 'you',
    ];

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
        $tokens = preg_split('/\s+/u', $normalized) ?: [];

        $tokens = array_values(array_filter($tokens, static function (string $token): bool {
            return mb_strlen($token) >= 2 && ! in_array($token, self::STOPWORDS, true);
        }));

        return array_values(array_unique($tokens));
    }
}
