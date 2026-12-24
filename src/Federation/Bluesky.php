<?php

namespace Forumwright\Federation;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bluesky, through Bridgy Fed (the open-source bridge between ActivityPub and Bluesky): following its account from
 * a member's (or the community's) actor bridges them, so they're on Bluesky as handle.host.ap.brid.gy and Bluesky
 * replies come back here as fediverse replies. Unfollowing ends it.
 */
final class Bluesky
{
    public const BRIDGE = 'https://bsky.brid.gy/bsky.brid.gy';

    /** Where the bridge's own account and everyone on Bluesky come from: not the fediverse. */
    public const DOMAIN = 'bsky.brid.gy';

    public function __construct(private readonly Remote $remote, private readonly Fed $fed, private readonly Settings $settings) {}

    /** Where they appear on Bluesky once bridged. */
    public function handleFor(?User $user): string
    {
        $name = $user ? $user->handle : $this->fed->communityName();

        return strtolower($name.'.'.$this->fed->host().'.ap.brid.gy');
    }

    public function bridged(?User $user): bool
    {
        return $user ? $user->fed_bluesky_at !== null : $this->settings->get('federation.bluesky_at') !== null;
    }

    public function set(?User $user, bool $on): void
    {
        if (! $this->fed->enabled() || ($user && ! $this->fed->shares($user))) {
            throw ValidationException::withMessages(['bluesky' => __('forumwright::members.bluesky_needs_fediverse')]);
        }
        $bridge = $this->remote->actor(self::BRIDGE);
        if ($bridge === null) {
            throw ValidationException::withMessages(['bluesky' => __('forumwright::members.bluesky_unreachable')]);
        }
        $owner = $user ? ['user', (int) $user->id] : ['site', 0];
        $actor = $user ? $this->fed->userUrl($user) : $this->fed->siteUrl();
        $follow = $this->follow($actor);
        $activity = $on ? $follow : ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $actor.'#undo-bluesky-'.time(), 'type' => 'Undo', 'actor' => $actor, 'object' => $follow];
        Deliver::dispatch($owner, [(string) ($bridge->shared_inbox ?: $bridge->inbox)], $activity);
        if ($user) {
            $user->forceFill(['fed_bluesky_at' => $on ? now() : null])->save();
        } else {
            $this->settings->set('federation.bluesky_at', $on ? now()->toIso8601String() : null);
        }
        $status = app(BlueskyStatus::class);
        $on ? $status->asked($owner[1]) : $status->forget($owner[1]);
    }

    /** The bridge only looks at an account when it follows, so asking again is an unfollow, then a new follow. */
    public function askOnceMore(User $user): void
    {
        if (($inbox = $this->inbox()) === null) {
            return;
        }
        $actor = $this->fed->userUrl($user);
        $follow = $this->follow($actor);
        Deliver::dispatch(['user', (int) $user->id], [$inbox], ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $actor.'#undo-bluesky-'.time(), 'type' => 'Undo', 'actor' => $actor, 'object' => $follow]);
        Deliver::dispatch(['user', (int) $user->id], [$inbox], ['id' => $follow['id'].'-again'] + $follow)->delay(now()->addMinute());
    }

    /** For an account that has just been erased: the bridge stops showing it. */
    public function stop(int $userId, string $inbox): void
    {
        $actor = $this->fed->base().'/ap/users/'.$userId;
        Deliver::dispatch(['user', $userId], [$inbox], ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $actor.'#undo-bluesky-'.time(), 'type' => 'Undo', 'actor' => $actor, 'object' => $this->follow($actor)]);
    }

    /** Where the bridge listens, as last seen (no request is made). */
    public function inbox(): ?string
    {
        $row = DB::table('fed_remote_actors')->where('uri_hash', hash('sha256', self::BRIDGE))->first(['inbox', 'shared_inbox']);

        return $row === null ? null : (string) ($row->shared_inbox ?: $row->inbox);
    }

    /** @return array<string, string> each with its own id: the bridge ignores one it has seen before */
    private function follow(string $actor): array
    {
        return ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $actor.'#follow-bluesky-'.time(), 'type' => 'Follow', 'actor' => $actor, 'object' => self::BRIDGE];
    }
}
