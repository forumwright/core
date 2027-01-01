<?php

namespace Forumwright\Menu;

use Forumwright\Access\AccessResolver;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Forumwright\Pages\Pages;

/**
 * Whoever looks at the menu, and what of it is for them. A visitor's answers are kept with the links. A member's come from
 * their roles, which every page has read by then. Only "is this member in that group?" asks the database, once for all links.
 *
 * @phpstan-import-type Entry from Menus
 */
final class Reader
{
    /**
     * @param  list<int>  $groups  every group the menu asks about
     * @param  list<int>|null  $in  the ones of them they're in; null: ask when it matters
     */
    public function __construct(private readonly ?User $me, private readonly AccessResolver $access, private readonly array $groups, private ?array $in = null) {}

    /** Whether the owner meant this link for them. It hides the link only: what they may open is for mayOpen(). */
    public function isMeant(?string $who): bool
    {
        [$kind, $ids] = explode(':', (string) $who, 2) + [1 => ''];

        return match ($kind) {
            '' => true,
            'guests' => $this->me === null,
            'members' => $this->me !== null,
            'roles' => $this->me !== null && $this->hasRole(array_map('intval', explode(',', $ids))),
            'group' => $this->isIn((int) $ids),
            default => false,
        };
    }

    /** @param Entry $entry one that leads to a page, tag, group, course or section */
    public function mayOpen(array $entry): bool
    {
        $fact = $entry['fact'] ?? [];
        if ($this->me === null) {
            return ($fact['guest'] ?? false) === true; // no kept answer: not shown
        }
        [$kind, $id] = explode(':', $entry['to'], 2);

        return match ($kind) {
            'page' => match ($for = $fact['for'] ?? '') {
                'everyone' => true,
                'members' => Pages::member($this->me),
                default => str_starts_with($for, 'group:') && $this->isIn((int) substr($for, 6)),
            },
            'course' => ($fact['guest'] ?? false) === true,
            'tag', 'section' => $this->maySee(Things::KINDS[$kind][1], $fact['places'] ?? []),
            'group' => $this->maySee('group', [(int) $id]) && (! ($fact['private'] ?? false) || $this->isIn((int) $id) || $this->access->can($this->me, 'moderate.posts')),
            default => false,
        };
    }

    /** @param list<int> $places every one of them has to say yes */
    private function maySee(string $kind, array $places): bool
    {
        foreach ($places as $id) {
            if (! $this->access->can($this->me, 'forum.view', new Place($kind, $id))) {
                return false;
            }
        }

        return $places !== [];
    }

    /** @param list<int> $roles whoever may do everything sees these links, too */
    private function hasRole(array $roles): bool
    {
        foreach ($this->access->rolesFor($this->me) as $role) {
            if ($role->grants_all || in_array((int) $role->id, $roles, true)) {
                return true;
            }
        }

        return false;
    }

    private function isIn(int $group): bool
    {
        if ($this->me === null) {
            return false;
        }
        $this->in ??= array_values(GroupMember::query()->where('user_id', $this->me->id)->where('state', 'active')->whereIn('group_id', $this->groups)->pluck('group_id')->map(fn ($id): int => (int) $id)->all());

        return in_array($group, $this->in, true);
    }
}
