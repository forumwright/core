<?php

namespace Forumwright;

use Forumwright\Update\Updates;

/**
 * Version facts about the core. VERSION is the release; an extension's "requires.forumwright" names the
 * version that ADDED the seam it uses, so it is checked against that, never against "whatever is current".
 */
final class Forumwright
{
    /** For a development copy, and the number in deploy/release/stage. Everywhere else it's what's installed: version(). */
    public const VERSION = '0.1.2';

    /** The version this is, or leads to: 0.1.0-alpha.251 is 0.1.0. What an extension asks for is compared with this. */
    public static function version(?string $of = null): string
    {
        $v = $of ?? Updates::current();

        return preg_match('/^\d+\.\d+\.\d+/', $v, $m) ? $m[0] : self::VERSION;
    }

    /** Where the core package lives on disk (views, migrations, lang). */
    public static function path(string $path = ''): string
    {
        return dirname(__DIR__).($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
