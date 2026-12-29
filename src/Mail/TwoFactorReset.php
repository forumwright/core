<?php

namespace Forumwright\Mail;

use Carbon\CarbonInterface;
use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Their second step was reset: by the owner (then the old password is gone too, and here's the link for a new one), or with the file. */
final class TwoFactorReset extends Mailable implements AboutYou
{
    use Queueable;

    public function __construct(public readonly User $recipient, public readonly CarbonInterface $at, public readonly ?string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::two_factor.mail_reset_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        $at = app(Zones::class)->local($this->at, $this->recipient);
        $minutes = (int) config('auth.passwords.users.expire', 60);
        $frame = Frame::account()->heading((string) __('forumwright::two_factor.mail_reset_title'))->preview((string) __('forumwright::mail.not_you_look'))
            ->text((string) __('forumwright::two_factor.mail_reset_'.($this->url === null ? 'file' : 'body'), ['name' => $this->recipient->display_name, 'site' => ConfirmNewEmail::site(), 'when' => $at->isoFormat('LLL').' ('.Zones::city($at->getTimezone()->getName()).')']));
        if ($this->url === null) {
            return $frame->note((string) __('forumwright::mail.not_you'), (string) __('forumwright::two_factor.mail_reset_file_not_you'))->content();
        }

        return $frame->button((string) __('forumwright::two_factor.mail_reset_button'), $this->url)
            ->small((string) trans_choice('forumwright::two_factor.mail_reset_link', $minutes, ['count' => $minutes]))
            ->note((string) __('forumwright::mail.not_you'), (string) __('forumwright::two_factor.mail_reset_not_you'))->content();
    }
}
