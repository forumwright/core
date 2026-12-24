<?php

namespace Forumwright\Admin\Widgets;

use Filament\Widgets\Widget;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Who joined lately, with a link to each profile. */
final class NewestMembers extends Widget
{
    protected static ?int $sort = -3;

    protected static bool $isLazy = false;

    protected string $view = 'forumwright::admin.widgets.newest-members';

    /** @return Collection<int, User> */
    public function members(): Collection
    {
        return User::query()->people()->fromHere()
            // Someone who hasn't confirmed their email has no public profile yet: only who looks after members sees them.
            ->unless(MembersResource::canViewAny(), fn (Builder $q) => $q->whereNotNull('email_verified_at')->whereNull('awaiting_approval_at')->active())
            ->latest('id')->limit(6)
            ->get(['id', 'handle', 'display_name', 'avatar_path', 'created_at', 'trust_level']);
    }
}
