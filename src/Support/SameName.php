<?php

namespace Forumwright\Support;

use Normalizer;

/**
 * Whether somebody typed the name of what they're about to delete. A phone writes ’ “ and – by itself where a keyboard
 * has ' " and -, and a space from a pasted name may be another one: to whoever types it, it's the same name.
 */
final class SameName
{
    private const PLAIN = ['~[‘’ʼ‛`´′]~u' => "'", '~[“”„‟″]~u' => '"', '~[‐‑‒–—−]+|-{2,}~u' => '-', '~…~u' => '...', '~[\s\x{00A0}\x{2000}-\x{200B}\x{202F}\x{3000}]+~u' => ' '];

    public static function is(string $typed, string $name): bool
    {
        return self::plain($typed) === self::plain($name);
    }

    private static function plain(string $name): string
    {
        $name = (string) (Normalizer::normalize($name, Normalizer::FORM_C) ?: $name);

        return mb_strtolower(trim((string) preg_replace(array_keys(self::PLAIN), array_values(self::PLAIN), $name)));
    }
}
