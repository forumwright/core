<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Illuminate\Notifications\Messages\MailMessage;

/** The two emails Laravel itself sends, a new account's first and a forgotten password's, in our words and our look. */
final class AccountMail
{
    public static function confirm(User $user, string $url): MailMessage
    {
        $site = ConfirmNewEmail::site();

        return self::message((string) __('forumwright::mail.verify_subject', ['site' => $site]), Frame::account()->heading((string) __('forumwright::mail.verify_title', ['site' => $site]))
            ->text((string) __('forumwright::mail.verify_body', ['name' => $user->display_name]))
            ->button((string) __('forumwright::mail.verify_button'), $url), (int) config('auth.verification.expire', 60), 'forumwright::mail.verify_not_you');
    }

    public static function password(User $user, string $url): MailMessage
    {
        $site = ConfirmNewEmail::site();

        return self::message((string) __('forumwright::mail.password_subject', ['site' => $site]), Frame::account()->heading((string) __('forumwright::mail.password_title'))
            ->text((string) __('forumwright::mail.password_body', ['name' => $user->display_name, 'site' => $site]))
            ->button((string) __('forumwright::mail.password_title'), $url), (int) config('auth.passwords.users.expire', 60), 'forumwright::mail.password_not_you');
    }

    private static function message(string $subject, Frame $frame, int $minutes, string $notYou): MailMessage
    {
        $works = (string) __('forumwright::mail.works_minutes', ['count' => $minutes]);
        $frame->small($works)->preview($works)->note((string) __('forumwright::mail.not_you'), (string) __($notYou));

        return (new MailMessage)->subject($subject)->view(['forumwright::mail.frame', 'forumwright::mail.frame-text'], ['frame' => $frame]);
    }
}
