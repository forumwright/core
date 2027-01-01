<?php

namespace Forumwright\Access;

use Forumwright\Models\User;

/**
 * What somebody reads who may not do something. A new member can't send messages, post links or add pictures at first, and
 * that opens by itself: so they're told when, instead of only that "their roles don't allow it".
 */
final class NotYet
{
    /** Permission => its sentence for new members (access.not_yet.…), and the one for whom it won't open by itself. */
    private const SAYS = [
        'message.send' => ['messages', 'messages.not_allowed'],
        'post.links' => ['links', 'messages.no_links'],
        'upload.create' => ['pictures', 'messages.no_pictures'],
        'member.connect' => ['connections', 'connections.not_allowed'],
        'group.create' => ['groups', 'groups.cannot_create'],
    ];

    public function __construct(private readonly AccessResolver $access, private readonly TrustLevels $trust) {}

    /** Whether trust level 1 brings it, and they get there without anybody's help. */
    public function opensByItself(User $user, string $permission, ?HasPermissionScope $place = null): bool
    {
        return $user->trust_level === 0 && ! $user->trust_locked && $user->awaiting_approval_at === null && $user->isFromHere()
            && $this->access->can((clone $user)->forceFill(['trust_level' => 1]), $permission, $place);
    }

    /** Them as they'll be when it has opened by itself; anybody else as they are. */
    public function soon(User $user, string $permission): User
    {
        return $this->opensByItself($user, $permission) ? (clone $user)->forceFill(['trust_level' => 1]) : $user;
    }

    /** Why they can't, in words. */
    public function say(User $user, string $permission, ?HasPermissionScope $place = null): string
    {
        [$soon, $never] = self::SAYS[$permission];
        if (! $this->opensByItself($user, $permission, $place)) {
            return __('forumwright::'.$never);
        }
        if (! $user->hasVerifiedEmail()) {
            return __('forumwright::access.not_yet.'.$soon).' '.__('forumwright::access.not_yet.confirm');
        }
        $hours = $this->trust->hoursToLevelOne($user);

        return __('forumwright::access.not_yet.'.$soon).' '.($hours > 48
            ? trans_choice('forumwright::access.not_yet.days', $days = (int) ceil($hours / 24), ['count' => $days])
            : trans_choice('forumwright::access.not_yet.hours', $hours, ['count' => $hours]));
    }
}
