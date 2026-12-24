<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Your community has moved here": a link to set a password (passwords can't move between platforms). */
final class ImportInvite extends Mailable
{
    use Queueable;

    public function __construct(public readonly User $recipient, public readonly string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.invite_mail_subject', ['site' => $this->site()]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.import-invite', with: [
            'name' => NewMessageNotice::plain($this->recipient->display_name), 'site' => $this->site(), 'url' => $this->url,
            'handle' => $this->recipient->handle, 'email' => $this->recipient->email,
        ]);
    }

    private function site(): string
    {
        return NewMessageNotice::plain((string) app(Settings::class)->get('site.name', config('app.name')));
    }
}
