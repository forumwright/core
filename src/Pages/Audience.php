<?php

namespace Forumwright\Pages;

use Forumwright\Door\Door;
use Forumwright\Forum\Visible;
use Forumwright\Groups\GroupAccess;
use Forumwright\Members\Mutes;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who a page is drawn for: not a person, but everyone who may see the same things. Parts that fill themselves in are
 * drawn once for them all, so nothing here says who's looking.
 */
final class Audience
{
    /** @var array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>}|null */
    private ?array $visible = null;

    /** What's drawn is for this visitor alone, and never kept. */
    private bool $alone = false;

    public function __construct(private readonly ?User $viewer = null) {}

    /** The same for everyone who may see the same (and muted the same): what a drawing is kept under. */
    public function key(): string
    {
        if ($this->viewer === null) {
            return $this->outside() ? 'stranger' : 'guest'; // what the owner looks at beforehand is never kept for real visitors
        }
        $mutes = app(Mutes::class)->of($this->viewer);

        return hash('xxh128', $this->visible()['posts']->toRawSql().'|'.$this->visible()['groups']->keys()->implode(',').'|'.json_encode([$mutes['word'], $mutes['person'], $mutes['group']]));
    }

    /**
     * Who's looking, or null for a visitor who isn't signed in. Only for a block that's drawn for each visitor (Block::perVisitor): any other
     * drawing is shared, and the next one would see what's meant for this one.
     */
    public function viewer(): ?User
    {
        return $this->alone ? $this->viewer : throw new \LogicException('This drawing is shared with everyone who may see the same. A block that asks who is looking says so in perVisitor().');
    }

    public function alone(): self
    {
        $one = clone $this;
        $one->alone = true;

        return $one;
    }

    /** A stranger, and the community is closed: nothing from inside is for them. */
    public function outside(): bool
    {
        return $this->viewer === null && app(Door::class)->closed();
    }

    /** @return Builder<Post> the posts they may see, without what they muted */
    public function posts(): Builder
    {
        return clone $this->visible()['posts'];
    }

    /** @return Collection<int, Group> the groups they can open, biggest first, by id */
    public function groups(): Collection
    {
        $muted = app(Mutes::class)->of($this->viewer)['group'];

        return $this->visible()['groups']->reject(fn (Group $g): bool => in_array((string) $g->id, $muted, true));
    }

    /** Whether they may know that this group is there at all: one that isn't for their role is named to them nowhere. */
    public function mayKnow(Group $group): bool
    {
        return app(GroupAccess::class)->mayRead($this->viewer, $group);
    }

    /** @return list<int> the tags they can read */
    public function tags(): array
    {
        return $this->visible()['tags'];
    }

    /** @return Builder<User> members of this site, without the ones they muted */
    public function people(): Builder
    {
        $muted = app(Mutes::class)->of($this->viewer)['person'];

        return User::query()->active()->people()->fromHere()->arrived()
            ->when($this->outside(), fn (Builder $q) => $q->whereIn('id', []))
            ->when($muted !== [], fn (Builder $q) => $q->whereNotIn('id', array_map('intval', $muted)));
    }

    /**
     * Without the posts that mention a word they muted.
     *
     * @param  Collection<int, Post>  $posts
     * @return Collection<int, Post>
     */
    public function unmuted(Collection $posts): Collection
    {
        return $posts->reject(fn (Post $p): bool => app(Mutes::class)->wordIn($this->viewer, $p->title, $p->body) !== null)->values();
    }

    /** Whether something meant for 'guests', 'members' or 'group:12' is for them. */
    public function is(?string $who): bool
    {
        return match (true) {
            $who === null || $who === '' => true,
            $who === 'guests' => $this->viewer === null,
            $this->viewer === null => false,
            $who === 'members' => Pages::member($this->viewer),
            default => in_array((int) substr($who, 6), $this->visible()['memberOf'], true),
        };
    }

    /** @return array{groups: Collection<int, Group>, memberOf: list<int>, tags: list<int>, posts: Builder<Post>} */
    private function visible(): array
    {
        return $this->visible ??= app(Visible::class)->for($this->viewer);
    }
}
