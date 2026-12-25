<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One thing about a member's money or access, in the words the bell uses. */
final class MemberNews extends Mailable
{
    use Queueable;

    public function __construct(public readonly User $recipient, public readonly string $kind, public readonly string $text, public readonly string $url, public readonly ?string $cancel = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::notifications.mail_'.$this->kind, ['site' => (string) app(Settings::class)->get('site.name', config('app.name'))]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.member-news', with: [
            'name' => NewMessageNotice::plain($this->recipient->display_name),
            'news' => NewMessageNotice::plain($this->text),
            'url' => $this->url, 'cancel' => $this->cancel,
        ]);
    }
}
