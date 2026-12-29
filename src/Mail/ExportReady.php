<?php

namespace Forumwright\Mail;

use Forumwright\Members\AccountExport;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Your download is ready": a link to the page (signed in), never the file itself. */
final class ExportReady extends Mailable implements AboutYou
{
    use Queueable, WaitsForHost;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.export_mail_subject', ['site' => (string) app(Settings::class)->get('site.name', config('app.name'))]));
    }

    public function content(): Content
    {
        return Frame::account()->heading((string) __('forumwright::members.export_mail_title'))
            ->preview((string) __('forumwright::mail.kept_days', ['count' => AccountExport::KEEP_DAYS]))
            ->text((string) __('forumwright::members.export_mail_body', ['name' => $this->recipient->display_name, 'days' => AccountExport::KEEP_DAYS]))
            ->button((string) __('forumwright::members.export_mail_button'), route('forumwright.settings.data'))
            ->note((string) __('forumwright::mail.not_you'), (string) __('forumwright::mail.export_not_you'))->content();
    }
}
