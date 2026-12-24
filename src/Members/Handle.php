<?php

namespace Forumwright\Members;

use Forumwright\Models\User;
use Illuminate\Validation\Rule;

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
            // An erased member's: the same words as for one in use, so it doesn't say that somebody left.
            static function (string $attribute, mixed $value, \Closure $fail) use ($ignoreUserId) {
                if (RetiredHandles::has((string) $value) && ! ($ignoreUserId !== null && User::query()->whereKey($ignoreUserId)->where('handle', self::normalize((string) $value))->exists())) {
                    $fail('validation.unique')->translate();
                }
            },
            Rule::unique('users', 'handle')->ignore($ignoreUserId),
        ];
    }
}
