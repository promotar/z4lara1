<?php

namespace Modules\ContentApi\Support;

use DOMAttr;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;

final class ContentSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = [
        'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins',
        'blockquote', 'ul', 'ol', 'li', 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'img', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tfoot', 'tr',
        'th', 'td', 'caption', 'colgroup', 'col', 'code', 'pre', 'span', 'div',
        'small', 'sub', 'sup', 'mark', 'abbr', 'time', 'dl', 'dt', 'dd',
    ];

    /** @var list<string> */
    private const DROP_TAGS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'select', 'option', 'textarea',
        'meta', 'link', 'base', 'svg', 'math', 'template', 'noscript', 'audio',
        'video', 'source', 'track', 'canvas', 'portal',
    ];

    /** @var array<string, list<string>> */
    private const ALLOWED_ATTRIBUTES = [
        'a' => ['href', 'title', 'target', 'rel', 'dir', 'lang'],
        'img' => ['src', 'alt', 'title', 'width', 'height', 'loading', 'dir'],
        'th' => ['colspan', 'rowspan', 'scope', 'dir', 'lang'],
        'td' => ['colspan', 'rowspan', 'dir', 'lang'],
        'col' => ['span'],
        'colgroup' => ['span'],
        'abbr' => ['title', 'dir', 'lang'],
        'time' => ['datetime', 'dir', 'lang'],
    ];

    public static function plain(?string $value, int $maxLength = 50000): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = strip_tags($value);
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = mb_scrub($value, 'UTF-8');
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
        $value = trim($value);

        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            $value = mb_substr($value, 0, $maxLength, 'UTF-8');
        }

        return $value;
    }

    public static function html(?string $html, int $maxLength = 500000): ?string
    {
        if ($html === null) {
            return null;
        }

        $html = mb_scrub($html, 'UTF-8');
        $html = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $html) ?? $html;
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        if (mb_strlen($html, 'UTF-8') > $maxLength) {
            throw new ApiException('content_too_long', 'HTML content exceeds the maximum allowed length.', 422);
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="content-api-root">'
            .$html.'</div></body></html>';

        $loaded = $document->loadHTML($wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return '';
        }

        $root = null;
        foreach ($document->getElementsByTagName('div') as $candidate) {
            if ($candidate->getAttribute('id') === 'content-api-root') {
                $root = $candidate;
                break;
            }
        }

        if (! $root instanceof DOMElement) {
            return '';
        }

        self::cleanChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    private static function cleanChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMComment) {
                $parent->removeChild($child);
                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP_TAGS, true)) {
                $parent->removeChild($child);
                continue;
            }

            self::cleanChildren($child);
            self::cleanAttributes($child, $tag);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild !== null) {
                    $parent->insertBefore($child->firstChild, $child);
                }
                $parent->removeChild($child);
            }
        }
    }

    private static function cleanAttributes(DOMElement $element, string $tag): void
    {
        $allowed = self::ALLOWED_ATTRIBUTES[$tag] ?? [];

        /** @var DOMAttr $attribute */
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->name);
            if (! in_array($name, $allowed, true)) {
                $element->removeAttributeNode($attribute);
                continue;
            }

            $value = mb_scrub($attribute->value, 'UTF-8');
            $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? $value;
            $value = trim($value);

            if (in_array($name, ['href', 'src'], true)) {
                $safe = self::safeUrl($value, $name === 'src');
                if ($safe === null) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, $safe);
                }
                continue;
            }

            if ($name === 'target') {
                if (! in_array($value, ['_blank', '_self'], true)) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, $value);
                    if ($value === '_blank') {
                        $element->setAttribute('rel', 'noopener noreferrer');
                    }
                }
                continue;
            }

            if ($name === 'rel') {
                $parts = preg_split('/\s+/', strtolower($value)) ?: [];
                $parts = array_values(array_intersect($parts, ['noopener', 'noreferrer', 'nofollow', 'ugc', 'sponsored']));
                if ($parts === []) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, implode(' ', $parts));
                }
                continue;
            }

            if (in_array($name, ['width', 'height', 'colspan', 'rowspan', 'span'], true)) {
                if (! preg_match('/^\d{1,6}$/', $value)) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, $value);
                }
                continue;
            }

            if ($name === 'loading') {
                if (! in_array($value, ['lazy', 'eager'], true)) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, $value);
                }
                continue;
            }

            if (in_array($name, ['dir', 'scope'], true)) {
                if (! in_array($value, ['ltr', 'rtl', 'auto', 'row', 'col', 'rowgroup', 'colgroup'], true)) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, $value);
                }
                continue;
            }

            if ($name === 'lang') {
                if (! preg_match('/^[a-zA-Z]{2,8}(?:-[a-zA-Z0-9]{1,8})*$/', $value)) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, $value);
                }
                continue;
            }

            if ($name === 'datetime') {
                if (! preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $value)) {
                    $element->removeAttributeNode($attribute);
                } else {
                    $element->setAttribute($name, $value);
                }
                continue;
            }

            $value = mb_substr($value, 0, 1000, 'UTF-8');
            $element->setAttribute($name, $value);
        }
    }

    private static function safeUrl(string $value, bool $image): ?string
    {
        if ($value === '' || str_starts_with($value, '//')) {
            return null;
        }

        if (str_starts_with($value, '/') || str_starts_with($value, '#') || str_starts_with($value, '?')) {
            return $value;
        }

        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $value, $matches) === 1) {
            $scheme = strtolower($matches[1]);
            $allowed = $image ? ['http', 'https'] : ['http', 'https', 'mailto', 'tel'];
            if (! in_array($scheme, $allowed, true)) {
                return null;
            }

            return $value;
        }

        // Relative URL without a scheme.
        return $image ? null : $value;
    }
}
