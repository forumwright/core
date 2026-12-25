<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\SiteAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * The daily or weekly digest: what's new in a member's notifications, as plain lines that link to the place.
 * Member-written words (names, titles) are escaped for Markdown, and every digest has one-click unsubscribe.
 */
final class NotificationDigest extends Mailable
{
    use Queueable;

    /** @param list<array{text: string, url: string}> $lines */
    public function __construct(public readonly User $recipient, public readonly array $lines, public readonly int $total) {}

    public function envelope(): Envelope
    {
        $site = (string) app(Settings::class)->get('site.name', config('app.name'));

        // One thing, sent right away: the subject is the thing itself ("Aiko replied to …").
        $subject = $this->total === 1 && count($this->lines) === 1 ? $this->lines[0]['text']
            : trans_choice('forumwright::notifications.digest_subject', $this->total, ['count' => $this->total, 'site' => $site]);

        return new Envelope(subject: $subject);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.self::unsubscribeUrl($this->recipient).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            Delivery::HEADER => $this->recipient->notify_digest === 'instant' ? 'replies' : 'digest',
        ]);
    }

    /** Public properties win over what's passed here, so the escaped lines go by another name. */
    public function content(): Content
    {
        $site = (string) app(Settings::class)->get('site.name', config('app.name'));

        return new Content(markdown: 'forumwright::mail.notification-digest', with: [
            'intro' => __('forumwright::notifications.digest_intro', ['site' => NewMessageNotice::plain($site)]),
            'rows' => array_map(fn ($l) => ['text' => NewMessageNotice::plain($l['text']), 'url' => $l['url']], $this->lines),
            'more' => max(0, $this->total - count($this->lines)),
            'url' => route('forumwright.notifications'),
            'unsubscribe' => self::unsubscribeUrl($this->recipient),
            'why' => __('forumwright::notifications.digest_why', ['how' => mb_strtolower(__('forumwright::notifications.digest_'.$this->recipient->notify_digest))]),
        ]);
    }

    /** Signed, never expires; only turns the digest off. */
    public static function unsubscribeUrl(User $user): string
    {
        return SiteAddress::signed('forumwright.notifications.stop', ['user' => $user->id]);
    }
}
