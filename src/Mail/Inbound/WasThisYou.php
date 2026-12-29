<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Mail\AboutYou;
use Forumwright\Mail\Frame;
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
final class WasThisYou extends Mailable implements AboutYou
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
        $about = ['title' => $this->about ?: (string) __('forumwright::inbound.a_post'), 'sender' => $this->sender === '' ? (string) __('forumwright::inbound.no_sender') : $this->sender];
        $say = fn (string $part): string => (string) __('forumwright::inbound.'.($this->look ? 'look_first_' : 'was_this_you_').$part, $about);

        return Frame::check()->heading($say('title'))->preview((string) __('forumwright::mail.nobody_sees_it'))->why((string) __('forumwright::mail.why_your_name'))
            ->text($say('body'))
            ->quote(Str::limit(ReplyText::typed($this->wrote, (string) __('forumwright::inbound.marker')), 300))
            ->button((string) __('forumwright::inbound.was_this_you_open'), route('forumwright.replies.waiting'))
            ->small((string) __('forumwright::inbound.was_this_you_after', ['days' => Receiver::WAIT_DAYS]))->content();
    }
}
