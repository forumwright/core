<?php

namespace Forumwright\Console;

use Forumwright\Mail\Delivery;
use Forumwright\Mail\Inbound\ThreadNewsFor;
use Forumwright\Mail\NotificationDigest;
use Forumwright\Mail\Owed;
use Forumwright\Mail\WatchedTransport;
use Forumwright\Members\Zones;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Forumwright\Notifications\Inbox;
use Forumwright\Notifications\Preferences;
use Forumwright\Settings\Settings;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

/**
 * Notification emails, every five minutes. "Right away" gathers what came in (waiting until it's been quiet for
 * two minutes, at most one email every ten). "Daily" and "weekly" are digests, and go out from 8 in the morning where the
 * member is: to whoever had none yet on that day of their own calendar (weekly: in the last seven), if something came in
 * before 8. Nothing is planned ahead, so there's nothing to put right when they move, when the clocks change or after a
 * morning without mail. Two runs never overlap: the schedule's lock sees to it. Only what's new and unread, and only the
 * types each member wants by email.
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

    /** Days something counts as news: a week for weekly emails, and one more for a mail server that was down. */
    private const NEWS = 14;

    /** More than any run gets through. */
    private const MOST = 20000;

    /** In the morning where they are. */
    private const HOUR = 8;

    /** Each member has a minute of their own after that, always the same one: a small host's mail goes out over an hour. */
    private const MINUTES = 60;

    /** When we first sent by people's mornings. For a day after that it goes by the time of their last one, as before: so nobody gets two that day, or none. */
    private const BEGAN = 'mail.mornings_since';

    protected $signature = 'forumwright:digests';

    protected $description = 'Email members a digest of their new, unread notifications';

    public function __construct(private readonly Zones $zones)
    {
        parent::__construct();
    }

    public function handle(Inbox $inbox, Delivery $delivery, ThreadNewsFor $threads, Settings $settings, Owed $owed): int
    {
        $sent = $refused = 0;
        $started = now();
        if (($began = $settings->get(self::BEGAN)) === null) {
            $settings->set(self::BEGAN, $began = $started->toIso8601String());
        }
        $mornings = Carbon::parse($began)->addDay()->lessThanOrEqualTo($started);
        $seconds = self::SECONDS[config('forumwright.cron_queue') ? 'cron' : 'server'];
        // how => [minutes between emails, minutes of quiet before sending, how far into the run it may go: a busy one never keeps the others waiting]
        foreach (['instant' => [10, 2, .5], 'daily' => [1440, 30, .8], 'weekly' => [10080, 30, 1]] as $how => [$every, $quiet, $share]) {
            $tried = 0;
            $morning = $mornings && $how !== 'instant';
            foreach ($this->waiting($how, $every, $morning) as $user) {
                if ($delivery->resting() || $owed->first()) {
                    return self::SUCCESS; // the mail server says "not now", or somebody waits for a password: they go first
                }
                $gone = $started->diffInMilliseconds(now()) / 1000;
                if ($gone > $seconds * $share && ($tried > 0 || $gone > $seconds * 2)) {
                    break; // even behind slow mail, each kind gets at least one out
                }
                $types = Preferences::byEmail($user);
                $new = MemberNotification::query()->where('user_id', $user->id)->whereNull('read_at')->whereNull('emailed_at');
                $fresh = (clone $new)->whereIn('kind', $types);
                $early = (clone $fresh)->when($morning, fn ($q) => $q->where('created_at', '<=', $this->eight($this->zones->of($user), $started)));
                if (! $early->exists()) {
                    // Nothing they want by email (yet): the rest is ticked off, so the next runs don't look at them again for these.
                    (clone $new)->whereNotIn('kind', $types)->toBase()->update(['emailed_at' => now()]);

                    continue;
                }
                if (! $morning && (clone $fresh)->where('updated_at', '>', now()->subMinutes($quiet))->exists()) {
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
                    if (Delivery::saysNotNow($e, WatchedTransport::said($e->getMessage()))) {
                        return self::SUCCESS; // over the host's limit, whoever this one was for: everyone still gets theirs
                    }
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
    private function waiting(string $how, int $every, bool $morning): Generator
    {
        $turns = $morning ? $this->turns(intdiv($every, 1440)) : [];
        if ($morning && $turns === []) {
            return; // nowhere is it morning yet
        }
        // Asked once, from what waits to be emailed: that's little, however many members there are. What's older waits for good: from
        // before we stopped keeping it for people who get no emails (Preferences::waitsForEmail).
        $news = DB::table('member_notifications')->whereNull('emailed_at')->whereNull('read_at')->where('updated_at', '>', now()->subDays(self::NEWS))->groupBy('user_id')->select('user_id')->selectRaw('min(created_at) as since');
        $ids = $this->readers($how)->joinSub($news, 'news', 'news.user_id', '=', 'users.id')
            ->when(! $morning, fn ($q) => $q->where(fn ($q) => $q->whereNull('last_digest_at')->orWhere('last_digest_at', '<=', now()->subMinutes($every)->addMinutes(2))))
            ->when($morning, fn ($q) => $q->where(function ($q) use ($turns): void {
                foreach ($turns as $turn) {
                    $q->orWhere(fn ($q) => $this->theirTurn($q, $turn));
                }
            }))
            ->orderByRaw($this->column('last_digest_at').' is null desc') // those who never had one come first
            ->orderBy('last_digest_at')->orderBy('users.id')->limit(self::MOST)->pluck('users.id');
        foreach ($ids->chunk(self::PAGE) as $some) {
            $page = $this->readers($how)->whereKey($some)->get()->keyBy('id'); // as they are now: a run takes a while
            foreach ($some as $id) {
                if (($user = $page->get($id)) !== null) {
                    yield $user;
                }
            }
        }
    }

    /** @return Builder<User> */
    private function readers(string $how): Builder
    {
        return User::query()->active()->fromHere()->whereNotNull('email_verified_at')->whereNull('email_problem')->where('notify_digest', $how);
    }

    private function column(string $name): string
    {
        return DB::connection()->getQueryGrammar()->wrap('users.'.$name);
    }

    /**
     * The places where it's past 8 now, those with the same morning together, and since when they'd have to have had none.
     *
     * @return list<array{zones: list<string>, rest: bool, eight: Carbon, day: Carbon, minute: int}> rest: also everyone whose zone we don't know
     */
    private function turns(int $days): array
    {
        $now = now();
        $same = [];
        foreach (Zones::names() as $zone) {
            if (($eight = $this->eight($zone, $now))->lessThanOrEqualTo($now)) {
                $day = $now->copy()->setTimezone($zone)->subDays($days - 1)->startOfDay()->utc();
                $same[$eight->getTimestamp().' '.$day->getTimestamp()][] = $zone; // the clocks may change between the two
            }
        }
        $site = $this->zones->site();
        $turns = [];
        foreach ($same as $when => $zones) {
            [$eight, $day] = array_map(fn (string $at) => Carbon::createFromTimestamp((int) $at, 'UTC'), explode(' ', $when));
            $turns[] = ['zones' => $zones, 'rest' => in_array($site, $zones, true), 'eight' => $eight, 'day' => $day, 'minute' => (int) $eight->diffInMinutes($now)];
        }

        return $turns;
    }

    /** 8 in the morning, today, in this zone. */
    private function eight(string $zone, Carbon $now): Carbon
    {
        return $now->copy()->setTimezone($zone)->setTime(self::HOUR, 0)->utc();
    }

    /**
     * @param  Builder<User>  $q
     * @param  array{zones: list<string>, rest: bool, eight: Carbon, day: Carbon, minute: int}  $turn
     */
    private function theirTurn(Builder $q, array $turn): void
    {
        $q->where(fn ($q) => $q->whereIn('time_zone', $turn['zones'])
            ->when($turn['rest'], fn ($q) => $q->orWhereNull('time_zone')->orWhereNotIn('time_zone', Zones::names())))
            ->where(fn ($q) => $q->whereNull('last_digest_at')->orWhere('last_digest_at', '<', $turn['day']))
            ->when($turn['minute'] < self::MINUTES, fn ($q) => $q->whereRaw($this->column('id').' % ? <= ?', [self::MINUTES, $turn['minute']]))
            ->where('news.since', '<=', $turn['eight']);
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
