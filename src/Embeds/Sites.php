<?php

namespace Forumwright\Embeds;

use Forumwright\Access\AuditLog;
use Forumwright\Links\LinkPreviews;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;

/** Sites that never get a card, and everything under them ("evil.example" is "shop.evil.example", too). Their links stay links. */
final class Sites
{
    public const MOST = 500;

    public function __construct(private readonly Settings $settings, private readonly AuditLog $log) {}

    /** @return list<string> */
    public function all(): array
    {
        return array_values(array_filter((array) $this->settings->get('embeds.never', []), is_string(...)));
    }

    public function never(string $url): bool
    {
        $never = $this->all();
        for ($host = $never === [] ? '' : LinkPreviews::host($url); $host !== ''; $host = substr((string) strstr($host, '.'), 1)) {
            if (in_array($host, $never, true)) {
                return true;
            }
        }

        return false;
    }

    /** Whatever somebody types or pastes ("https://www.Evil.example/x"), as the name of a site; null when it isn't one. */
    public static function named(string $typed): ?string
    {
        $typed = trim($typed);
        $host = rtrim(LinkPreviews::host(preg_match('~^https?://~i', $typed) ? $typed : 'http://'.$typed), '.');

        return strlen($host) <= 253 && preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]*[a-z0-9])?\.)+[a-z0-9-]*[a-z][a-z0-9-]*$/', $host) ? $host : null;
    }

    public function add(User $by, string $site): void
    {
        $this->set($by, [...$this->all(), $site]);
    }

    /** @param array<mixed> $sites */
    public function set(User $by, array $sites): void
    {
        $old = $this->all();
        $new = array_slice(array_values(array_unique(array_filter(array_map(fn (mixed $s): ?string => is_string($s) ? self::named($s) : null, $sites)))), 0, self::MOST);
        if ($new === $old) {
            return;
        }
        $this->settings->set('embeds.never', $new);
        foreach (['embeds.never' => array_diff($new, $old), 'embeds.again' => array_diff($old, $new)] as $action => $changed) {
            foreach ($changed as $site) {
                $this->log->record($by, $action, details: ['site' => $site]);
            }
        }
    }
}
