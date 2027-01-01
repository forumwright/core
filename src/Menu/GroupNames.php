<?php

namespace Forumwright\Menu;

use Forumwright\Access\AccessResolver;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a private group is called is only for those who are in it or look after posts, as everywhere else. Somebody else who
 * arranges the menu can move its link, and reads "A private group".
 */
final class GroupNames
{
    public const NONE = 'A private group';

    /** @var array<int, list<int>|null> by member, the groups they're in; null: every name is for them */
    private array $theirs = [];

    public function __construct(private readonly AccessResolver $access) {}

    public function may(User $me, int $group): bool
    {
        $in = $this->groupsOf($me);

        return $this->access->can($me, 'forum.view', new Place('group', $group)) && ($in === null || in_array($group, $in, true));
    }

    /**
     * Whether a menu's entry is a group that they aren't to know by name: a private one they aren't in, or one that isn't there for them at all.
     *
     * @param  array<string, mixed>  $entry
     */
    public function unnamed(array $entry, ?User $me): bool
    {
        if (! str_starts_with((string) ($entry['to'] ?? ''), 'group:')) {
            return false;
        }
        $id = (int) substr((string) $entry['to'], 6);

        return ($entry['fact']['private'] ?? false) ? $me === null || ! $this->may($me, $id) : $me !== null && ! $this->access->can($me, 'forum.view', new Place('group', $id));
    }

    /**
     * Only groups whose name they may know.
     *
     * @param  Builder<Group>  $groups
     * @return Builder<Group>
     */
    public function among(Builder $groups, User $me): Builder
    {
        $in = $this->groupsOf($me);

        $groups = app(GroupAccess::class)->readable($me, $groups);

        return $in === null ? $groups : $groups->where(fn (Builder $q): Builder => $q->where('visibility', '<>', 'private')->orWhereIn('id', $in));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> by number; without the ones that are deleted
     */
    public function named(array $ids, User $me): array
    {
        return $ids === [] ? [] : Group::query()->whereIn('id', $ids)->orderBy('id')->get(['id', 'name', 'visibility'])
            ->mapWithKeys(fn (Group $g): array => [$g->id => $this->unnamed(['to' => 'group:'.$g->id, 'fact' => ['private' => $g->isPrivate()]], $me) ? self::NONE : $g->name])->all();
    }

    /**
     * A menu's entries as they may see them: nothing that's known about a private group says which one it is.
     *
     * @param  list<array<string, mixed>>  $list  entries with what's known about them (Menus::known)
     * @return list<array<string, mixed>>
     */
    public function leaveOut(array $list, User $me): array
    {
        return array_map(function (array $e) use ($me): array {
            if ($this->unnamed($e, $me)) {
                $e['fact'] = ['name' => self::NONE, 'unnamed' => true] + (isset($e['fact']['slug']) ? ['slug' => '-'] : []) + array_diff_key($e['fact'], ['about' => 1]);
            }

            return isset($e['kids']) ? ['kids' => $this->leaveOut($e['kids'], $me)] + $e : $e;
        }, $list);
    }

    /** @return list<int>|null */
    private function groupsOf(User $me): ?array
    {
        return array_key_exists($me->id, $this->theirs) ? $this->theirs[$me->id] : $this->theirs[$me->id] = $this->access->can($me, 'moderate.posts')
            ? null : array_values(GroupMember::query()->where('user_id', $me->id)->where('state', 'active')->pluck('group_id')->map(fn ($id): int => (int) $id)->all());
    }
}
