<?php

namespace Forumwright\View;

use Forumwright\Activity\Sidebar;
use Forumwright\Door\Door;
use Forumwright\Errors\ErrorPage;
use Forumwright\Members\Avatars;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Illuminate\Support\Facades\Storage;

/**
 * What stands beside the form where people sign in or join: the community, as a house in its color, its own picture or only
 * the color, and who's there. Only what the front page shows any visitor, and nothing of it when the community is closed.
 */
final class Beside
{
    public const LOOKS = ['house', 'picture', 'color'];

    public function __construct(private readonly Settings $settings, private readonly Theme $theme, private readonly Sidebar $sidebar) {}

    public function look(): string
    {
        $look = $this->settings->get('door.look', 'house');

        return match (true) {
            $look === 'picture' && $this->picture() !== null => 'picture',
            $look === 'color' => 'color',
            default => 'house',
        };
    }

    public function picture(): ?string
    {
        $path = $this->settings->get('door.picture');

        return is_string($path) && $path !== '' ? Storage::disk('public')->url($path) : null;
    }

    /** Whether a visitor may see something from inside at all: the same question the error pages ask. */
    public function open(): bool
    {
        return ErrorPage::$mayLookInside === null || (ErrorPage::$mayLookInside)(null);
    }

    /**
     * How many members there are, who's the newest, and up to five faces. Null when the owner doesn't want it here or on the
     * front page ("Newest members"), when the community is closed, and while nobody has joined yet.
     *
     * @return array{members: int, newest: string, faces: list<string>}|null
     */
    public function who(): ?array
    {
        if (! $this->open() || ! $this->settings->get('door.who', true) || ! $this->sidebar->shows('newest')) {
            return null;
        }
        ['people' => $newest, 'members' => $members] = $this->sidebar->door();
        if ($newest->isEmpty()) {
            return null;
        }

        return [
            'members' => $members,
            'newest' => (string) $newest->first()->display_name,
            'faces' => array_values($newest->map(fn (User $u): string => $u->avatarUrl() ?? Avatars::letters($u))->all()),
        ];
    }

    /** @param list<string> $faces */
    public function drawing(array $faces, bool $shut): string
    {
        $logo = $this->theme->values()['icon'] !== null ? $this->theme->icon(180) : mb_strtoupper(mb_substr(trim($this->name()), 0, 1));
        $color = $this->theme->palette()['light']['accent'];

        return $this->open() ? House::draw($shut ? 'shut' : 'open', $color, $logo, $faces) : House::door(app(Door::class)->waiting() ? 'soon' : 'members', $color, (string) __(app(Door::class)->waiting() ? 'forumwright::door.sign_soon' : 'forumwright::auth.members_only'));
    }

    public function name(): string
    {
        return (string) $this->settings->get('site.name', config('app.name'));
    }

    public function line(): string
    {
        return trim((string) $this->settings->get('site.tagline', ''));
    }
}
