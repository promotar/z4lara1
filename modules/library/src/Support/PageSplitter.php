<?php

namespace Modules\Library\Support;

/**
 * Splits sanitized lesson HTML into reader pages of roughly N words, cutting at
 * block boundaries (paragraphs/headings/lists). A single oversized block is
 * split at sentence boundaries so no page grows without bound.
 */
final class PageSplitter
{
    public function __construct(private readonly TextNormalizer $normalizer) {}

    /**
     * @return list<array{html:string,words:int}>
     */
    public function split(string $html, int $limit): array
    {
        $limit = max(50, $limit);
        $html = trim($html);
        if ($html === '') {
            return [];
        }

        if (! class_exists(\DOMDocument::class)) {
            $words = $this->normalizer->wordCount($html);

            return [['html' => $html, 'words' => $words]];
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="library-page-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($document);
        $root = $xpath->query('//*[@id="library-page-root"]')->item(0);
        if (! $root instanceof \DOMElement) {
            return [];
        }

        $blocks = [];
        foreach (iterator_to_array($root->childNodes) as $child) {
            if ($child instanceof \DOMText && trim($child->textContent) === '') {
                continue;
            }
            $blockHtml = $document->saveHTML($child);
            if ($blockHtml === false || trim($blockHtml) === '') {
                continue;
            }
            $words = $this->normalizer->wordCount($blockHtml);
            if ($words > 0) {
                $blocks[] = ['html' => $blockHtml, 'words' => $words];
            }
        }

        $pages = [];
        $currentHtml = '';
        $currentWords = 0;

        foreach ($blocks as $block) {
            if ($block['words'] > $limit) {
                if ($currentWords > 0) {
                    $pages[] = ['html' => $currentHtml, 'words' => $currentWords];
                    $currentHtml = '';
                    $currentWords = 0;
                }
                foreach ($this->splitBlock($block['html'], $limit) as $chunk) {
                    $pages[] = $chunk;
                }
                continue;
            }

            if ($currentWords > 0 && $currentWords + $block['words'] > $limit) {
                $pages[] = ['html' => $currentHtml, 'words' => $currentWords];
                $currentHtml = '';
                $currentWords = 0;
            }

            $currentHtml .= $block['html'];
            $currentWords += $block['words'];
        }

        if ($currentWords > 0) {
            $pages[] = ['html' => $currentHtml, 'words' => $currentWords];
        }

        return $pages;
    }

    /**
     * @return list<array{html:string,words:int}>
     */
    private function splitBlock(string $html, int $limit): array
    {
        $text = $this->normalizer->plainText($html);
        $sentences = preg_split('/(?<=[.!?؟۔])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (! is_array($sentences) || $sentences === []) {
            $sentences = [$text];
        }

        $pages = [];
        $buffer = '';
        $words = 0;

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if ($sentence === '') {
                continue;
            }
            $sentenceWords = $this->normalizer->wordCount($sentence);
            if ($words > 0 && $words + $sentenceWords > $limit) {
                $pages[] = [
                    'html' => '<p>'.htmlspecialchars($buffer, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>',
                    'words' => $words,
                ];
                $buffer = '';
                $words = 0;
            }
            $buffer .= ($buffer === '' ? '' : ' ').$sentence;
            $words += $sentenceWords;
        }

        if ($words > 0) {
            $pages[] = [
                'html' => '<p>'.htmlspecialchars($buffer, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>',
                'words' => $words,
            ];
        }

        return $pages;
    }
}
