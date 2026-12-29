<?php

namespace Forumwright\Mail;

use Forumwright\Forum\TagAccess;
use Forumwright\Models\User;
use Forumwright\Support\SiteAddress;
use Illuminate\Support\Facades\Storage;

/**
 * A member's picture in an email, or their first letter. A mail program opens it without signing in, so it's only there where
 * anyone could see it anyway: in a community a guest can read in. It has one address for everyone, which says nothing about
 * who opens the email. It's signed, so nobody can walk through all members. Nothing is drawn while emails go out. An erased
 * account has no picture anymore, in old emails too.
 *
 * @phpstan-import-type Face from Frame
 */
final class Faces
{
    public const FOLDER = 'mail-faces';

    /** Of a member, when not all of them are read: their name, their picture, and whether visitors can see them. */
    public const COLUMNS = ['id', 'handle', 'display_name', 'avatar_path', 'email_verified_at', 'suspended_at', 'anonymized_at', 'awaiting_approval_at'];

    /** White words read on all of them. */
    private const COLORS = ['#7c3aed', '#0f766e', '#b45309', '#be185d', '#1d4ed8', '#4d7c0f', '#b91c1c', '#0e7490'];

    private ?bool $open = null;

    public function __construct(private readonly TagAccess $tags) {}

    /** @return Face */
    public function of(?User $user, string $name): array
    {
        return [
            'src' => $user !== null && $user->avatar_path !== null && self::shows($user) && $this->open()
                ? SiteAddress::signed('forumwright.mail.face', ['user' => $user->id]) : null,
            'letter' => mb_strtoupper(grapheme_substr(trim($name), 0, 1) ?: '?'),
            'color' => self::COLORS[crc32($name) % count(self::COLORS)],
        ];
    }

    /** Whether somebody who isn't signed in could open their profile. There's no setting of their own for it, but not everybody has one: see ProfileController. */
    public static function shows(User $user): bool
    {
        return $user->anonymized_at === null && $user->email_verified_at !== null && ! $user->isSuspended() && $user->showsTo(null);
    }

    /** Where the small picture of an avatar is kept once somebody has opened it, on the private disk. In no backup: it's made again. */
    public static function kept(string $avatar): string
    {
        return self::FOLDER.'/'.pathinfo($avatar, PATHINFO_FILENAME).'.png';
    }

    /** The avatar is gone, or there's a new one. */
    public static function forget(string $avatar): void
    {
        Storage::disk('local')->delete(self::kept($avatar));
    }

    /** Whether somebody who isn't signed in can read anything here. */
    public function open(): bool
    {
        return $this->open ??= $this->tags->visible(null)->isNotEmpty();
    }
}
