<?php

namespace Forumwright\Pages;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * "Your own HTML": more than a post may hold (tables, figures, classes of their own), and still nothing that runs, loads from
 * elsewhere by itself, asks for a password or covers the page. No scripts, handlers, styles, forms or frames, whoever
 * wrote it.
 */
final class SafeHtml
{
    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(string $html): string
    {
        $clean = (self::$sanitizer ??= self::make())->sanitize($html);

        // A picture that lost its address goes whole, or a broken one shows in its place.
        return trim((string) preg_replace('/<img(?:\s+(?!src=)[a-z]+="[^"]*")*\s*\/?>/', '', $clean));
    }

    private static function make(): HtmlSanitizer
    {
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(60_000)->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])->allowRelativeLinks()->allowRelativeMedias()->allowMediaSchemes([]);
        foreach (['div', 'section', 'article', 'header', 'footer', 'span', 'p', 'br', 'hr', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'small', 'sub', 'sup', 'code', 'pre', 'kbd', 'blockquote', 'cite',
            'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'figure', 'figcaption', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'details', 'summary', 'time', 'abbr'] as $tag) {
            $config = $config->allowElement($tag, ['class', 'title']);
        }
        $config = $config->allowElement('td', ['class', 'colspan', 'rowspan'])->allowElement('th', ['class', 'colspan', 'rowspan', 'scope'])
            ->allowElement('a', ['href', 'class', 'title'])->allowElement('img', ['src', 'alt', 'width', 'height', 'class'])
            ->blockElement('h1')->blockElement('main')->blockElement('font')->blockElement('center')->withAttributeSanitizer(new OwnClasses)->withAttributeSanitizer(new OwnAddresses)->forceAttribute('a', 'rel', 'noopener noreferrer');

        return new HtmlSanitizer($config);
    }
}
