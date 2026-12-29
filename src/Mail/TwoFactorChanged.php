<?php

namespace Forumwright\Mail;

use Carbon\CarbonInterface;
use Forumwright\Access\TwoFactor;
use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** After every change to someone's two-factor sign-in: what, when, and what to do if it wasn't them. Never a code or a key. */
final class TwoFactorChanged extends Mailable implements AboutYou
{
    use Queueable;

    /** @param string $what one of TwoFactor's actions */
    public function __construct(public readonly User $recipient, public readonly string $what, public readonly CarbonInterface $at, public readonly ?string $passkey = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::two_factor.mail_'.$this->what.'_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        $site = ConfirmNewEmail::site();
        $at = app(Zones::class)->local($this->at, $this->recipient); // with the place: we may not know where they are
        $body = 'mail_'.$this->what.(in_array($this->what, [TwoFactor::PASSKEY, TwoFactor::PASSKEY_OFF], true) && $this->passkey === null ? '_late' : '_body');

        return Frame::account()->heading((string) __('forumwright::two_factor.mail_'.$this->what.'_title'))
            ->preview((string) __('forumwright::mail.not_you_look'))
            ->text((string) __('forumwright::two_factor.'.$body, ['name' => $this->recipient->display_name, 'site' => $site, 'passkey' => (string) $this->passkey, 'when' => $at->isoFormat('LLL').' ('.Zones::city($at->getTimezone()->getName()).')']))
            ->text((string) __('forumwright::two_factor.mail_not_you'))
            ->button((string) __('forumwright::members.password_changed_button'), route('password.request'))
            ->small((string) __('forumwright::members.password_changed_tell', ['site' => $site]))->content();
    }
}
