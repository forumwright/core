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
final class NewMessageNotice extends Mailable implements AboutTheCommunity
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
        $from = $this->message->author;
        $name = $from->display_name ?? (string) __('forumwright::members.deleted_member');
        $group = $this->participant->conversation?->is_group ? ((string) $this->participant->conversation->title ?: (string) __('forumwright::messages.mail_a_group')) : null;
        $words = $isRequest ? '' : trim(Str::limit(preg_replace('/\s+/u', ' ', $this->message->body) ?? '', 200));
        $frame = Frame::people()->tag((string) __($isRequest ? 'forumwright::mail.tag_request' : 'forumwright::mail.tag_private'))
            ->who($isRequest ? null : $from, $name, (string) ($isRequest ? __('forumwright::mail.wants_to_message') : ($group === null ? __('forumwright::mail.sent_a_message') : __('forumwright::mail.wrote_in', ['group' => $group]))))
            ->why((string) __('forumwright::mail.why_messages'))
            ->link((string) __('forumwright::mail.change'), route('forumwright.settings.profile'))
            ->link((string) __('forumwright::messages.mail_unsubscribe'), self::unsubscribeUrl($this->recipient));
        if ($isRequest) { // not a word of it, no hint that there is one, and no picture of a stranger's either
            $frame->text((string) __('forumwright::messages.mail_request_body', ['site' => (string) app(Settings::class)->get('site.name', config('app.name'))]));
        } elseif ($words !== '') {
            $frame->quote($words)->preview($words);
        } elseif ($this->message->attachment_path !== null) {
            $frame->text((string) __('forumwright::messages.mail_picture'));
        }

        return $frame->button((string) __($isRequest ? 'forumwright::messages.mail_see_request' : 'forumwright::messages.mail_reply'), route('forumwright.messages.show', $this->participant->conversation_id))
            ->small((string) __('forumwright::messages.mail_once'))->content();
    }

    /**
     * Markdown punctuation backslash-escaped, so member text stays text in the email. Not < and >: {{ }} in the view makes
     * those &lt; and &gt;, which is text already, and with a backslash in front the reader would see the code itself.
     */
    public static function plain(string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~])/u', '\\\\$1', $text);
    }

    /** Signed, never expires; only turns message emails off. */
    public static function unsubscribeUrl(User $user): string
    {
        return SiteAddress::signed('forumwright.unsubscribe.messages', ['user' => $user->id]);
    }
}
