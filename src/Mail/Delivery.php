<?php

namespace Forumwright\Mail;

use Closure;
use Forumwright\Door\Door;
use Forumwright\Groups\GroupNews;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Connection;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mime\Address;

/**
 * What happens to our emails: how many went out, which addresses stopped working, and not writing to those again.
 *
 *   gone   the mailbox doesn't exist: nothing at all, until there's a new address or staff press "Try again"
 *   spam   they marked one as spam: no digests or notifications, but passwords and confirmations still go
 */
final class Delivery
{
    public const HEADER = 'X-Forumwright-Kind';

    public const KINDS = ['digest', 'replies', 'messages', 'account', 'other'];

    public const DAYS = 30;

    /** The brake: this many "no such mailbox" answers in the last LOOK_BACK emails within a day is our fault, not theirs. */
    public const BRAKE = 8;

    public const LOOK_BACK = 10;

    private const RECENT = 'forumwright.mail.recent';

    /** Since when the mail server says "not now", and when we ask it again. */
    public const REST = 'mail.rest';

    /** Until when we don't try what waits, after a no to us (a wrong password, a certificate). */
    public const AWAY = 'mail.turned_away';

    /** Minutes until we ask again, when it doesn't say. */
    private const ASK_AGAIN = [2, 4, 8, 10];

    /** The last thing we tried to send in this request didn't leave. */
    public bool $lastFailed = false;

    /** How often the mail server said "not now". */
    private int $notNows = 0;

    private ?string $lastSaid = null;

    public function __construct(private readonly Connection $db, private readonly Settings $settings, private readonly Cache $cache) {}

    /** Before a message leaves: false stops it. */
    public function sending(MessageSending $event): ?bool
    {
        $message = $event->message;
        $headers = $message->getHeaders();
        $kind = $headers->has(self::HEADER) ? (string) $headers->get(self::HEADER)?->getBodyAsString() : $this->kindOf($event->data);
        if (! $headers->has(self::HEADER)) {
            $headers->addTextHeader(self::HEADER, $kind);
        }
        if (! $headers->has('Auto-Submitted')) {
            $headers->addTextHeader('Auto-Submitted', 'auto-generated'); // keeps out-of-office answers away
        }
        // Handed back with a spam report, so we can say which email it was.
        match (app(MailSetup::class)->current()['service']) {
            'postmark' => $headers->addTextHeader('X-PM-Metadata-kind', $kind),
            'mailgun' => $headers->addTextHeader('X-Mailgun-Variables', (string) json_encode(['kind' => $kind])),
            default => null,
        };

        $to = array_map(fn (Address $a) => Str::lower($a->getAddress()), $message->getTo());
        $waits = app(Door::class)->waiting() && ! $this->aboutThem($event->data); // before the opening day: nothing about what the team tries out
        $stopped = $to === [] ? [] : $this->db->table('users')->whereIn('email', $to)
            ->where(fn ($q) => $q->whereNotNull('fed_remote_actor_id') // someone from another network: nobody reads that address
                ->orWhere(fn ($q) => $kind === 'account' ? $q->where('email_problem', 'gone') : $q->whereNotNull('email_problem'))
                ->when($waits, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('early_in_at')->whereNotIn('id', $this->db->table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('grants_all', true)->select('user_id')))))->pluck('email')->all();
        if ($stopped === []) {
            return null;
        }
        $left = array_values(array_filter($message->getTo(), fn (Address $a) => ! in_array(Str::lower($a->getAddress()), $stopped, true)));
        if ($left === []) {
            return false;
        }
        $message->to(...$left);

        return null;
    }

    public function sent(MessageSent $event): void
    {
        if (app(MailSetup::class)->goes() === 'log') {
            return; // written to a file: nobody got it
        }
        $kind = (string) $event->message->getHeaders()->get(self::HEADER)?->getBodyAsString();
        $this->count(in_array($kind, self::KINDS, true) ? $kind : 'other');
    }

    /** Send it, and hear what the mail server said when it didn't take it: on a page, that's otherwise only logged. */
    public function attempt(Closure $send): ?string
    {
        $this->lastSaid = null;
        $send();

        return $this->said();
    }

    private function said(): ?string
    {
        return $this->lastSaid;
    }

    /** The mailbox doesn't exist (from the server while sending, or a report from the sending service). */
    public function bounced(string $email, string $said): void
    {
        $this->stop($email, 'gone', null, $said);
        event(new NotDelivered(Str::lower(trim($email)), true));
    }

    /** The sending service has given up on this one email: a filter's no, a full mailbox, five days without an answer. The address stays. */
    public function givenUp(string $email): void
    {
        event(new NotDelivered(Str::lower(trim($email)), false));
    }

    /**
     * The server itself said no to this recipient. True when they're stopped. When nearly everyone is suddenly
     * "unknown", the server is really refusing us: nobody else is stopped, and the last ones are let go again.
     */
    public function refusedAsGone(string $email, string $said): bool
    {
        $this->lastSaid = $said;
        $id = (int) $this->db->table('users')->where('email', Str::lower($email))->value('id');
        $recent = $this->remember($id > 0 ? $id : -1);
        if (! $this->braked()) {
            $this->bounced($email, $said);

            return true;
        }
        $held = User::query()->whereKey(array_filter($recent, fn (int $n) => $n > 0))->where('email_problem', 'gone')->get()->each($this->tryAgain(...))->count();
        if ($held > 0) {
            $this->db->table('mail_days')->where('day', now()->toDateString())->where('kind', 'bounced')->where('n', '>=', $held)->decrement('n', $held);
        }
        $this->lastFailed = true;
        $this->settings->set('mail.failing', ['at' => now()->toIso8601String(), 'said' => $said, 'brake' => true]);

        return false;
    }

    /** Nearly every address is refused right now: see BRAKE. One email that gets through lets it go. */
    public function braked(): bool
    {
        return count(array_filter($this->recent())) >= self::BRAKE;
    }

    public function complained(string $email, ?string $kind = null): void
    {
        $this->stop($email, 'spam', in_array($kind, self::KINDS, true) ? $kind : null, '');
    }

    /** Write to this member again. */
    public function tryAgain(User $user): void
    {
        $user->forceFill(['email_problem' => null, 'email_problem_kind' => null, 'email_problem_said' => null, 'email_problem_at' => null])->save();
    }

    /** @param bool $one it's about this one recipient, so it says nothing about the emails after it */
    public function failed(string $said, bool $one = false): void
    {
        $this->lastFailed = true;
        $this->lastSaid = $said;
        if ($one) {
            return;
        }
        $this->settings->set('mail.failing', ['at' => now()->toIso8601String(), 'said' => $said]);
    }

    /** It said "not now": leave it alone for a while. Asking again and again would only use up what it lets through. */
    public function rest(string $said, bool $answers): void
    {
        $this->notNows++;
        $was = $this->settings->get(self::REST);
        $tries = is_array($was) ? (int) $was['tries'] + 1 : 0;
        $this->settings->set(self::REST, ['since' => is_array($was) ? $was['since'] : now()->toIso8601String(), 'tries' => $tries, 'said' => $said, 'answers' => $answers,
            'next' => now()->addSeconds(self::askedToWait($said) ?? self::ASK_AGAIN[min($tries, count(self::ASK_AGAIN) - 1)] * 60)->toIso8601String()]);
    }

    /** Send something. False when the mail server said "not now": the same email can go later. In the background, any other no is thrown, as ever. */
    public function leaves(Closure $send): bool
    {
        $before = $this->notNows;
        try {
            $send();
        } catch (TransportExceptionInterface $e) {
            if ($this->notNows === $before) {
                throw $e;
            }
        }

        return $this->notNows === $before;
    }

    /** Whether the last email didn't leave: during a page that's only noted, never thrown. */
    public function justFailed(): bool
    {
        return $this->lastFailed;
    }

    public function resting(): bool
    {
        $rest = $this->settings->get(self::REST);

        return is_array($rest) && Carbon::parse($rest['next'])->isFuture();
    }

    /** Seconds until it's worth asking again, a minute at least. */
    public function restsFor(): int
    {
        $rest = $this->settings->get(self::REST);

        return max(60, is_array($rest) ? (int) now()->diffInSeconds(Carbon::parse($rest['next'])) : 0);
    }

    public function turnAway(): void
    {
        $this->settings->set(self::AWAY, now()->addMinutes(10)->toIso8601String());
    }

    public function turnedAway(): bool
    {
        $until = $this->settings->get(self::AWAY);

        return is_string($until) && Carbon::parse($until)->isFuture();
    }

    /** Does this answer mean the same email can go later? Over a limit, too fast, or no answer at all; never a wrong password or address. */
    public static function saysNotNow(TransportExceptionInterface $e, string $said): bool
    {
        if (str_contains($e->getMessage(), 'authenticat')) {
            return false; // the password: asking again doesn't make it right, and hosts lock out whoever does
        }
        if (preg_match('/\bquota\b|too many (?:e-?mails|messages|connections|requests|recipients)|rate.?limit|throttl|slow down|exceeded\b.{0,60}\b(?:limit|max|maximum|per (?:second|minute|hour|day))|(?:limit|maximum)\b.{0,40}\b(?:exceeded|reached)|\bper (?:minute|hour|day)\b/i', $said)) {
            return ! preg_match('/\b[45]\.2\.2\b|mailbox|tried to reach/i', $said); // theirs is full, not ours
        }
        if ($e instanceof UnexpectedResponseException) {
            return $e->getCode() === 421; // "service not available, closing": it's about the server, whoever the email is for
        }
        if ($e->getCode() !== 0) {
            return $e->getCode() === 429 || $e->getCode() >= 500; // a sending service's own number
        }

        return (bool) preg_match('/could not be (?:established|reached)|timed? ?out|closed unexpectedly|connection (?:reset|refused|to )|broken pipe|unable to (?:connect|read|write)/i', $e->getMessage())
            && ! preg_match('/certificate|STARTTLS|\bSSL\b/i', $e->getMessage());
    }

    /** "try again in 15 minutes", in seconds: between one minute and one hour. */
    private static function askedToWait(string $said): ?int
    {
        if (! preg_match('/(?:again|retry|wait)\D{0,12}\b(?:in|after|for)[: ]+(\d{1,5}) ?(s|m|h)/i', $said, $m)) {
            return null;
        }

        return max(60, min(3600, (int) $m[1] * match (strtolower($m[2])) {
            'm' => 60, 'h' => 3600, default => 1,
        }));
    }

    public function worked(): void
    {
        $this->lastFailed = false;
        $this->lastSaid = null;
        $this->braked() ? $this->cache->forget(self::RECENT) : $this->remember(0);
        if ($this->settings->get('mail.failing') !== null) {
            $this->settings->forget('mail.failing');
        }
        foreach ([self::REST, self::AWAY] as $key) {
            if ($this->settings->get($key) !== null) {
                $this->settings->forget($key);
            }
        }
    }

    /**
     * Does this answer mean the mailbox isn't there? A full mailbox, a spam filter or a block on us says no too, and
     * none of those is a reason to stop.
     */
    public static function gone(string $said): bool
    {
        // Many servers hold a no to our own address back until they hear the recipient.
        if (preg_match('/\bsender\b|\bfrom[- ](address|header)|\brelay|\boutgoing\b|\bsending\b|\bsend (mail|email)\b/i', $said)) {
            return false;
        }
        if (preg_match('/(?<![\d.])5\.(\d{1,3})\.(\d{1,3})(?![\d.])/', $said, $m)) {
            if ($m[1] === '1') {
                return in_array($m[2], ['1', '2', '3', '6', '10'], true) || ($m[2] === '0' && self::soundsGone($said)); // 5.1.7 and 5.1.8 are about the sender
            }
            if ($m[1] === '2' && $m[2] === '1') {
                return true; // the mailbox is switched off
            }
            if ($m[1] === '2' || $m[1] === '7') {
                return false; // full, or our mail refused: the mailbox is there
            }
        }

        return (bool) preg_match('/(?<!\d)55[0134](?!\d)/', $said) && self::soundsGone($said);
    }

    /**
     * The last 30 days for Admin → Email.
     *
     * @return array{sent: int, bounced: int, spam: int, days: list<array{day: string, n: int}>, kinds: array<string, int>}
     */
    public function summary(): array
    {
        $from = now()->subDays(self::DAYS - 1)->startOfDay();
        $rows = $this->db->table('mail_days')->where('day', '>=', $from->toDateString())->get(['day', 'kind', 'n']);
        $mail = $rows->whereIn('kind', self::KINDS);
        $byDay = $mail->groupBy(fn ($r) => substr((string) $r->day, 0, 10))->map->sum('n');
        $days = [];
        for ($d = $from->copy(), $i = 0; $i < self::DAYS; $i++, $d->addDay()) {
            $days[] = ['day' => $d->toDateString(), 'n' => (int) ($byDay[$d->toDateString()] ?? 0)];
        }
        $kinds = [];
        foreach (self::KINDS as $kind) {
            $kinds[$kind] = (int) $mail->where('kind', $kind)->sum('n');
        }

        return ['sent' => (int) $mail->sum('n'), 'bounced' => (int) $rows->where('kind', 'bounced')->sum('n'), 'spam' => (int) $rows->where('kind', 'spam')->sum('n'), 'days' => $days, 'kinds' => $kinds];
    }

    /** @return list<int> who was refused as "no such mailbox" (0 for an email that got through) in the last few */
    private function recent(): array
    {
        $recent = $this->cache->get(self::RECENT);

        return is_array($recent) ? array_values(array_map(intval(...), $recent)) : [];
    }

    /** @return list<int> */
    private function remember(int $who): array
    {
        $recent = array_slice([...$this->recent(), $who], -self::LOOK_BACK);
        $this->cache->put(self::RECENT, $recent, now()->addDay());

        return $recent;
    }

    private static function soundsGone(string $said): bool
    {
        return (bool) preg_match('/(user|recipient|mailbox|address|account|alias)[^.;]{0,40}(unknown|not found|does ?n.t exist|does not exist|not exist|no longer|disabled|inactive|invalid|rejected: undeliverable)|(unknown|no such|invalid|non-?existent) (local )?(user|recipient|mailbox|address|account)|no mailbox here/i', $said);
    }

    private function stop(string $email, string $problem, ?string $kind, string $said): void
    {
        $email = Str::lower(trim($email));
        $user = $email === '' ? null : User::query()->where('email', $email)->whereNull('anonymized_at')->first();
        // The same report often comes twice, and a missing mailbox outweighs a spam mark.
        if ($user === null || $user->email_problem === $problem || $user->email_problem === 'gone') {
            return;
        }
        $user->forceFill(['email_problem' => $problem, 'email_problem_kind' => $kind, 'email_problem_said' => $said === '' ? null : mb_substr($said, 0, 500), 'email_problem_at' => now()])->save();
        $this->count($problem === 'gone' ? 'bounced' : 'spam');
    }

    private function count(string $kind): void
    {
        $day = now()->toDateString();
        if ($this->db->table('mail_days')->where('day', $day)->where('kind', $kind)->increment('n') === 0) {
            // Two workers can both find no row: the second one's insert is ignored, and its count added after.
            if ($this->db->table('mail_days')->insertOrIgnore(['day' => $day, 'kind' => $kind, 'n' => 1]) === 0) {
                $this->db->table('mail_days')->where('day', $day)->where('kind', $kind)->increment('n');
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function aboutThem(array $data): bool
    {
        $class = self::classOf($data);

        if ($class === MemberNews::class && ($data['kind'] ?? '') === GroupNews::KIND) {
            return false; // who came into a group and who runs it: the community's life, in the same letter as their money
        }

        return is_a($class, AboutYou::class, true) || in_array($class, [VerifyEmail::class, ResetPassword::class], true);
    }

    /** @param array<string, mixed> $data */
    private static function classOf(array $data): string
    {
        return (string) ($data['__laravel_mailable'] ?? $data['__laravel_notification'] ?? '');
    }

    /** @param array<string, mixed> $data */
    private function kindOf(array $data): string
    {
        $class = self::classOf($data);

        return in_array($class, [VerifyEmail::class, ResetPassword::class, ImportInvite::class, ExportReady::class, ConfirmNewEmail::class, EmailChanged::class], true) ? 'account' : 'other';
    }
}
