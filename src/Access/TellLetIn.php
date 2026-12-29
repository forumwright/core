<?php

namespace Forumwright\Access;

use Forumwright\Door\Door;
use Forumwright\Mail\WaitsForHost;
use Forumwright\Mail\YoureIn;
use Forumwright\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * "You're in", once. Everything is looked at again when it's sent: whoever was turned away meanwhile, or can't come in before
 * the opening day, hears nothing. People brought over have emails of their own.
 */
final class TellLetIn implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, WaitsForHost;

    public function __construct(public readonly int $userId) {}

    /** They confirmed their address after somebody had said yes: nobody could write to them until now. */
    public static function confirmed(User $user): void
    {
        if (! $user->wasChanged('email_verified_at') || $user->getOriginal('email_verified_at') !== null || $user->email_verified_at === null) {
            return;
        }
        if (DB::table('audit_log')->where('about_id', $user->id)->whereIn('action', Approvals::YES)->exists()) {
            self::dispatch($user->id)->afterCommit();
        }
    }

    public function handle(Door $door): void
    {
        $user = User::query()->active()->fromHere()->whereNull('awaiting_approval_at')->whereNotNull('email_verified_at')->whereNull('email_problem')->find($this->userId);
        $told = 'forumwright.let-in-told.'.$this->userId;
        if ($user === null || ! $door->lets($user) || DB::table('import_map')->where('kind', 'user')->where('target_id', $user->id)->exists()
            || ! Cache::add($told, true, 3600)) { // the yes and the confirming in the same moment: each of them asks for it, one gets it
            return;
        }
        try {
            Mail::to($user->email, $user->display_name)->send(new YoureIn($user));
        } catch (Throwable $e) {
            Cache::forget($told); // it didn't leave: the next try may
            throw $e;
        }
    }
}
