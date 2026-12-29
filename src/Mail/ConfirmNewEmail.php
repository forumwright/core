<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\SiteAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the new address: open this and it's yours. The link only works for the member who asked, signed in. */
final class ConfirmNewEmail extends Mailable implements AboutYou
{
    use Queueable;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.email_confirm_subject', ['site' => self::site()]));
    }

    public function content(): Content
    {
        $new = (string) $this->recipient->pending_email;
        [$name, $site] = [$this->recipient->display_name, self::site()];

        return Frame::account()->heading((string) __('forumwright::members.email_confirm_title'))
            ->preview((string) __('forumwright::mail.works_hours', ['count' => 24]))
            ->text((string) __('forumwright::members.email_confirm_body', ['name' => $name, 'email' => $new, 'site' => $site]))
            ->button((string) __('forumwright::members.email_confirm_button'), SiteAddress::signed('forumwright.settings.email.confirm', ['id' => $this->recipient->id, 'hash' => sha1($new)], now()->addDay()))
            ->note((string) __('forumwright::mail.not_you'), (string) __('forumwright::mail.confirm_not_you'))->content();
    }

    public static function site(): string
    {
        return (string) app(Settings::class)->get('site.name', config('app.name'));
    }
}
