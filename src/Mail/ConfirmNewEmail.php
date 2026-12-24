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
final class ConfirmNewEmail extends Mailable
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

        return new Content(markdown: 'forumwright::mail.confirm-email', with: [
            'name' => NewMessageNotice::plain($this->recipient->display_name), 'site' => NewMessageNotice::plain(self::site()), 'email' => self::address($new),
            'url' => SiteAddress::signed('forumwright.settings.email.confirm', ['id' => $this->recipient->id, 'hash' => sha1($new)], now()->addDay()),
        ]);
    }

    /** An address as written: only what Markdown would really act on is escaped, so the plain-text email shows it right. */
    public static function address(string $email): string
    {
        return (string) preg_replace('/([\\\\`*\[\]<>|~])/', '\\\\$1', $email);
    }

    public static function site(): string
    {
        return (string) app(Settings::class)->get('site.name', config('app.name'));
    }
}
