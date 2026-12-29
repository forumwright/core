<?php

namespace Forumwright\Livewire\Groups;

use Forumwright\Access\AccessResolver;
use Forumwright\Federation\SentNotes;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Groups;
use Forumwright\Groups\Invites;
use Forumwright\Livewire\TakesUploads;
use Forumwright\Members\Banners;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** The Manage tab: what's waiting (join requests, hidden posts), the group's settings, and its moderators. */
final class GroupManage extends Component
{
    use TakesUploads;

    #[Locked]
    public int $groupId;

    public string $name = '';

    public string $tagline = '';

    public string $about = '';

    public string $rules = '';

    public string $category = '';

    public string $color = '#1e3a8a';

    /** @var TemporaryUploadedFile|null */
    public $banner = null;

    public int $banner_focus = 50;

    public string $visibility = 'public';

    public string $join_question = '';

    public string $newModerator = '';

    /** Who was just made a moderator with the field. */
    public string $added = '';

    public bool $saved = false;

    public function mount(Group $group): void
    {
        $this->groupId = $group->id;
        $this->banner_focus = (int) $group->banner_focus;
        foreach (['name', 'tagline', 'about', 'rules', 'category', 'color', 'visibility', 'join_question'] as $f) {
            $this->{$f} = (string) $group->{$f};
        }
    }

    public function approve(int $userId, Groups $groups): void
    {
        $this->guard(fn () => $groups->approve($this->me(), $this->group(), User::query()->findOrFail($userId)));
    }

    public function decline(int $userId, Groups $groups): void
    {
        $this->guard(fn () => $groups->decline($this->me(), $this->group(), User::query()->findOrFail($userId)));
    }

    public function save(Groups $groups): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:80'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'about' => ['nullable', 'string', 'max:5000'],
            'rules' => ['nullable', 'string', 'max:3000'],
            'category' => ['nullable', 'string', 'max:40'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'visibility' => ['required', 'in:public,private'],
            'join_question' => ['nullable', 'string', 'max:200'],
            'banner' => ['nullable', 'file', 'image', 'max:'.(int) config('forumwright.banner_max_kb', 8192)],
            'banner_focus' => ['integer', 'between:0,100'],
        ]);
        $banner = $data['banner'] ?? null;
        $focus = (int) $data['banner_focus'];
        unset($data['banner'], $data['banner_focus']);
        foreach ($data as $k => $v) {
            $data[$k] = is_string($v) && trim($v) === '' ? null : $v;
        }
        $data['name'] = $this->name;
        $this->guard(function () use ($groups, $data, $banner, $focus) {
            $group = $this->group();
            $groups->update($this->me(), $group, $data); // checks the member may manage it
            $group->forceFill(['banner_focus' => $focus])->save();
            if ($banner !== null) {
                app(Banners::class)->store($group, $banner);
                $this->banner = null;
            }
        });
        $this->saved = ! $this->getErrorBag()->any();
    }

    /** Admins only: this group on top of Groups (one at a time; off goes back to the busiest of the week). */
    public function toggleFeatured(Settings $settings): void
    {
        $group = $this->group();
        abort_unless(app(AccessResolver::class)->can($this->me(), 'settings.manage') && $group->visibility === Group::PUBLIC, 403);
        $settings->set('groups.featured', (int) $settings->get('groups.featured', 0) === $group->id ? 0 : $group->id);
    }

    public function removeBanner(GroupAccess $access, Banners $banners): void
    {
        $group = $this->group();
        abort_unless($access->canManage($this->me(), $group), 403);
        $banners->remove($group);
        $this->banner = null;
        $this->banner_focus = 50;
    }

    public function makeModerator(Groups $groups): void
    {
        $this->resetErrorBag('newModerator');
        $this->added = '';
        $handle = strtolower(ltrim(trim($this->newModerator), '@'));
        $member = User::query()->where('handle', $handle)->first();
        if ($member === null) {
            $this->addError('newModerator', __('forumwright::groups.no_such_member'));

            return;
        }
        $this->guard(function () use ($groups, $member): void {
            $groups->setRole($this->me(), $this->group(), $member, GroupMember::MODERATOR);
            $this->added = $member->firstName();
            $this->newModerator = '';
        }, 'newModerator');
    }

    public function allowAgain(int $userId, Groups $groups): void
    {
        $this->guard(fn () => $groups->allowAgain($this->me(), $this->group(), User::query()->findOrFail($userId)));
    }

    public function render(GroupAccess $access): View
    {
        $group = $this->group();
        abort_unless($access->canModerate($this->me(), $group), 403);

        return view('forumwright::livewire.groups.group-manage', [
            'group' => $group,
            'elsewhere' => $this->visibility === 'private' && $group->visibility === Group::PUBLIC ? app(SentNotes::class)->count($group) : 0,
            'viewer' => $this->me(),
            'canManage' => $access->canManage($this->me(), $group),
            'mayInvite' => app(Invites::class)->mayLink($this->me(), $group),
            'canFeature' => app(AccessResolver::class)->can($this->me(), 'settings.manage'),
            'featured' => (int) app(Settings::class)->get('groups.featured', 0) === $group->id,
            'pending' => GroupMember::query()->where('group_id', $group->id)->where('state', 'pending')->with('user:id,handle,display_name,avatar_path')->orderBy('id')->limit(50)->get(),
            'hidden' => Post::query()->where('group_id', $group->id)->whereNotNull('hidden_at')->where('hidden_reason', '!=', 'deleted by author')
                ->with('author:id,handle,display_name')->orderByDesc('hidden_at')->limit(10)->get(),
            'staff' => GroupMember::query()->where('group_id', $group->id)->where('state', 'active')->whereIn('role', [GroupMember::OWNER, GroupMember::MODERATOR])
                ->with('user:id,handle,display_name,avatar_path')->orderBy('id')->get(),
            'keptOut' => GroupMember::query()->where('group_id', $group->id)->where('state', GroupMember::BLOCKED)->with('user:id,handle,display_name,avatar_path')->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get(),
        ]);
    }

    private function group(): Group
    {
        return Group::query()->findOrFail($this->groupId);
    }

    private function guard(\Closure $do, string $field = 'manage'): void
    {
        $this->resetErrorBag($field); // an answer to what they did before says nothing about this
        try {
            $do();
        } catch (AuthorizationException) {
            $this->addError($field, __('forumwright::groups.not_allowed'));
        } catch (ValidationException $e) {
            $this->addError($field, (string) collect($e->errors())->flatten()->first());
        }
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
