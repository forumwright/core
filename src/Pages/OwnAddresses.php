<?php

namespace Forumwright\Pages;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Addresses in someone's own HTML. A picture comes from this site only, or whoever opens the page tells another server
 * they did: "/storage/x.png", never "//elsewhere/x.png" or anything a browser reads as that. A link follows Link's rule.
 */
final class OwnAddresses implements AttributeSanitizerInterface
{
    public function getSupportedElements(): array
    {
        return ['a', 'img'];
    }

    public function getSupportedAttributes(): array
    {
        return ['href', 'src'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $to = Link::clean($value);
        $good = $element === 'img' ? str_starts_with($to, '/') : preg_match('~^(?:[/#]|[a-z]+:)~i', $to) === 1 && ! str_starts_with($to, 'page:'); // a place's short name means nothing here

        return $good ? $to : null;
    }
}
