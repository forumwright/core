<?php

namespace Forumwright\Import;

use Forumwright\Door\Door;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\ImportInvite;
use Forumwright\Mail\Owed;
use Forumwright\Mail\WatchedTransport;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Sends the invites 100 at a time, a minute apart, so a big import doesn't flood the mail server. Somebody counts as invited when
 * their email left, or when it was refused for good. When the mail server says "not now", or refuses us, everybody left waits and
 * it goes on later, for a week at most.
 */
final class SendImportInvites implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const BATCH = 100;

    /** Longer than that and a queue worker would be stopped in the middle of an email. */
    private const SECONDS = 40;

    /** This many refused one after the other isn't about what's in them. */
    private const REFUSED = 3;

    public readonly int $until;

    public function __construct(public readonly string $source, ?int $until = null)
    {
        $this->until = $until ?? now()->addWeek()->getTimestamp();
    }

    public function handle(Delivery $delivery, Owed $owed): void
    {
        if (app(Door::class)->waiting()) {
            return; // they'd find it closed: they're told on the day it opens
        }
        $broker = Password::broker();
        if (! $broker instanceof PasswordBroker) {
            return; // a custom broker without tokens: the "Forgot your password?" page still works for them
        }
        $started = now();
        $refused = [];
        foreach (ImportInvites::waiting($this->source)->orderBy('id')->limit(self::BATCH)->get() as $user) {
            if ($delivery->resting() || $delivery->turnedAway() || $owed->first()) {
                $this->later($delivery);

                return;
            }
            if ($started->diffInSeconds(now()) > self::SECONDS) {
                break;
            }
            // Recorded first: two of these at once never send two emails.
            if (DB::table('import_invites')->insertOrIgnore(['user_id' => $user->id, 'source' => $this->source, 'sent_at' => now()]) === 0) {
                continue;
            }
            try {
                $left = $delivery->leaves(fn () => Mail::to($user->email)->send(new ImportInvite($user, route('password.reset', ['token' => $broker->createToken($user), 'email' => $user->email]))));
                $refused = $left ? [] : [$user->id];
            } catch (Throwable $e) {
                report($e);
                if (! $e instanceof TransportExceptionInterface) {
                    continue; // a mistake of our own in this one
                }
                $refused[] = $user->id;
                $left = WatchedTransport::refused($e) !== 'us' && ! $delivery->braked() && count($refused) < self::REFUSED;
                if (! $left) {
                    $delivery->turnAway();
                }
            }
            if (! $left) {
                DB::table('import_invites')->whereIn('user_id', $refused)->delete(); // they haven't been invited
                $this->later($delivery);

                return;
            }
        }
        if (ImportInvites::waiting($this->source)->exists()) {
            $this->goOn(60);
        }
    }

    private function later(Delivery $delivery): void
    {
        if (! $this->job instanceof SyncJob) { // without a queue there is no later
            $this->goOn($delivery->turnedAway() ? 600 : $delivery->restsFor());
        }
    }

    private function goOn(int $seconds): void
    {
        if (now()->getTimestamp() + $seconds < $this->until) {
            self::dispatch($this->source, $this->until)->delay(now()->addSeconds($seconds));
        }
    }
}
