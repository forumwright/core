<?php

namespace Forumwright\Console;

use Forumwright\Mail\Delivery;
use Forumwright\Mail\Inbound\ThreadNewsFor;
use Forumwright\Mail\NotificationDigest;
use Forumwright\Mail\WatchedTransport;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Forumwright\Notifications\Inbox;
use Forumwright\Notifications\Preferences;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * Notification emails, every five minutes. "Right away" gathers what came in (waiting until it's been quiet for
 * two minutes, at most one email every ten), "daily" and "weekly" are digests. Only what's new and unread, and
 * only the types each member wants by email.
 */
final class SendDigests extends Command
{
    private const LINES = 10;

    /** Emails about single discussions in one go; more than that comes as a list. */
    private const THREADS = 5;

    /** This many digests refused one after the other isn't about what's in them. */
    private const REFUSED = 3;

    /**
     * The most seconds one run takes; whoever is left gets theirs from the next. Short where the cron line does
     * everything (shared hosting), longer where a server has its own scheduler.
     */
    private const SECONDS = ['cron' => 20, 'server' => 240];

    /** Members read at a time. */
    private const PAGE = 200;

    protected $signature = 'forumwright:digests';

    protected $description = 'Email members a digest of their new, unread notifications';

    public function handle(Inbox $inbox, Delivery $delivery, ThreadNewsFor $threads): int
    {
        $sent = $refused = 0;
        $started = now();
        $seconds = self::SECONDS[config('forumwright.cron_queue') ? 'cron' : 'server'];
        // how => [minutes between emails, minutes of quiet before sending, how far into the run it may go: a busy one never keeps the others waiting]
        foreach (['instant' => [10, 2, .5], 'daily' => [1440, 30, .8], 'weekly' => [10080, 30, 1]] as $how => [$every, $quiet, $share]) {
            $tried = 0;
            foreach ($this->waiting($how, $every) as $user) {
                $gone = $started->diffInMilliseconds(now()) / 1000;
                if ($gone > $seconds * $share && ($tried > 0 || $gone > $seconds * 2)) {
                    break; // even behind slow mail, each kind gets at least one out
                }
                $types = Preferences::byEmail($user);
                $new = MemberNotification::query()->where('user_id', $user->id)->whereNull('read_at')->whereNull('emailed_at');
                $fresh = (clone $new)->whereIn('kind', $types);
                if (! (clone $fresh)->exists()) {
                    // Nothing they want by email: ticked off, so the next runs don't look at them again for these.
                    (clone $new)->whereNotIn('kind', $types)->toBase()->update(['emailed_at' => now()]);

                    continue;
                }
                if ((clone $fresh)->where('updated_at', '>', now()->subMinutes($quiet))->exists()) {
                    continue; // still busy: wait for it to settle
                }
                $tried++;
                try {
                    $went = $how === 'instant' && $threads->on() ? $this->sendThreads($user, clone $fresh, $threads) : true;
                    $total = (clone $fresh)->count(); // what no email of its own went out for
                    if ($went && $total > 0) {
                        $rows = (clone $fresh)->orderByDesc('updated_at')->orderByDesc('id')->limit(self::LINES)->get();
                        $lines = array_map(fn ($i) => ['text' => $i['text'], 'url' => $i['url']], $inbox->present($user, $rows));
                        $went = Mail::to($user->email, $user->display_name)->send(new NotificationDigest($user, $lines, $total)) !== null;
                    }
                } catch (UnexpectedResponseException $e) {
                    $about = WatchedTransport::refused($e);
                    $refused = $about === 'message' ? $refused + 1 : 0;
                    if ($about === 'us' || $delivery->braked() || $refused >= self::REFUSED) {
                        throw $e; // it's about us: stop here, and everyone still gets theirs once it's fixed
                    }
                    // Only this one was refused: the members after it still get theirs, and this one waits for its next turn.
                    report($e);
                    $user->forceFill(['last_digest_at' => now()])->save();

                    continue;
                }
                $refused = 0;
                if (! $went && User::query()->whereKey($user->id)->whereNotNull('email_problem')->exists()) {
                    continue; // their mailbox is gone: nothing was sent, so nothing is ticked off
                }
                (clone $fresh)->toBase()->update(['emailed_at' => now()]);
                $user->forceFill(['last_digest_at' => now()])->save();
                $sent++;
            }
        }
        if ($sent > 0) {
            $this->info("{$sent} digests sent.");
        }

        return self::SUCCESS;
    }

    /**
     * Everyone with something new whose turn it is, the longest wait first: a run that stops on time leaves the most
     * recently emailed for the next one, and nobody is passed over. Each member comes up once in a run.
     *
     * @return Generator<int, User>
     */
    private function waiting(string $how, int $every): Generator
    {
        $due = now()->subMinutes($every)->addMinutes(2);
        $last = null; // [last_digest_at, id] of the one before
        $never = true; // those who never had one come first
        while (true) {
            $page = User::query()->active()->fromHere()->whereNotNull('email_verified_at')->whereNull('email_problem')->where('notify_digest', $how)
                ->whereExists(fn ($q) => $q->from('member_notifications')->whereColumn('member_notifications.user_id', 'users.id')
                    ->whereNull('read_at')->whereNull('emailed_at'))
                ->when($never, fn ($q) => $q->whereNull('last_digest_at')->when($last, fn ($w) => $w->where('id', '>', $last[1])))
                ->when(! $never, fn ($q) => $q->where('last_digest_at', '<=', $due)->when($last, fn ($w) => $w->where(
                    fn ($o) => $o->where('last_digest_at', '>', $last[0])->orWhere(fn ($t) => $t->where('last_digest_at', $last[0])->where('id', '>', $last[1])))))
                ->orderBy('last_digest_at')->orderBy('id')->limit(self::PAGE)->get();
            foreach ($page as $user) {
                $last = [$user->last_digest_at, $user->id]; // before it's emailed, which changes it
                yield $user;
            }
            if ($page->count() < self::PAGE) {
                if (! $never) {
                    return;
                }
                [$never, $last] = [false, null];
            }
        }
    }

    /**
     * One email for each discussion with something to answer. What went out is ticked off as it goes, so an error on the
     * way never sends one twice.
     *
     * @param  Builder<MemberNotification>  $fresh
     * @return bool false when their mailbox turned out to be gone
     */
    private function sendThreads(User $user, Builder $fresh, ThreadNewsFor $threads): bool
    {
        $byPost = $fresh->whereIn('kind', ThreadNewsFor::KINDS)->whereNotNull('post_id')->orderBy('id')->limit(200)->get()->groupBy('post_id');
        foreach ($byPost->take(self::THREADS) as $postId => $rows) {
            $news = $threads->make($user, (int) $postId, $rows);
            if ($news === null) {
                continue;
            }
            if (Mail::to($user->email, $user->display_name)->send($news) === null && User::query()->whereKey($user->id)->whereNotNull('email_problem')->exists()) {
                return false;
            }
            MemberNotification::query()->whereKey($rows->modelKeys())->toBase()->update(['emailed_at' => now()]);
        }

        return true;
    }
}
