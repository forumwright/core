<?php

namespace Forumwright\Messaging\Jobs;

use Forumwright\Mail\Faces;
use Forumwright\Mail\NewMessageNotice;
use Forumwright\Mail\WaitsForHost;
use Forumwright\Members\Blocks;
use Forumwright\Models\Message;
use Forumwright\Models\Participant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Emails one participant about a new message, a few minutes after it arrived, only if:
 *   - they still haven't read it (someone chatting live never gets an email),
 *   - nothing was emailed to them about this conversation since they last read it (one email per
 *     conversation until they read it; the claim is an atomic UPDATE, so two jobs can't both send),
 *   - they take message emails, haven't muted the conversation, and their account is in good standing.
 */
final class SendMessageNotice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, WaitsForHost;

    public function __construct(public readonly int $participantId, public readonly int $messageId) {}

    public function handle(): void
    {
        $participant = Participant::query()->with(['user', 'conversation'])->find($this->participantId);
        $message = Message::query()->with('author:'.implode(',', Faces::COLUMNS))->find($this->messageId);
        $user = $participant?->user;
        if ($participant === null || $message === null || $user === null || $message->deleted_at !== null
            || ! in_array($participant->state, [Participant::ACTIVE, Participant::REQUEST], true) || $participant->muted
            || ! $user->notify_message_email || $user->email_problem !== null || $user->email_verified_at === null
            || $user->suspended_at !== null || $user->anonymized_at !== null
            || $participant->last_read_message_id >= $message->id) {
            return;
        }
        // A conversation of several is a room: the words stay readable there. But nobody is told about words from somebody they blocked.
        if ($message->author !== null && app(Blocks::class)->hasBlocked($user, $message->author)) {
            return;
        }
        $claimed = Participant::query()->whereKey($participant->id)
            ->whereColumn('emailed_message_id', '<=', 'last_read_message_id')
            ->where('last_read_message_id', '<', $message->id)
            ->update(['emailed_message_id' => $message->id]);
        if ($claimed === 0) {
            return; // already emailed since they last read, or they've read it meanwhile
        }
        try {
            Mail::to($user->email, $user->display_name)->send(new NewMessageNotice($user, $participant, $message));
        } catch (TransportExceptionInterface $e) {
            // It didn't leave, so they haven't been told: the next try may.
            Participant::query()->whereKey($participant->id)->where('emailed_message_id', $message->id)->update(['emailed_message_id' => $participant->emailed_message_id]);
            throw $e;
        }
    }
}
