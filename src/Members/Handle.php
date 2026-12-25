<?php

namespace Forumwright\Members;

use Forumwright\Models\User;
use Illuminate\Support\Str;

/**
 * The @handle rules: 3–30 of a-z 0-9 _, not starting with _, stored lowercase. Mastodon and WebFinger
 * accept exactly this set, so a handle never has to change when federation arrives. Reserved names cover
 * today's routes and the ones federation, groups and the admin will need.
 */
final class Handle
{
    public const PATTERN = '/^[a-z0-9][a-z0-9_]{2,29}$/';

    private const RESERVED = [
        'about', 'abuse', 'account', 'accounts', 'activitypub', 'admin', 'administrator', 'api', 'app', 'apps',
        'assets', 'auth', 'billing', 'blog', 'bot', 'build', 'community', 'contact', 'dashboard', 'dev', 'discover',
        'docs', 'explore', 'feed', 'feeds', 'filament', 'follow', 'followers', 'following', 'forgot', 'forum',
        'forums', 'forumwright', 'g', 'group', 'groups', 'help', 'home', 'inbox', 'install', 'legal', 'livewire',
        'login', 'logout', 'mail', 'me', 'members', 'mod', 'moderator', 'moderators', 'new', 'nodeinfo', 'notifications',
        'null', 'oauth', 'outbox', 'owner', 'password', 'post', 'posts', 'privacy', 'register', 'reset', 'root',
        'rss', 'safe_mode', 'search', 'security', 'settings', 'signin', 'signup', 'staff', 'static', 'status',
        'storage', 'support', 'system', 't', 'terms', 'thread', 'threads', 'u', 'undefined', 'update', 'updates',
        'upload', 'uploads', 'user', 'users', 'verify', 'webfinger', 'well_known', 'www',
    ];

    public static function normalize(string $handle): string
    {
        return strtolower(trim(ltrim(trim($handle), '@')));
    }

    public static function isReserved(string $handle): bool
    {
        $handle = self::normalize($handle);

        // deleted_<id> is what anonymised members become.
        return in_array($handle, self::RESERVED, true) || str_starts_with($handle, 'deleted_');
    }

    /**
     * Up to two handles like this one that nobody has. Asked only when the one they picked is taken.
     *
     * @return list<string>
     */
    public static function free(string $handle, string $name = ''): array
    {
        $base = substr(self::normalize($handle), 0, 26);
        $words = preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($name)), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $ideas = [implode('_', $words), implode('', $words), $base.'_'.random_int(2, 9), $base.random_int(10, 99), $base.random_int(100, 999)];
        $ideas = array_values(array_unique(array_filter($ideas, fn (string $idea): bool => $idea !== $handle && preg_match(self::PATTERN, $idea) === 1 && ! self::isReserved($idea))));
        $taken = User::query()->whereIn('handle', $ideas)->pluck('handle')->all();

        return array_slice(array_values(array_filter($ideas, fn (string $idea): bool => ! in_array($idea, $taken, true) && ! RetiredHandles::has($idea))), 0, 2);
    }

    /**
     * Validation rules for a new handle (Laravel rule list).
     *
     * @return list<mixed>
     */
    public static function rules(?int $ignoreUserId = null): array
    {
        return [
            'required', 'string', 'regex:'.self::PATTERN,
            static function (string $attribute, mixed $value, \Closure $fail) {
                if (self::isReserved((string) $value)) {
                    $fail(__('forumwright::members.handle_reserved'));
                }
            },
            // In use, or an erased member's: the same words for both, so it doesn't say that somebody left.
            static function (string $attribute, mixed $value, \Closure $fail) use ($ignoreUserId) {
                $has = User::query()->where('handle', self::normalize((string) $value))->value('id');
                if ($has !== null ? (int) $has !== $ignoreUserId : RetiredHandles::has((string) $value)) {
                    $fail(__('forumwright::members.handle_taken'));
                }
            },
        ];
    }
}
