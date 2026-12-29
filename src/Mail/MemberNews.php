<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** One thing about a member's money or access, in the words the bell uses. */
final class MemberNews extends Mailable implements AboutYou
{
    use Queueable;

    public readonly string $heading;

    /** @param list<array{string, string}> $facts such as what they paid: label and value */
    public function __construct(public readonly User $recipient, public readonly string $kind, public readonly string $text, public readonly string $url, public readonly ?string $cancel = null, public readonly array $facts = [], public readonly string $about = '')
    {
        $key = 'forumwright::mail.'.($kind === 'course' ? 'course' : 'money');
        $this->heading = (string) __(trans()->has($key.'_'.$about) ? $key.'_'.$about : $key);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::notifications.mail_'.$this->kind, ['site' => (string) app(Settings::class)->get('site.name', config('app.name'))]));
    }

    public function content(): Content
    {
        $frame = match (true) {
            $this->kind === 'course' => Frame::account(),
            in_array($this->about, ['failed', 'card', 'address'], true) => Frame::check()->why((string) __('forumwright::mail.why_money')), // they have to do something
            default => Frame::money(),
        };
        $frame->heading($this->heading)
            ->preview($this->text)
            ->text((string) __('forumwright::notifications.mail_hello', ['name' => $this->recipient->display_name])."\n\n".$this->text)
            ->facts($this->facts)
            ->button((string) __('forumwright::notifications.mail_open'), $this->url);

        return ($this->cancel === null ? $frame : $frame->go((string) __('forumwright::notifications.mail_cancel'), $this->cancel))->content();
    }
}
