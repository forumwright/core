<?php

namespace Forumwright\Support;

use Forumwright\Access\AccessResolver;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Knowledge\Articles;
use Forumwright\Settings\Settings;

/** A process that keeps running remembers settings, roles and rules. Each new piece of work starts from how they are now. */
final class Fresh
{
    public static function start(bool $settings = true): void
    {
        if ($settings) {
            app(Settings::class)->flush();
            app('mail.manager')->forgetMailers();
        }
        app(AccessResolver::class)->flush();
        app(GroupAccess::class)->flush();
        app(TagAccess::class)->flush();
        app(Articles::class)->flush();
    }
}
