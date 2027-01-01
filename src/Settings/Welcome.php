<?php

namespace Forumwright\Settings;

use Forumwright\Http\Controllers\HomeController;
use Forumwright\Models\User;
use Illuminate\Support\HtmlString;

/**
 * The words of the banner on the front page: a headline for members, one for visitors, and the line under them, which is the site's
 * tagline. Whatever the owner left empty says Forumwright's own words, and those are what the fields show in gray.
 */
final class Welcome
{
    /** @var array<string, string> the field and its setting */
    public const FIELDS = ['members' => 'site.welcome_members', 'visitors' => 'site.welcome_visitors', 'line' => 'site.tagline'];

    /** @var array<string, int> */
    public const LONGEST = ['members' => 80, 'visitors' => 80, 'line' => 160];

    /** Visitors have no name, so their headline can't ask for one. */
    public const NAME = '/:name\b/';

    public function __construct(private readonly Settings $settings) {}

    public function own(string $field): string
    {
        return trim((string) $this->settings->get(self::FIELDS[$field], ''));
    }

    /** What stands there while nobody typed anything. The activity feed and the discussions greet differently. */
    public function ours(string $field, bool $member = true, ?bool $feed = null): string
    {
        $feed ??= HomeController::front($this->settings) === 'feed';

        return match (true) {
            $field === 'members' => __('forumwright::ui.home_welcome_back'),
            $field === 'visitors' => __($feed ? 'forumwright::ui.home_guest_title' : 'forumwright::discussions.title'),
            $feed => __($member ? 'forumwright::ui.home_member_help' : 'forumwright::ui.home_guest_help', ['site' => $this->site()]),
            default => __('forumwright::discussions.help', ['site' => $this->site()]),
        };
    }

    /** The name reads in its own direction. */
    public function headline(?User $viewer, bool $feed): HtmlString
    {
        $field = $viewer === null ? 'visitors' : 'members';
        $words = e($this->own($field) ?: $this->ours($field, $viewer !== null, $feed));

        return new HtmlString($viewer === null ? $words : str_replace(':name', '<bdi>'.e($viewer->display_name).'</bdi>', $words));
    }

    public function line(bool $member, bool $feed): string
    {
        return $this->own('line') ?: $this->ours('line', $member, $feed);
    }

    /** @param array<string, mixed> $words */
    public function save(array $words): void
    {
        foreach (self::FIELDS as $field => $setting) {
            if (array_key_exists($field, $words)) {
                $this->settings->set($setting, trim((string) preg_replace('/\s+/u', ' ', (string) $words[$field])));
            }
        }
    }

    private function site(): string
    {
        return (string) $this->settings->get('site.name', config('app.name'));
    }
}
