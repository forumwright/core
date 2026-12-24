<?php

namespace Forumwright\Livewire;

use Forumwright\Federation\Bluesky;
use Forumwright\Federation\Fed;
use Forumwright\Federation\SentNotes;
use Forumwright\Members\Avatars;
use Forumwright\Members\Banners;
use Forumwright\Members\Handle;
use Forumwright\Models\User;
use Forumwright\Networks\Answers;
use Forumwright\Networks\Networks;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('forumwright::layouts.app')]
#[Title('Your profile')]
final class ProfileSettings extends Component
{
    use WithFileUploads;

    public string $display_name = '';

    public string $handle = '';

    public string $bio = '';

    public string $pronouns = '';

    public string $location = '';

    public string $website = '';

    public string $cover_color = '';

    /** @var TemporaryUploadedFile|null */
    public $avatar = null;

    /** @var TemporaryUploadedFile|null */
    public $banner = null;

    public int $banner_focus = 50;

    public string $messages_from = 'everyone';

    public bool $share_read_receipts = true;

    public bool $share_typing = true;

    public bool $notify_message_email = true;

    public bool $ai_posts = true;

    public bool $savedAi = false;

    /** Their public posts go to the fediverse (Mastodon and the rest). */
    public bool $fed_share = true;

    /** Who sees them online: everyone, their connections, nobody. */
    public string $online_to = 'everyone';

    public bool $saved = false;

    public function mount(): void
    {
        $user = $this->user();
        abort_unless($user->can('profile.edit'), 403, __('forumwright::members.cannot_edit_profile'));
        $this->display_name = $user->display_name;
        $this->handle = $user->handle;
        $this->bio = (string) $user->bio;
        $this->pronouns = (string) $user->pronouns;
        $this->location = (string) $user->location;
        $this->website = (string) $user->website;
        $this->cover_color = (string) $user->cover_color;
        $this->banner_focus = (int) $user->banner_focus;
        $this->messages_from = $user->messages_from;
        $this->share_read_receipts = $user->share_read_receipts;
        $this->share_typing = $user->share_typing;
        $this->notify_message_email = $user->notify_message_email;
        $this->ai_posts = $user->ai_posts;
        $this->online_to = in_array($user->online_to, ['everyone', 'connections', 'nobody'], true) ? $user->online_to : ($user->show_online ? 'everyone' : 'nobody');
        $this->fed_share = $user->fed_share ?? true;
    }

    /** Saved right away, without the rest of the page: whoever turns this off shouldn't have to look for a button. */
    public function updatedAiPosts(): void
    {
        $user = auth()->user();
        if ($user instanceof User) {
            $user->forceFill(['ai_posts' => $this->ai_posts])->save();
            $this->savedAi = true;
        }
    }

    public function save(Avatars $avatars, Banners $banners): void
    {
        $user = $this->user();
        abort_unless($user->can('profile.edit'), 403);
        $this->handle = Handle::normalize($this->handle);
        $data = $this->validate([
            'display_name' => ['required', 'string', 'max:80'],
            'handle' => Handle::rules($user->id),
            'bio' => ['nullable', 'string', 'max:500'],
            'pronouns' => ['nullable', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:80'],
            'website' => ['nullable', 'string', 'max:255', 'url:https', 'regex:~^https://~i'],
            'cover_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'avatar' => ['nullable', 'file', 'image', 'max:'.(int) config('forumwright.avatar_max_kb', 4096)],
            'banner' => ['nullable', 'file', 'image', 'max:'.(int) config('forumwright.banner_max_kb', 8192)],
            'banner_focus' => ['integer', 'between:0,100'],
            'messages_from' => ['required', 'in:everyone,following,connections,nobody'],
            'online_to' => ['required', 'in:everyone,connections,nobody'],
            'share_read_receipts' => ['boolean'],
            'share_typing' => ['boolean'],
            'notify_message_email' => ['boolean'],
            'fed_share' => ['boolean'],
        ], [], [
            'display_name' => __('forumwright::members.display_name'),
            'handle' => __('forumwright::members.handle'),
        ]);
        $user->forceFill([
            'display_name' => $data['display_name'],
            'handle' => $data['handle'],
            'bio' => ($data['bio'] ?? '') === '' ? null : $data['bio'],
            'pronouns' => ($data['pronouns'] ?? '') === '' ? null : $data['pronouns'],
            'location' => ($data['location'] ?? '') === '' ? null : $data['location'],
            'website' => ($data['website'] ?? '') === '' ? null : $data['website'],
            'cover_color' => ($data['cover_color'] ?? '') === '' ? null : strtolower($data['cover_color']),
            'messages_from' => $data['messages_from'],
            'share_read_receipts' => (bool) $data['share_read_receipts'],
            'share_typing' => (bool) $data['share_typing'],
            'notify_message_email' => (bool) $data['notify_message_email'],
            'online_to' => $data['online_to'],
            'show_online' => $data['online_to'] === 'everyone', // the site-wide "Online now" list shows only those who show everyone
            'fed_share' => (bool) $data['fed_share'],
            'banner_focus' => (int) $data['banner_focus'],
        ])->save();
        if ($this->banner !== null) {
            $banners->store($user, $this->banner);
            $user->forceFill(['banner_focus' => (int) $data['banner_focus']])->save();
            $this->banner = null;
        }
        if ($this->avatar !== null) {
            $avatars->store($user, $this->avatar);
            $this->avatar = null;
        }
        $this->saved = true;
    }

    /** One network on or off, at once. Off also takes back what's there. */
    public function elsewhere(string $network, bool $on, Answers $answers, Bluesky $bluesky): void
    {
        $user = $this->user();
        if ($network === 'fediverse') {
            $user->forceFill(['fed_share' => $this->fed_share = $on])->save();
        } elseif ($network === 'bluesky') {
            if ($on && ! $bluesky->bridged($user) && in_array('bluesky', app(Networks::class)->asking(), true)) {
                $answers->save($user, ['bluesky'], true); // through the community; being there themselves has its own button

                return;
            }
            if ($on || $bluesky->bridged($user)) {
                $bluesky->set($user, $on);
            }
            if (! $on) {
                $answers->save($user, ['bluesky'], false); // what the community said for them goes too
            }
        } else {
            $answers->save($user, [$network], $on);
        }
    }

    /** @return list<array{key: string, name: string, on: bool, text: string}> */
    private function networks(User $user): array
    {
        $said = app(Answers::class)->of($user);
        $fed = app(Fed::class);
        $rows = [];
        // One they said yes to stays in the list while it isn't connected: they must be able to say no.
        foreach (array_diff(array_keys(Networks::ALL), ['bluesky']) as $n) {
            if (in_array($n, app(Networks::class)->asking(), true) || ($said[$n] ?? false)) {
                $rows[] = ['key' => $n, 'on' => $said[$n] ?? false, 'text' => __('forumwright::networks.as_'.(in_array($n, ['discord', 'telegram'], true) ? $n : 'other'))];
            }
        }
        if ($fed->shares($user)) {
            $rows[] = ['key' => 'bluesky', 'on' => app(Bluesky::class)->bridged($user) || ($said['bluesky'] ?? false), 'text' => __('forumwright::networks.as_bluesky')];
        }
        if ($fed->enabled()) {
            $rows[] = ['key' => 'fediverse', 'on' => $this->fed_share, 'text' => __('forumwright::networks.as_fediverse', ['handle' => "\u{2066}".$fed->handleOf($user)."\u{2069}"])];
        }

        return array_map(fn (array $r) => $r + ['name' => Networks::name($r['key'])], $rows);
    }

    public function removeBanner(Banners $banners): void
    {
        abort_unless($this->user()->can('profile.edit'), 403);
        $banners->remove($this->user());
        $this->banner = null;
        $this->banner_focus = 50;
    }

    public function removeAvatar(Avatars $avatars): void
    {
        abort_unless($this->user()->can('profile.edit'), 403);
        $avatars->remove($this->user());
    }

    public function render(): View
    {
        return view('forumwright::livewire.profile-settings', ['user' => $user = $this->user(), 'networks' => $this->networks($user), 'elsewhere' => app(Fed::class)->shares($user) ? app(SentNotes::class)->count($user) : 0]);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
