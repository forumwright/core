<?php

namespace Forumwright\Mail;

use Illuminate\Mail\Markdown;
use Illuminate\Support\HtmlString;

/**
 * The plain text half of our emails, written for people: Laravel sends the Markdown as it is, with its stars, its
 * [links](…) and a backslash before every full stop we escaped.
 */
final class ReadableText extends Markdown
{
    /** @param array<string, mixed> $data */
    public function renderText($view, array $data = [])
    {
        return new HtmlString(self::of((string) parent::renderText($view, $data)));
    }

    public static function of(string $markdown): string
    {
        return (string) preg_replace(
            ['/(?<!\\\\)\[((?:[^\[\]\\\\]|\\\\.)*)\]\((\S+)\)/u', '/(?<!\\\\)\*\*(.+?)(?<!\\\\)\*\*/u', '/^#{1,3} /mu', '/\\\\([\\\\`*_{}\[\]()#+\-.!|<>~])/u'],
            ['$1: $2', '$1', '', '$1'],
            $markdown,
        );
    }
}
