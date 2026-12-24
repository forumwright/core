<?php

namespace Forumwright\Settings;

use DOMDocument;
use DOMElement;

/**
 * An uploaded SVG, down to its drawing. An SVG opened at its own address is a page on this site, so its scripts would
 * run as whoever opened it. Only the elements and attributes a picture needs are kept: anything else is dropped.
 */
final class SafeSvg
{
    private const ELEMENTS = ['svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'style', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon',
        'text', 'tspan', 'textPath', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'pattern', 'marker', 'filter', 'feBlend', 'feColorMatrix',
        'feComponentTransfer', 'feComposite', 'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feMerge', 'feMergeNode',
        'feMorphology', 'feOffset', 'feTurbulence'];

    /** @return string|null null: it isn't an SVG */
    public static function clean(string $svg): ?string
    {
        $dom = new DOMDocument;
        // No entities, no outside files. A doctype is dropped below, with whatever it declares.
        if (stripos($svg, '<!ENTITY') !== false || trim($svg) === '' || ! @$dom->loadXML($svg, LIBXML_NONET | LIBXML_NOCDATA)) {
            return null;
        }
        $root = $dom->documentElement;
        if (! $root instanceof DOMElement || $root->localName !== 'svg' || $root->namespaceURI !== 'http://www.w3.org/2000/svg') {
            return null;
        }
        self::tidy($root);

        return $dom->saveXML($root) ?: null;
    }

    private static function tidy(DOMElement $el): void
    {
        foreach (iterator_to_array($el->attributes) as $a) {
            $name = strtolower($a->nodeName);
            $ours = $a->namespaceURI === null || in_array($name, ['xlink:href', 'xml:space'], true);
            if (! $ours || str_starts_with($name, 'on') || (str_ends_with($name, 'href') && ! str_starts_with(trim($a->value), '#')) || ! self::staysHere($a->value)) {
                $el->removeAttributeNode($a);
            }
        }
        foreach (iterator_to_array($el->childNodes) as $child) {
            if ($child instanceof DOMElement && $child->namespaceURI === 'http://www.w3.org/2000/svg' && in_array($child->localName, self::ELEMENTS, true)
                && ($child->localName !== 'style' || self::staysHere($child->textContent))) {
                self::tidy($child);
            } elseif ($child->nodeType !== XML_TEXT_NODE) {
                $el->removeChild($child);
            }
        }
    }

    /** Points at nothing outside the picture: no imports, no url() but to its own parts, no other way to name a file, no escapes that would hide one. */
    private static function staysHere(string $css): bool
    {
        return ! preg_match('/\\\\|@import|javascript:|(?:image-set|image|src)\s*\(|url\(\s*["\']?\s*(?!["\'#\s])/i', $css);
    }
}
