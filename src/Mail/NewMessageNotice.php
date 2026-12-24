<?php

namespace Forumwright\Mail;

use Forumwright\Models\Message;
use Forumwright\Models\Participant;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\SiteAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/**
 * "Maya sent you a message". A request (someone the member doesn't follow) never carries the text, so a
 * spammer can't use our mail to deliver their pitch. Every notice has one-click unsubscribe (RFC 8058).
 */
final class NewMessageNotice extends Mailable
{
    use Queueable;

    public function __construct(public readonly User $recipient, public readonly Participant $participant, public readonly Message $message) {}

    public function envelope(): Envelope
    {
        $site = (string) app(Settings::class)->get('site.name', config('app.name'));
        $from = $this->message->author->display_name ?? __('forumwright::members.deleted_member');
        $key = $this->participant->state === Participant::REQUEST ? 'mail_subject_request' : ($this->participant->conversation?->is_group ? 'mail_subject_group' : 'mail_subject');

        return new Envelope(subject: __('forumwright::messages.'.$key, ['name' => $from, 'site' => $site]));
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.self::unsubscribeUrl($this->recipient).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            Delivery::HEADER => 'messages',
        ]);
    }

    public function content(): Content
    {
        $isRequest = $this->participant->state === Participant::REQUEST;

        // Everything a member wrote is escaped for Markdown too: otherwise "![](https://tracker)" in a message
        // becomes a tracking image in the recipient's inbox, and "[click](https://phish)" a link.
        return new Content(markdown: 'forumwright::mail.new-message', with: [
            'site' => self::plain((string) app(Settings::class)->get('site.name', config('app.name'))),
            'from' => self::plain($this->message->author->display_name ?? __('forumwright::members.deleted_member')),
            'isRequest' => $isRequest,
            'group' => $this->participant->conversation?->is_group ? self::plain((string) $this->participant->conversation->title) : null,
            'excerpt' => $isRequest || $this->message->body === '' ? null : self::plain(Str::limit(preg_replace('/\s+/u', ' ', $this->message->body) ?? '', 200)),
            'hasPicture' => $this->message->attachment_path !== null,
            'url' => route('forumwright.messages.show', $this->participant->conversation_id),
            'unsubscribe' => self::unsubscribeUrl($this->recipient),
            'settings' => route('forumwright.settings.profile'),
        ]);
    }

    /** Markdown punctuation backslash-escaped, so member text stays text in the email. */
    public static function plain(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/u', '\\\\$1', $text);
    }

    /** Signed, never expires; only turns message emails off. */
    public static function unsubscribeUrl(User $user): string
    {
        return SiteAddress::signed('forumwright.unsubscribe.messages', ['user' => $user->id]);
    }
}
