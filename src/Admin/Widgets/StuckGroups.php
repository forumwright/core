<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Access\AccessResolver;
use Forumwright\Groups\GroupRemoval;
use Forumwright\Models\Group;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Deleted groups that should have been cleaned up long ago: nobody sees them, but their posts are still in the database. */
final class StuckGroups extends Widget
{
    protected static ?int $sort = -19;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'forumwright::admin.widgets.stuck-groups';

    public static function canView(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'settings.manage') && self::groups()->isNotEmpty();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['groups' => self::groups()];
    }

    /** @return Collection<int, Group> */
    private static function groups(): Collection
    {
        return once(fn () => GroupRemoval::unfinished()->where('deleting_at', '<', now()->subDay())->orderBy('id')->limit(5)->get(['id', 'name', 'deleting_at']));
    }
}
