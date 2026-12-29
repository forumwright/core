<?php

namespace Forumwright\Mail;

use Forumwright\Door\Opening;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The opening day. With a link: they moved here with an import, and pick their first password. Sent once. */
final class WeAreOpen extends Mailable implements AboutTheCommunity
{
    use Queueable;

    public function __construct(public readonly User $recipient, public readonly ?string $url = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __($this->url === null ? 'forumwright::door.mail_open_subject' : 'forumwright::door.mail_new_subject', ['site' => $this->site()]));
    }

    public function content(): Content
    {
        $say = fn (string $key, array $with = []): string => (string) __('forumwright::door.'.$key, $with + ['site' => $this->site(), 'name' => $this->recipient->display_name, 'handle' => '@'.$this->recipient->handle, 'days' => Opening::DAYS]);
        $frame = Frame::people()->air()->heading($say('mail_title'))->why($say('mail_open_foot'));
        if ($this->url === null) {
            return $frame->text($say('mail_open_body'))->button($say('mail_open_button'), route('forumwright.home'))->content();
        }

        return $frame->text($say('mail_new_body'))->text($say('mail_new_password'))->button($say('set_password'), $this->url)->small($say('mail_new_foot'))->content();
    }

    private function site(): string
    {
        return (string) app(Settings::class)->get('site.name', config('app.name'));
    }
}
