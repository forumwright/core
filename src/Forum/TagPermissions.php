<?php

namespace Forumwright\Forum;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Access\PermissionRegistry;
use Forumwright\Access\PlaceLevels;
use Forumwright\Access\StaffOnly;
use Forumwright\Federation\RecallPosts;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Pages\Renderer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;

/**
 * The admin's three plain choices for a tag (who can see, start, reply: Everyone, Members, Staff, Admins only) written as
 * ordinary place rules, Block here for the roles left out, so the access checker explains them like any other.
 * "Everyone" means the site's own rules (no rules here); Staff = roles that can moderate posts site-wide,
 * admins = the ones that can manage roles.
 */
final class TagPermissions
{
    public const EVERYONE = PlaceLevels::EVERYONE;

    public const MEMBERS = PlaceLevels::MEMBERS;

    public const STAFF = PlaceLevels::STAFF;

    public const ADMINS = PlaceLevels::ADMINS;

    /** From the widest to the narrowest. */
    public const LEVELS = PlaceLevels::LEVELS;

    /** choice key => the permission it sets */
    public const CHOICES = ['see' => 'forum.view', 'start' => 'discussion.start', 'reply' => 'post.create'];

    public function __construct(private readonly ConnectionInterface $db, private readonly AccessResolver $access, private readonly AuditLog $log, private readonly PlaceLevels $levels, private readonly StaffOnly $staff, private readonly PermissionRegistry $registry) {}

    /** @return array{see: string, start: string, reply: string} */
    public function read(Tag $tag): array
    {
        return $this->readAll()[$tag->id] ?? ['see' => self::EVERYONE, 'start' => self::EVERYONE, 'reply' => self::EVERYONE];
    }

    /**
     * The three choices that count for a tag now: its own, or those of the tag it goes by.
     *
     * @return array{see: string, start: string, reply: string}
     */
    public function counting(Tag $tag): array
    {
        return $this->read($this->placeOf($tag) ?? $tag);
    }

    /** Before a tag goes: every rule that counts for it goes to the tags inside that follow it, as their own. */
    public function handDown(Tag $tag): void
    {
        $rows = $this->db->table('role_permissions')->where(['scope' => 'tag', 'scope_id' => $this->placeOf($tag)?->id])->get(['role_id', 'permission', 'scope', 'effect'])->map(fn ($r) => (array) $r)->all();
        foreach (Tag::query()->where(['parent_id' => $tag->id, 'own_permissions' => false])->lockForUpdate()->pluck('id') as $id) {
            $this->db->table('role_permissions')->where(['scope' => 'tag', 'scope_id' => $id])->delete();
            $this->db->table('role_permissions')->insert(array_map(fn (array $r) => $r + ['scope_id' => $id], $rows));
            Tag::query()->whereKey($id)->update(['own_permissions' => true]);
        }
        $this->db->table('role_permissions')->where(['scope' => 'tag', 'scope_id' => $tag->id])->delete();
        $this->access->changed();
    }

    /**
     * Every tag's three choices in a few queries (the admin's tag list).
     *
     * @return array<int, array{see: string, start: string, reply: string}>
     */
    public function readAll(): array
    {
        $levels = $this->levels->read('tag', array_values(self::CHOICES));
        $out = [];
        foreach (Tag::query()->pluck('id') as $id) {
            foreach (self::CHOICES as $choice => $permission) {
                $out[(int) $id][$choice] = $levels[$id.'|'.$permission] ?? self::EVERYONE;
            }
        }

        return $out;
    }

    /**
     * @param  User|null  $by  nobody: an import did it
     * @param  array<string, string>  $choices  see / start / reply => everyone | members | staff | admins
     * @param  bool  $checked  mayChange() was asked already, for a change that moves the tag too
     */
    public function write(?User $by, Tag $tag, array $choices, bool $checked = false): void
    {
        if ($by !== null && ! $checked) {
            $this->mayChange($by, $tag->refresh(), $choices, $tag->parent_id);
        }
        $tag->forceFill(['own_permissions' => true])->save();
        $this->db->transaction(function () use ($tag, $choices) {
            foreach (self::CHOICES as $choice => $permission) {
                $this->levels->write($permission, $tag, $choices[$choice] ?? self::EVERYONE);
            }
        });
        RecallPosts::soon();
        app(Renderer::class)->forget();
        $this->log->record($by, 'tag.permissions', 'tag', $tag->id, $choices);
    }

    /**
     * Only who can do something in a tag changes who can: "Everyone" for a closed one would let them in themselves. One they
     * can't see stays as it is and where it is.
     *
     * @param  Tag  $was  as it is before the change; one that's new has only the tag it goes in
     * @param  array<string, string>|null  $choices  null: it goes by its parent's
     * @param  int|null  $parentId  the tag it's in after the change
     *
     * @throws AuthorizationException
     */
    public function mayChange(User $by, Tag $was, ?array $choices, ?int $parentId): void
    {
        $place = $this->placeOf($was);
        $all = $this->readAll();
        $now = $all[$place->id ?? 0] ?? [];
        $choices ??= $all[$parentId === null ? 0 : ($this->placeOf(Tag::query()->find($parentId) ?? new Tag)->id ?? 0)] ?? [];
        $beyond = [];
        foreach (self::CHOICES as $choice => $permission) {
            if (($choices[$choice] ?? self::EVERYONE) !== ($now[$choice] ?? self::EVERYONE)) {
                $beyond[] = $this->access->mayGive($by, $permission, $place) ? null : mb_strtolower($this->registry->get($permission)['label']);
            }
        }
        if ($was->exists && ($beyond !== [] || $parentId !== $was->parent_id) && ! $this->mayTouch($by, $was)) {
            throw new AuthorizationException(__('forumwright::access.tag_unseen'));
        }
        if (array_filter($beyond) !== []) {
            throw new AuthorizationException(__('forumwright::access.tag_beyond', ['list' => implode(', ', array_filter($beyond))]));
        }
    }

    /** Whether they may change who can use a tag, move it or delete it: what's closed to them isn't theirs. */
    public function mayTouch(User $by, Tag $tag, string $choice = 'see'): bool
    {
        $place = $this->placeOf($tag);

        return $this->access->mayGive($by, self::CHOICES['see'], $place) && $this->access->mayGive($by, self::CHOICES[$choice], $place);
    }

    /** The tag whose rules count; null for a new one at the top. */
    private function placeOf(Tag $tag): ?Tag
    {
        $place = $tag->parent_id === null || $tag->own_permissions ? $tag : $tag->ruledBy($this->tags());

        return $place->exists ? $place : null;
    }

    /** @return Collection<int, Tag> as they are now: an import and a change ask in the middle of their work */
    private function tags(): Collection
    {
        return Tag::query()->get(['id', 'name', 'parent_id', 'own_permissions'])->keyBy('id');
    }

    /** Whether nobody but staff (or nobody but admins) can see it: every other role is left out by the rules that count for this tag. */
    public function onlySeenBy(string $level, Tag $tag): bool
    {
        $left = $this->db->table('role_permissions')->where(['permission' => self::CHOICES['see'], 'scope' => 'tag', 'effect' => 'block'])
            ->where('scope_id', $this->placeOf($tag)?->id)->pluck('role_id')->map(fn ($id) => (int) $id)->all();

        return array_diff($this->staff->without($level), $left) === [];
    }

    /**
     * Who can see each tag, with the ones that follow their parent.
     *
     * @return array<int, string> tag id => everyone | members | staff | admins
     */
    public function seenBy(): array
    {
        $all = $this->readAll();
        $out = [];
        foreach ($tags = $this->tags() as $tag) {
            $out[$tag->id] = $all[$tag->ruledBy($tags)->id]['see'] ?? self::EVERYONE;
        }

        return $out;
    }

    /** A tag inside another goes back to its parent's permissions: its own rules are removed. */
    public function followParent(User $by, Tag $tag, bool $checked = false): void
    {
        if (! $checked) {
            $this->mayChange($by, $tag->refresh(), null, $tag->parent_id);
        }
        $this->db->table('role_permissions')->where(['scope' => 'tag', 'scope_id' => $tag->id])->delete();
        $tag->forceFill(['own_permissions' => false])->save();
        $this->access->changed();
        RecallPosts::soon();
        app(Renderer::class)->forget();
        $this->log->record($by, 'tag.permissions', 'tag', $tag->id, ['follows' => 'parent']);
    }
}
