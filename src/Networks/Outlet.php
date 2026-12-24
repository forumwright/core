<?php

namespace Forumwright\Networks;

use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;

/**
 * Something that takes posts to other networks and brings answers back (Pro's bridge). Every member is asked once per
 * network before anything of theirs goes to one of these. Its answers must be quick: it's asked while pages are made.
 */
interface Outlet
{
    /** @return list<string> the networks that are connected now (no query when there are none) */
    public function connected(): array;

    /** @return list<string> the networks a discussion under this tag would go to, or an answer in this discussion */
    public function reaches(?Tag $tag, ?Post $in): array;

    public function posted(Post|Reply $subject): void;

    public function edited(Post|Reply $subject): void;

    /** Taken down here (it may be gone from the database already). */
    public function removed(Post|Reply $subject): void;

    /** Someone gave or took back a reaction to a whole post or reply. */
    public function reacted(Post|Reply $subject): void;

    /** They don't share on this network any more: what's there comes back. */
    public function stopped(User $user, string $network): void;

    /** Something may have stopped being public: look soon. */
    public function recheck(): void;

    /**
     * Where this discussion and these replies are.
     *
     * @param  list<int>  $replyIds
     * @return array{post: array<string, array{url: ?string, place: ?string, started: bool}>, replies: array<int, list<string>>}
     */
    public function sent(Post $post, array $replyIds): array;

    /** @return array<string, int> how many posts and replies went to each network since then (for the admin) */
    public function out(\DateTimeInterface $since): array;

    /** @return array<string, string> which way it goes with each connected network: both, out, in, or none while nothing is picked */
    public function directions(): array;

    /**
     * What's connected to what, for the admin. A network that has no such pairs (or isn't connected) is left out.
     *
     * @return array<string, list<array{id: int, tag: string, place: string, way: string}>> way: both, out or in
     */
    public function pairs(): array;

    /** The owner picked another direction for one pair of this network, or for all of them. */
    public function turn(string $network, string $way, ?int $pair): void;

    /** @return array<string, list<string>> what's wrong with a connected network, in plain words for the owner */
    public function troubles(): array;
}
