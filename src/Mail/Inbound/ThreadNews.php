<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Mail\AboutTheCommunity;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\Frame;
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
final class ThreadNews extends Mailable implements AboutTheCommunity
{
    use Queueable;

    /** @param list<array{name: string, text: string, by?: ?User, card?: array{title: string, name: ?string, host: string, url: string}|null}> $said */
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

    public function content(): Content
    {
        $one = count($this->said) === 1 && $this->more === 0 ? $this->said[0] : null;
        $title = $this->post->title ?: (string) __('forumwright::inbound.a_post_in', ['site' => self::site()]);
        $frame = Frame::people()->tag((string) trans_choice('forumwright::mail.tag_replies', count($this->said) + $this->more))
            ->heading($title)->preview(Str::limit($this->said[0]['text'], 120));
        if ($one !== null) {
            $frame->who($one['by'] ?? null, $one['name'], (string) __('forumwright::mail.replied'))->quote($one['text'])->card($one['card'] ?? null);
        }
        foreach ($one === null ? $this->said : [] as $said) {
            $frame->person($said['by'] ?? null, $said['name'])->quote($said['text'])->card($said['card'] ?? null);
        }
        if ($this->more > 0) {
            $frame->small((string) trans_choice('forumwright::inbound.more', $this->more, ['count' => $this->more]));
        }

        // The line our own replies are found by: see ReplyText.
        return $frame->button((string) __('forumwright::mail.read_and_answer'), $this->url)->small((string) __('forumwright::inbound.marker'))
            ->why((string) __('forumwright::mail.why_answered'))
            ->link((string) __('forumwright::mail.change'), route('forumwright.settings.notifications'))
            ->link((string) __('forumwright::mail.stop_all'), NotificationDigest::unsubscribeUrl($this->recipient))->content();
    }

    private static function site(): string
    {
        return (string) app(Settings::class)->get('site.name', config('app.name'));
    }
}
