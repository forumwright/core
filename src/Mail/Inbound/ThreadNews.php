<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Mail\Delivery;
use Forumwright\Mail\NewMessageNotice;
use Forumwright\Mail\NotificationDigest;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/** What was said in one discussion, in an email the member can simply answer. */
final class ThreadNews extends Mailable
{
    use Queueable;

    /** @param list<array{name: string, text: string}> $said */
    public function __construct(public readonly User $recipient, public readonly Post $post, public readonly array $said, public readonly int $more, public readonly string $url, public readonly string $replyAddress) {}

    public function envelope(): Envelope
    {
        // The same subject every time, so mail apps keep a discussion together.
        $title = $this->post->title ?: (string) __('forumwright::inbound.a_post_in', ['site' => self::site()]);
        $via = (string) __('forumwright::inbound.via', ['name' => count($this->said) === 1 ? $this->said[0]['name'] : (string) __('forumwright::inbound.several'), 'site' => self::site()]);

        return new Envelope(replyTo: [new Address($this->replyAddress, str_replace(["\r", "\n"], ' ', $via))], subject: 'Re: '.str_replace(["\r", "\n"], ' ', $title));
    }

    public function headers(): Headers
    {
        return new Headers(references: ['discussion-'.$this->post->id.'@'.Str::afterLast($this->replyAddress, '@')], text: ['Auto-Submitted' => 'auto-generated',
            'List-Unsubscribe' => '<'.NotificationDigest::unsubscribeUrl($this->recipient).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            Delivery::HEADER => 'replies',
        ]);
    }

    /** Public properties win over what's passed here, so the escaped text goes by another name. */
    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.thread-news', with: [
            'site' => NewMessageNotice::plain(self::site()),
            'lines' => array_map(fn (array $s) => ['name' => NewMessageNotice::plain($s['name']), 'text' => NewMessageNotice::plain($s['text'])], $this->said),
            'unsubscribe' => NotificationDigest::unsubscribeUrl($this->recipient),
        ]);
    }

    private static function site(): string
    {
        return (string) app(Settings::class)->get('site.name', config('app.name'));
    }
}
