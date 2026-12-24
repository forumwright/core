<?php

namespace Forumwright\Knowledge;

use Forumwright\Models\KbArticle;
use Forumwright\Settings\Settings;
use Forumwright\Update\Updates;

/**
 * "Checked on alpha.124": which version articles are checked against. Off until the owner chooses this site's own version
 * or types one for their own product. Whether a check still counts is worked out when the page is shown, so it ends by
 * itself after an update.
 */
final class Checked
{
    public const OFF = 'off';

    public const SITE = 'site';

    public const OWN = 'own';

    public function __construct(private readonly Settings $settings) {}

    /** The version right now, or null when articles aren't checked on one. */
    public function current(): ?string
    {
        return match ($this->settings->get('kb.check', self::OFF)) {
            self::SITE => self::site(),
            self::OWN => trim((string) $this->settings->get('kb.check_version', '')) ?: null,
            default => null,
        };
    }

    /** @return array{version: string, now: bool}|null what to show on an article */
    public function on(KbArticle $article): ?array
    {
        $current = $this->current();

        return $current === null || $article->checked_version === null ? null : ['version' => $article->checked_version, 'now' => $article->checked_version === $current];
    }

    public static function site(): string
    {
        return mb_substr(Updates::current(), 0, 40);
    }
}
