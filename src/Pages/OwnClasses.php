<?php

namespace Forumwright\Pages;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Class names in someone's own HTML: only theirs, which start with "own-". The site's own could dress a link up as a
 * sign-in box or lay it over the page.
 */
final class OwnClasses implements AttributeSanitizerInterface
{
    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $own = array_filter(preg_split('/\s+/', $value) ?: [], fn (string $c): bool => preg_match('/^own-[a-z0-9_-]{1,40}$/i', $c) === 1);

        return $own === [] ? null : implode(' ', array_slice($own, 0, 10));
    }
}
