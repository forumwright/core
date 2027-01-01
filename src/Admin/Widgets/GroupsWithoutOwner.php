<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Access\AccessResolver;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Groups whose only owner erased their account, with no moderator to follow: the site's admins look after them until one of its members owns it. */
final class GroupsWithoutOwner extends Widget
{
    private const SHOWN = 5;

    protected static ?int $sort = -19;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'forumwright::admin.widgets.groups-without-owner';

    public static function canView(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'settings.manage') && self::groups()->isNotEmpty();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $groups = self::groups();
        $count = (int) $groups->first()?->getAttribute('in_all');

        return ['groups' => $groups, 'count' => $count, 'more' => $count - $groups->count()];
    }

    /**
     * The first few that are there for whoever looks, each with how many there are in all. One query per request, though the page asks several times.
     *
     * @return Collection<int, Group>
     */
    private static function groups(): Collection
    {
        $me = auth()->user();

        return once(fn () => app(GroupAccess::class)->readable($me instanceof User ? $me : null, Group::query())->select(['id', 'slug', 'name', 'course_id'])->selectRaw('count(*) over () as in_all')->whereNull('course_id')
            ->whereNotIn('id', GroupMember::query()->select('group_id')->where('role', GroupMember::OWNER)->where('state', 'active'))
            ->orderByDesc('members_count')->orderBy('id')->limit(self::SHOWN)->get());
    }
}
