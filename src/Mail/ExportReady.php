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
final class ExportReady extends Mailable
{
    use Queueable, WaitsForHost;

    public function __construct(public readonly User $recipient) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::members.export_mail_subject', ['site' => (string) app(Settings::class)->get('site.name', config('app.name'))]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'forumwright::mail.export-ready', with: [
            'name' => NewMessageNotice::plain($this->recipient->display_name),
            'days' => AccountExport::KEEP_DAYS,
            'url' => route('forumwright.settings.data'),
        ]);
    }
}
