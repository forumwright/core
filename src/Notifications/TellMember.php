<?php

namespace Forumwright\Notifications;

use Forumwright\Mail\MemberNews;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Tells one member something about their money or their access that nobody should have to find out by themselves: in the
 * bell and in an email of its own, whatever they chose for other notifications.
 */
final class TellMember implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    public function __construct(public readonly int $userId, public readonly string $kind, public readonly string $detail) {}

    public function handle(Notifier $notifier, Inbox $inbox): void
    {
        $user = User::query()->find($this->userId);
        if ($user === null || $user->anonymized_at !== null) {
            return;
        }
        if ($this->attempts() <= 1) {
            $notifier->tell($user->id, $this->kind, $this->detail); // a second try is only for the email
        }
        if ($user->email_verified_at === null || $user->email_problem !== null) {
            return;
        }
        $n = (new MemberNotification)->forceFill(['user_id' => $user->id, 'kind' => $this->kind, 'detail' => $this->detail, 'count' => 1, 'actors' => []]);
        $shown = $inbox->present($user, collect([$n]))[0];
        Mail::to($user->email, $user->display_name)->send(new MemberNews($user, $this->kind, $shown['text'], $shown['url']));
    }
}
