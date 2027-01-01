<?php

namespace Forumwright\Access;

use Forumwright\Mail\Owed;
use Forumwright\Models\Passkey;
use Forumwright\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * For someone who lost their phone and their recovery codes: the second step goes, and they set it up again. Two ways:
 *
 * - The owner does it for a member. A stolen password is what the second step protects against, so the old password goes with
 *   it, and only whoever reads the member's mailbox can choose a new one.
 * - A file in "storage", for an owner nobody can help. It works once, and the password stays: whoever can put files there
 *   runs the site anyway, and its email may be what's broken.
 */
final class ResetSecondStep
{
    /** Holds the email address of the account. */
    public const FILE = 'reset-two-factor.txt';

    public function __construct(private readonly ConnectionInterface $db, private readonly TwoFactor $two, private readonly AuditLog $audit, private readonly NewPassword $passwords, private readonly Owed $owed) {}

    /** False when there was nothing to reset. */
    public function byOwner(User $owner, User $member): bool
    {
        return $this->reset($member, ['password' => Str::random(60), 'legacy_password' => null, 'pending_email' => null], $owner, [], Owed::TWO_FACTOR.'reset');
    }

    /**
     * Only for someone whose password was right just now. Null: there's no file for them, false: there is, but it can't be
     * deleted, so it would work again and again; then nothing happens.
     */
    public function byFile(User $user, #[\SensitiveParameter] string $password): ?bool
    {
        $file = storage_path(self::FILE);
        if (! is_file($file) || self::address((string) @file_get_contents($file, false, null, 0, 1000)) !== Str::lower($user->email)) {
            return null;
        }
        if (! @unlink($file)) { // two at once: only one of them deletes it
            return is_file($file) ? false : null;
        }

        return $this->reset($user, ['password' => Hash::make($password)], null, ['via' => 'file'], Owed::TWO_FACTOR.'reset_file') ?: null;
    }

    /**
     * A new password through the link in an email, on an account whose address nobody ever confirmed: whoever made the
     * account may not be whoever owns the address, so the second step they set up goes with the old password.
     */
    public function byEmail(User $user): bool
    {
        return ! $user->hasVerifiedEmail() && $this->reset($user, [], null, ['via' => 'email'], null);
    }

    /** As file managers and Notepad save it: with a mark in front, spaces, or a line end. */
    private static function address(string $said): string
    {
        return Str::lower(trim(str_replace(["\xEF\xBB\xBF", "\xFF\xFE", "\0"], '', $said)));
    }

    /**
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $details
     */
    private function reset(User $user, array $new, ?User $by, array $details, ?string $mail): bool
    {
        $done = $this->db->transaction(function () use ($user, $new, $by, $details): ?User {
            $row = User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($row === null || ! $this->two->on($row)) {
                return null;
            }
            $row->forceFill($new + ['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null, 'remember_token' => Str::random(60)])->save();
            Passkey::query()->where('user_id', $row->id)->delete();
            $this->audit->record($by, 'user.authenticator_reset', 'user', $row->id, $details);

            return $row;
        });
        if ($done === null) {
            return false;
        }
        $user->setRawAttributes($done->getAttributes(), true);
        $user->unsetRelations();
        $this->passwords->signOutOthers($user);
        try {
            $this->owed->forget($user, Owed::RESET);
            $mail === null ?: $this->owed->send($user, $mail); // none: the email about the new password says enough
        } catch (Throwable $e) {
            report($e); // it's done: an email that can't leave mustn't hide that
        }

        return true;
    }
}
