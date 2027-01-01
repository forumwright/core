<?php

namespace Forumwright\Federation;

use Forumwright\Models\Group;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;

/**
 * Federation's settings and addresses. Members are Person actors (@handle@host), public groups Group actors
 * (FEP-1b12), and the site has one actor that signs what isn't anyone's (fetching profiles). The admin can turn it
 * off, and keep a list of servers to block (or, stricter, the only servers to talk to).
 */
final class Fed
{
    public const CTYPE = 'application/activity+json';

    public const LD_CTYPE = 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"';

    public function __construct(private readonly Settings $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('federation.enabled', true);
    }

    public function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public function host(): string
    {
        return (string) parse_url($this->base(), PHP_URL_HOST);
    }

    /** 'block': talk to everyone except the listed servers; 'allow': only to the listed servers. */
    public function mode(): string
    {
        return $this->settings->get('federation.mode', 'block') === 'allow' ? 'allow' : 'block';
    }

    /** @return list<string> */
    public function domains(): array
    {
        $raw = (string) $this->settings->get('federation.domains', '');

        return array_values(array_unique(array_filter(array_map(fn ($d) => strtolower(trim(preg_replace('~^https?://~', '', trim($d)) ?? '', " /\t")), preg_split('/[\s,]+/', $raw) ?: []))));
    }

    /** Whether we talk to a server at all (a domain matches its subdomains too). */
    public function allows(string $urlOrDomain): bool
    {
        $host = str_contains($urlOrDomain, '/') ? strtolower((string) parse_url($urlOrDomain, PHP_URL_HOST)) : strtolower($urlOrDomain);
        if ($host === '' || $host === $this->host()) {
            return $host !== '';
        }
        $listed = false;
        foreach ($this->domains() as $d) {
            if ($host === $d || str_ends_with($host, '.'.$d)) {
                $listed = true;
                break;
            }
        }

        return $this->mode() === 'allow' ? $listed : ! $listed;
    }

    public function userUrl(User $user): string
    {
        return $this->base().'/ap/users/'.$user->id;
    }

    public function groupUrl(Group $group): string
    {
        return $this->base().'/ap/groups/'.$group->id;
    }

    public function siteUrl(): string
    {
        return $this->base().'/ap/site';
    }

    /** @return array{0: string, 1: int} owner type and id from one of our actor URLs */
    public function ownerOf(string $actorUrl): ?array
    {
        $p = preg_quote($this->base(), '~');
        if (preg_match('~^'.$p.'/ap/(users|groups)/(\d+)$~', $actorUrl, $m)) {
            return [$m[1] === 'users' ? 'user' : 'group', (int) $m[2]];
        }

        return $actorUrl === $this->siteUrl() ? ['site', 0] : null;
    }

    /** The community's own handle (@name@host): the site name, letters and digits, unless the admin set one. */
    public function communityName(): string
    {
        $set = (string) $this->settings->get('federation.community_handle', '');
        $name = $set !== '' ? $set : (string) $this->settings->get('site.name', config('app.name'));
        $slug = substr((string) preg_replace('/[^a-z0-9_]/', '', strtolower($name)), 0, 30);

        return $slug !== '' ? $slug : 'community';
    }

    public function handleOf(User $user): string
    {
        return '@'.$user->handle.'@'.$this->host();
    }

    /** Whether a member's public posts go out: federation on, they didn't opt out, a real member (not mirrored) the site itself shows. */
    public function shares(?User $user): bool
    {
        // fed_share empty (a member not reloaded since they were made) means the default: on.
        return $user !== null && $this->enabled() && ($user->fed_share ?? true) && $user->isFromHere() && $user->anonymized_at === null && $user->suspended_at === null && $user->awaiting_approval_at === null
            && $this->confirmed($user);
    }

    /** Somebody who never confirmed their address has no profile here, so none for other servers either. */
    private function confirmed(User $user): bool
    {
        // On a row loaded with only some of its columns, null would only mean that nobody asked.
        return array_key_exists('email_verified_at', $user->getAttributes()) || ! $user->exists
            ? $user->email_verified_at !== null
            : User::query()->whereKey($user->getKey())->whereNotNull('email_verified_at')->exists();
    }
}
