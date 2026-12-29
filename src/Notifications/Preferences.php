<?php

namespace Forumwright\Notifications;

use Forumwright\Groups\GroupNews;
use Forumwright\Groups\Invites;
use Forumwright\Helper\Owners;
use Forumwright\Knowledge\Sources;
use Forumwright\Models\User;
use Forumwright\Support\Pro;
use LogicException;

/**
 * What each member wants to hear about, and where: every type of notification on its own, on the site, by
 * email and (Forumwright Pro) as a push to their devices, plus when emails go out (right away, a daily or weekly digest, or never). Missing choices are the
 * defaults below, so a new type added later starts sensibly for everyone.
 */
final class Preferences
{
    /** The types in the order the settings page lists them. */
    public const TYPES = ['reply', 'reply_to_reply', 'mention', 'best_answer', 'vote', 'reaction', 'follow', 'connect_request', 'connect_accept', Invites::KIND, GroupNews::KIND];

    /** Types that exist only with a part of Pro: type => its feature. */
    private const PRO_TYPES = ['missed_call' => 'calls'];

    /** Their money or their access changed, someone may be writing as them or added a passkey, or they've been given a group to look after, an article they look after needs them, or the AI helper does: always shown, no switch. */
    private const ALWAYS = ['mail_waiting', 'group_owner', 'group_payment', 'course', 'gift', 'passkey_added', Sources::NOTICE, ...Owners::KINDS];

    public const TIMING = ['instant', 'daily', 'weekly', 'off'];

    /** Everything on, except upvote and reaction emails (they'd be noise). */
    private const DEFAULTS = ['site' => true, 'email' => true];

    private const DEFAULT_OFF_EMAIL = ['vote', 'reaction'];

    /** @return list<string> the types this site has, in the order the settings page lists them: core's own, Pro's, then those of extensions that are on */
    public static function types(): array
    {
        $pro = app(Pro::class);

        return [...self::TYPES, ...array_keys(array_filter(self::PRO_TYPES, fn (string $feature) => $pro->has($feature))), ...array_keys(app(Kinds::class)->all())];
    }

    /** @return list<string> every kind there is now, Pro's without Pro as well */
    public static function known(): array
    {
        return [...self::TYPES, ...array_keys(self::PRO_TYPES), ...array_keys(app(Kinds::class)->all()), ...self::ALWAYS];
    }

    /** @return array<string, array{site: bool, email: bool, push: bool}> */
    public static function for(User $user): array
    {
        $saved = is_array($user->notify_prefs) ? $user->notify_prefs : [];
        $out = [];
        $added = app(Kinds::class)->all();
        foreach (self::types() as $type) {
            $default = ['site' => self::DEFAULTS['site'], 'email' => $added[$type]['email'] ?? ! in_array($type, self::DEFAULT_OFF_EMAIL, true)];
            $out[$type] = [
                'site' => (bool) ($saved[$type]['site'] ?? $default['site']),
                'email' => (bool) ($saved[$type]['email'] ?? $default['email']),
                'push' => (bool) ($saved[$type]['push'] ?? $added[$type]['push'] ?? $default['email']),
            ];
        }

        return $out;
    }

    /** @return list<string> the types shown on the site (the bell and the page) */
    public static function onSite(User $user): array
    {
        return [...array_keys(array_filter(self::for($user), fn ($p) => $p['site'])), ...self::ALWAYS];
    }

    /** One that isn't in the lists above would be saved and never shown to anyone: while developing that stops here, a live site only notes it. */
    public static function mustKnow(string $kind): void
    {
        if (in_array($kind, self::known(), true)) {
            return;
        }
        $e = new LogicException("Nobody would see a notification of the kind \"$kind\": add it to Preferences::TYPES or ALWAYS, and give it a sign in Badge and its words. An extension adds its own with (new Extend\\Notification)->kind().");
        if (app()->environment('local', 'testing')) {
            throw $e;
        }
        report($e);
    }

    /** @return list<string> the types that go out by email */
    public static function byEmail(User $user): array
    {
        return $user->notify_digest === 'off' ? [] : [...array_keys(array_filter(self::for($user), fn ($p) => $p['email'])), 'group_owner'];
    }

    /** Whether a new one of this type waits for an email. Not for someone who gets none anyway: it would wait for good. */
    public static function waitsForEmail(User $user, string $type): bool
    {
        return in_array($type, self::byEmail($user), true) && $user->email_verified_at !== null && $user->email_problem === null;
    }

    /** Whether this type goes to their devices as a push (Forumwright Pro, on devices they turned it on for). */
    public static function byPush(User $user, string $type): bool
    {
        return in_array($type, ['group_owner', 'group_payment', 'course', 'gift'], true) || (self::for($user)[$type]['push'] ?? false);
    }

    /** Whether to keep a notification of this type at all (it's shown, emailed, pushed, or all three). */
    public static function wants(User $user, string $type): bool
    {
        $p = self::for($user)[$type] ?? null;

        return $p !== null && ($p['site'] || $p['push'] || ($p['email'] && $user->notify_digest !== 'off'));
    }
}
