<?php

namespace Forumwright\Door;

use Forumwright\Mail\Delivery;
use Forumwright\Mail\Owed;
use Forumwright\Mail\WatchedTransport;
use Forumwright\Mail\WeAreOpen;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * The emails of the opening day, a hundred a minute, sent the way invitations are (Import\SendImportInvites). While somebody is
 * left the scheduler asks for it again: so one that got lost is only later, and what the mail server doesn't take now goes when
 * it takes emails again.
 */
final class TellMembers implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, Queueable;

    /** Longer than that and a queue worker would be stopped in the middle of an email. */
    private const SECONDS = 40;

    /** This many refused one after the other isn't about what's in them. */
    private const REFUSED = 3;

    public int $tries = 1;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    /** Whether somebody still has to be told, and can be now. Costs one look at the settings on a site that didn't open lately. */
    public static function due(): bool
    {
        $opening = app(Opening::class);
        $last = $opening->last();

        return $last !== null && $last['mail'] && ! app(Door::class)->waiting() && $opening->waits() === null && $opening->waiting()->exists();
    }

    public function handle(Opening $opening, Delivery $delivery, Owed $owed): void
    {
        if (! self::due()) {
            return; // everybody has it, it was closed again, or the mail server takes nothing right now
        }
        $lock = Cache::lock('forumwright:tell-members', $this->timeout + 30);
        if (! $lock->get()) {
            return;
        }
        try {
            $more = $this->some($opening, $delivery, $owed);
        } finally {
            $lock->release();
        }
        if ($more) {
            self::dispatch()->delay(now()->addMinute());
        }
    }

    /** @return bool whether to go on in a minute */
    private function some(Opening $opening, Delivery $delivery, Owed $owed): bool
    {
        $users = $opening->waiting()->orderBy('id')->limit(Opening::BATCH)->get();
        $new = array_flip($opening->newcomers()->whereKey($users->modelKeys())->pluck('id')->all());
        $started = now();
        $refused = [];
        foreach ($users as $user) {
            if ($opening->waits() !== null || $owed->first()) {
                return false;
            }
            if ($started->diffInSeconds(now()) > self::SECONDS) {
                break;
            }
            // Noted first: two of these at once never send two emails.
            if (DB::table('opening_emails')->insertOrIgnore(['user_id' => $user->id]) === 0) {
                continue;
            }
            $link = isset($new[$user->id]) ? $opening->link($user) : null;
            $delivery->lastFailed = false;
            $us = false;
            try {
                $waits = ! $delivery->leaves(fn () => Mail::to($user->email)->send(new WeAreOpen($user, $link)));
                $no = ! $waits && $delivery->justFailed(); // without a queue this runs during a page, where a no is only noted, never thrown
            } catch (Throwable $e) {
                report($e);
                if (! $e instanceof TransportExceptionInterface) {
                    continue; // a mistake of our own in this one
                }
                [$waits, $no, $us] = [false, true, WatchedTransport::refused($e) === 'us'];
            }
            if ($waits || $no) {
                $refused[] = $user->id;
                if ($no && ! $us && ! $delivery->braked() && count($refused) < self::REFUSED) {
                    continue; // a no to this one: the next may be fine
                }
                if ($no) {
                    $delivery->turnAway();
                }
                DB::table('opening_emails')->whereIn('user_id', $refused)->delete(); // they haven't been told

                return false;
            }
            $refused = [];
            // The server may just have said that the address doesn't exist: then nothing was sent.
            DB::table('opening_emails')->where('user_id', $user->id)->whereNotExists(fn ($q) => $q->from('users')->whereColumn('users.id', 'opening_emails.user_id')->where('email_problem', 'gone'))->update(['sent_at' => now()]);
            if ($link !== null) { // the import page doesn't write to them once more
                DB::table('import_invites')->insertOrIgnore(['user_id' => $user->id, 'source' => 'opening', 'sent_at' => now()]);
            }
        }

        return $opening->waiting()->exists();
    }
}
