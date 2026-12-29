<?php

namespace Forumwright\Notifications;

use Forumwright\Mail\HostTakesMail;
use Forumwright\Mail\MemberNews;
use Forumwright\Mail\WaitsForHost;
use Forumwright\Members\Payers;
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
    use Dispatchable, InteractsWithQueue, Queueable, WaitsForHost;

    /** @var list<array{string, string}> for the email, such as what they paid: label and value. A job from before the update has none. */
    public array $facts = [];

    /** @param list<array{string, string}> $facts */
    public function __construct(public readonly int $userId, public readonly string $kind, public readonly string $detail, array $facts = [])
    {
        $this->facts = $facts;
    }

    /**
     * The bell doesn't wait for the mail host: only the email does.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [];
    }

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
        HostTakesMail::through($this, fn () => Mail::to($user->email, $user->display_name)->send(new MemberNews($user, $this->kind, $shown['text'], $shown['url'],
            str_ends_with($this->detail, ':failed') ? app(Payers::class)->link($user) : null, $this->facts, explode(':', $this->detail)[1] ?? '')));
    }
}
