<?php

namespace Forumwright\Admin\Pages;

use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\PermissionRegistry;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Models\Group;
use Forumwright\Models\User;

/** "Why can't they?": a member, an action, the answer and every rule that made it. */
final class AccessChecker extends Page
{
    protected string $view = 'forumwright::admin.access-checker';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?string $navigationLabel = 'Access checker';

    protected static ?string $title = 'Why can’t they?';

    protected static ?string $slug = 'access';

    protected static ?int $navigationSort = 3;

    public string $search = '';

    public ?int $memberId = null;

    public string $permission = 'post.links';

    /** '' (everywhere), group:ID or tag:ID */
    public string $where = '';

    public static function canAccess(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'moderate.members');
    }

    public function mount(): void
    {
        $this->memberId = (int) request()->query('member') ?: null;
        $p = (string) request()->query('permission', '');
        if ($p !== '' && app(PermissionRegistry::class)->has($p)) {
            $this->permission = $p;
        }
    }

    public function pick(int $id): void
    {
        $this->memberId = $id;
        $this->search = '';
    }

    public function clearMember(): void
    {
        $this->memberId = null;
    }

    protected function getViewData(): array
    {
        $registry = app(PermissionRegistry::class);
        $access = app(AccessResolver::class);
        $results = [];
        $term = trim(ltrim($this->search, '@'));
        if ($this->memberId === null && mb_strlen($term) >= 2) {
            // Prefix matches only: they use the handle/email indexes (no leading-wildcard LIKE).
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
            $like = mb_strtolower($escaped).'%';
            $results = User::query()->fromHere()->whereNull('anonymized_at')
                ->where(fn ($q) => $q->whereLike('handle', $like)->orWhere(fn ($q) => MembersResource::seen($q)->whereLike('email', $like))->orWhereLike('display_name', $escaped.'%')) // an address finds only somebody whose address is shown
                ->orderBy('handle')->limit(8)->get(['id', 'handle', 'display_name', 'avatar_path']);
        }
        $member = $this->memberId ? User::query()->find($this->memberId) : null;
        // A place: a group, or a tag (a tag inside another answers with its parent's rules, as it does for real). Only a tag
        // the one who asks may see: one that's closed to them has no name here either, and no answer.
        $me = auth()->user();
        $tags = app(TagAccess::class)->visible($me instanceof User ? $me : null);
        $groups = app(GroupAccess::class)->readable($me instanceof User ? $me : null, Group::query()->whereNull('course_id')); // the same for groups
        [$kind, $id] = array_pad(explode(':', $this->where, 2), 2, '');
        $place = match ($kind) {
            'group' => (clone $groups)->find((int) $id),
            'tag' => ($tag = $tags->get((int) $id)) ? app(TagAccess::class)->placeFor($this->permission, $tag) : null,
            default => null,
        };
        $decision = $member ? $access->decide($member, $this->permission, $place) : null;
        $options = [];
        foreach ($registry->bySection() as $section => $perms) {
            foreach ($perms as $p) {
                $options[$section][$p['key']] = $p['label'];
            }
        }

        return [
            'results' => $results, 'member' => $member, 'decision' => $decision, 'options' => $options,
            'groups' => $groups->orderBy('name')->limit(200)->pluck('name', 'id'),
            'tagList' => $tags->pluck('name', 'id'),
            'label' => $registry->get($this->permission)['label'],
            'roles' => $member ? $access->rolesFor($member) : collect(),
        ];
    }
}
