<?php

namespace Forumwright\Mail;

use Forumwright\Members\Zones;
use Forumwright\Models\Group;
use Forumwright\Models\GroupInvite;
use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Somebody invites them into a group. The words are the inviter's, so they're plain text, and the subject is ours. */
final class GroupInvitation extends Mailable implements AboutTheCommunity
{
    use Queueable;

    public function __construct(public readonly User $recipient, public readonly Group $group, public readonly GroupInvite $invite) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('forumwright::groups.invite_mail_subject', ['site' => ConfirmNewEmail::site()]));
    }

    public function content(): Content
    {
        $line = fn (?string $text): string => trim((string) preg_replace('/\s+/u', ' ', (string) $text));
        $by = $this->invite->by;
        $frame = Frame::people()->tag((string) __('forumwright::mail.tag_invitation'))
            ->who($by, $by->display_name ?? (string) __('forumwright::notifications.someone'), (string) __('forumwright::groups.invite_mail_'.($this->group->isPrivate() ? 'private' : 'public')))
            ->heading($line($this->group->name), $line($this->group->tagline))->why((string) __('forumwright::groups.invite_mail_stop'))
            ->link((string) __('forumwright::mail.change'), route('forumwright.settings.notifications'));
        if (($note = $line($this->invite->note)) !== '') {
            $frame->quote($note)->preview($note);
        }

        return $frame->button((string) __('forumwright::groups.invite_mail_button'), $this->group->url())
            ->small((string) __('forumwright::groups.invite_mail_until', ['date' => app(Zones::class)->local($this->invite->ends_at, $this->recipient)->isoFormat('LL')]))->content();
    }
}
