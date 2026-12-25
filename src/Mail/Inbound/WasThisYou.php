<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Mail\ConfirmNewEmail;
use Forumwright\Mail\NewMessageNotice;
use Forumwright\Mail\WaitsForHost;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/** A reply came from another address: was it them? Or it's theirs, with something in it to look at first. The link opens the page; saying yes takes being signed in. */
final class WasThisYou extends Mailable
{
    use Queueable, WaitsForHost;

    public function __construct(public readonly User $recipient, public readonly ?string $about, public readonly string $sender, public readonly string $wrote, public readonly bool $look = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->look ? 'forumwright::inbound.look_first_subject' : 'forumwright::inbound.was_this_you_subject', ['site' => (string) app(Settings::class)->get('site.name', config('app.name'))]));
    }

    /** Never answered by another machine. */
    public function headers(): Headers
    {
        return new Headers(text: ['Auto-Submitted' => 'auto-replied']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.was-this-you', with: [
            'from' => $this->sender === '' ? (string) __('forumwright::inbound.no_sender') : ConfirmNewEmail::address($this->sender),
            'title' => NewMessageNotice::plain($this->about ?: (string) __('forumwright::inbound.a_post')),
            'typed' => NewMessageNotice::plain(Str::limit(ReplyText::typed($this->wrote, (string) __('forumwright::inbound.marker')), 300)),
            'look' => $this->look, 'url' => route('forumwright.replies.waiting'), 'days' => Receiver::WAIT_DAYS,
        ]);
    }
}
