<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

final class RichTextSanitizer
{
    /** @var array<int, string> */
    private const ALLOWED_TAGS = [
        'p', 'br', 'h2', 'h3', 'h4',
        'strong', 'b', 'em', 'i', 'u',
        'ul', 'ol', 'li', 'blockquote', 'hr', 'a',
    ];

    /** @var array<int, string> */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'textarea', 'button', 'select', 'noscript',
    ];

    public static function sanitize(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="yerh-root">'.$html.'</div></body></html>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('yerh-root');
        if (! $root) {
            return self::fromPlainText(strip_tags($html));
        }

        self::cleanChildren($dom, $root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        $output = trim($output);
        if (self::toPlainText($output) === '') {
            return null;
        }

        return $output;
    }

    public static function fromPlainText(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($normalized === '') {
            return null;
        }

        $paragraphs = preg_split('/\n{2,}/', $normalized) ?: [];
        $parts = [];
        foreach ($paragraphs as $paragraph) {
            $trimmed = trim($paragraph);
            if ($trimmed === '') {
                continue;
            }
            $lines = array_map(
                static fn (string $line): string => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                explode("\n", $trimmed),
            );
            $parts[] = '<p>'.implode('<br>', $lines).'</p>';
        }

        return $parts !== [] ? implode("\n", $parts) : null;
    }

    public static function toPlainText(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $withBreaks = preg_replace('#<\s*(br|/p|/h[1-6]|/li|/blockquote|/div)\b[^>]*>#i', "\n", $html) ?? $html;
        $stripped = strip_tags($withBreaks);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = preg_replace("/[ \t]+\n/", "\n", $decoded) ?? $decoded;
        $decoded = preg_replace("/\n{3,}/", "\n\n", $decoded) ?? $decoded;

        return trim($decoded);
    }

    private static function cleanChildren(DOMDocument $dom, DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);

                continue;
            }

            if ($node->nodeType !== XML_ELEMENT_NODE || ! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                $parent->removeChild($node);

                continue;
            }

            // Normalize h1 -> h2 and div -> p for clean semantic hierarchy
            if ($tag === 'h1') {
                $node = self::renameElement($dom, $node, 'h2');
                $tag = 'h2';
            } elseif ($tag === 'div') {
                $node = self::renameElement($dom, $node, 'p');
                $tag = 'p';
            }

            self::cleanChildren($dom, $node);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            // Strip all attributes except safe href on <a>
            $safeHref = null;
            if ($tag === 'a' && $node->hasAttribute('href')) {
                $safeHref = self::sanitizeHref($node->getAttribute('href'));
            }

            $attrNames = [];
            foreach ($node->attributes as $attr) {
                $attrNames[] = $attr->name;
            }
            foreach ($attrNames as $name) {
                $node->removeAttribute($name);
            }

            if ($tag === 'a') {
                if ($safeHref !== null) {
                    $node->setAttribute('href', $safeHref);
                    if (preg_match('#^https?://#i', $safeHref)) {
                        $node->setAttribute('target', '_blank');
                        $node->setAttribute('rel', 'noopener noreferrer');
                    }
                } else {
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);
                }
            }
        }
    }

    private static function renameElement(DOMDocument $dom, DOMElement $element, string $newName): DOMElement
    {
        $replacement = $dom->createElement($newName);
        while ($element->firstChild) {
            $replacement->appendChild($element->firstChild);
        }
        $element->parentNode?->replaceChild($replacement, $element);

        return $replacement;
    }

    private static function sanitizeHref(string $raw): ?string
    {
        $href = trim($raw);
        if ($href === '' || str_starts_with($href, '//')) {
            return null;
        }
        if (str_starts_with($href, '/') || preg_match('#^(https?://|mailto:)#i', $href)) {
            return $href;
        }

        return null;
    }
}
