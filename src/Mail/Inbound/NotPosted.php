<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Mail\NewMessageNotice;
use Forumwright\Mail\WaitsForHost;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/** "We couldn't post your reply", why, and what they wrote, so nothing is lost. Only ever to the member's own address. */
final class NotPosted extends Mailable
{
    use Queueable, WaitsForHost;

    public function __construct(public readonly User $recipient, public readonly string $why, public readonly string $wrote, public readonly ?Post $post) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::inbound.not_posted_subject', ['site' => (string) app(Settings::class)->get('site.name', config('app.name'))]));
    }

    /** Never answered by another machine. */
    public function headers(): Headers
    {
        return new Headers(text: ['Auto-Submitted' => 'auto-replied']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.not-posted', with: [
            'reason' => NewMessageNotice::plain($this->why), 'title' => $this->post?->title === null ? null : NewMessageNotice::plain($this->post->title),
            'url' => $this->post?->url() ?? url('/'), 'typed' => NewMessageNotice::plain(Str::limit(ReplyText::typed($this->wrote, (string) __('forumwright::inbound.marker')), 2000)),
        ]);
    }
}
