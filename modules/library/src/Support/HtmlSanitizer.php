<?php

namespace Modules\Library\Support;

/**
 * Conservative HTML sanitizer for AI-generated lesson content.
 *
 * Only a small whitelist of tags/attributes survives; scripts, styles, event
 * handlers, iframes, forms and unsafe URLs are removed. Disallowed but harmless
 * tags are unwrapped so their text is kept.
 */
final class HtmlSanitizer
{
    public function sanitize(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        if (! class_exists(\DOMDocument::class)) {
            return (string) strip_tags(
                $html,
                '<p><br><h2><h3><h4><ul><ol><li><strong><b><em><i><blockquote><code><pre><a><img><table><thead><tbody><tr><th><td><hr><figure><figcaption><span>',
            );
        }

        $allowedTags = (array) config('library.html.allowed_tags', []);
        $allowedAttributes = (array) config('library.html.allowed_attributes', []);
        $dangerous = (array) config('library.html.dangerous_tags', []);

        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="library-sanitize-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new \DOMXPath($document);
        $root = $xpath->query('//*[@id="library-sanitize-root"]')->item(0);
        if (! $root instanceof \DOMElement) {
            return '';
        }

        $this->clean($root, $allowedTags, $allowedAttributes, $dangerous);

        $output = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * @param  list<string>  $allowedTags
     * @param  array<string,list<string>>  $allowedAttributes
     * @param  list<string>  $dangerous
     */
    private function clean(\DOMNode $node, array $allowedTags, array $allowedAttributes, array $dangerous): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment) {
                $node->removeChild($child);
                continue;
            }

            if (! $child instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, $dangerous, true)) {
                $node->removeChild($child);
                continue;
            }

            if (! in_array($tag, $allowedTags, true)) {
                // Unwrap: keep the text and children, drop the tag itself.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            $allowed = $allowedAttributes[$tag] ?? [];
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                if (! in_array($name, $allowed, true) || str_starts_with($name, 'on')) {
                    $child->removeAttribute($attribute->name);
                }
            }

            if ($tag === 'a') {
                $href = trim($child->getAttribute('href'));
                if (! $this->safeUrl($href, true)) {
                    $child->removeAttribute('href');
                }
                if (strtolower($child->getAttribute('target')) === '_blank') {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }

            if ($tag === 'img') {
                $source = trim($child->getAttribute('src'));
                if (! $this->safeUrl($source, false)) {
                    $node->removeChild($child);
                    continue;
                }
                if (! $child->hasAttribute('alt')) {
                    $child->setAttribute('alt', '');
                }
            }

            $this->clean($child, $allowedTags, $allowedAttributes, $dangerous);
        }
    }

    private function safeUrl(string $url, bool $allowHttp): bool
    {
        if ($url === '') {
            return false;
        }

        $lower = strtolower($url);
        if (str_starts_with($lower, 'javascript:') || str_starts_with($lower, 'data:') || str_starts_with($lower, 'vbscript:')) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return true;
        }

        if (str_starts_with($lower, 'https://')) {
            return true;
        }

        if ($allowHttp && str_starts_with($lower, 'http://')) {
            return true;
        }

        if ($allowHttp && (str_starts_with($lower, 'mailto:') || str_starts_with($lower, 'tel:'))) {
            return true;
        }

        return false;
    }
}
