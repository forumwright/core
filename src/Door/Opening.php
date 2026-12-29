<?php

namespace Forumwright\Door;

use Forumwright\Access\Approvals;
use Forumwright\Mail\Delivery;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/** The day a community opens: who is told, with which of the two emails, and who has arrived since. */
final class Opening
{
    /** {run, at, for, mail, by, upto}: the last opening. */
    public const KEY = 'site.opening';

    /** The name of the links that hold for two weeks: on that day nobody reads their email within the hour. */
    public const BROKER = 'forumwright_opening';

    public const DAYS = 14;

    public const BATCH = 100;

    /** How long the page goes on showing who arrives. */
    private const SHOWN_DAYS = 14;

    public function __construct(private readonly Settings $settings, private readonly Delivery $delivery) {}

    /** @return array{run: string, at: int, for: string, mail: bool, by: int, upto: int}|null while it's still news */
    public function last(): ?array
    {
        $o = $this->settings->get(self::KEY);

        return is_array($o) && ($o['at'] ?? 0) > now()->subDays(self::SHOWN_DAYS)->getTimestamp()
            ? ['run' => (string) ($o['run'] ?? ''), 'at' => (int) $o['at'], 'for' => (string) ($o['for'] ?? Door::OPEN), 'mail' => (bool) ($o['mail'] ?? false), 'by' => (int) ($o['by'] ?? 0), 'upto' => (int) ($o['upto'] ?? 0)] : null;
    }

    public function begin(User $by, string $for, bool $mail): void
    {
        DB::table('opening_emails')->delete();
        $this->settings->set(self::KEY, ['run' => Str::random(12), 'at' => now()->getTimestamp(), 'for' => $for, 'mail' => $mail, 'by' => $by->id, 'upto' => (int) User::query()->max('id'), 'told' => $mail ? now()->getTimestamp() : $this->toldBefore()]);
        if ($mail) {
            TellMembers::dispatch()->afterCommit();
        }
    }

    /** When members last got these emails, however long ago. They needn't get them each time the owner closes for a week. */
    public function toldBefore(): ?int
    {
        $o = $this->settings->get(self::KEY);

        return is_array($o) && is_int($o['told'] ?? null) ? $o['told'] : null;
    }

    /** Whoever opened quietly sends them now. */
    public function tellNow(): void
    {
        $o = $this->settings->get(self::KEY);
        if (is_array($o)) {
            $this->settings->set(self::KEY, ['mail' => true, 'told' => now()->getTimestamp()] + $o);
            TellMembers::dispatch()->afterCommit();
        }
    }

    /**
     * While the mail server takes nothing from us, the rest waits.
     *
     * @return array{next: int, us: bool}|null us: it's a no to us (a wrong password, say), and the owner has to look
     */
    public function waits(): ?array
    {
        return match (true) {
            $this->delivery->turnedAway() => ['next' => (int) Carbon::parse((string) $this->settings->get(Delivery::AWAY))->getTimestamp(), 'us' => true],
            $this->delivery->resting() => ['next' => now()->getTimestamp() + $this->delivery->restsFor(), 'us' => false],
            default => null,
        };
    }

    /**
     * Everybody who may come in once it's open.
     *
     * @return Builder<User>
     */
    public function members(): Builder
    {
        return User::query()->active()->people()->fromHere()->whereNull('awaiting_approval_at');
    }

    /**
     * Came over with an import and never signed in: they need a password first.
     *
     * @return Builder<User>
     */
    public function newcomers(): Builder
    {
        return $this->neverHere($this->reachable());
    }

    /**
     * Have a password already. Not whoever opens it.
     *
     * @return Builder<User>
     */
    public function others(int $by): Builder
    {
        return $this->reachable()->whereKeyNot($by)->whereNotNull('email_verified_at')->whereNotIn('id', $this->neverHere(User::query())->select('id'));
    }

    /**
     * The place they came from had no email address for them.
     *
     * @return Builder<User>
     */
    public function unreachable(): Builder
    {
        return $this->members()->where('email', 'like', self::NONE);
    }

    private const NONE = 'imported-%@invalid.example';

    /** @return Builder<User> */
    private function reachable(): Builder
    {
        return $this->members()->where('email', 'not like', self::NONE);
    }

    /**
     * Brought over by an import, and not here since. An import also brings when they were last seen in the old place: that's
     * no visit here, and is always before the day their account was made.
     *
     * @param  Builder<User>  $q
     * @return Builder<User>
     */
    private function neverHere(Builder $q): Builder
    {
        return $q->whereIn('users.id', DB::table('import_map')->select('target_id')->where('kind', 'user')
            ->where(fn ($w) => $w->whereNull('users.last_seen_at')->orWhereColumn('users.last_seen_at', '<=', 'import_map.made_at')));
    }

    /**
     * Whoever wasn't written to yet, of those who were members when it opened. Who came after that, or was let in after it,
     * is inside already or heard "You're in". By the number of the account: an import brings the date they joined the old place.
     *
     * @return Builder<User>
     */
    public function waiting(): Builder
    {
        $opened = $this->last() ?? ['at' => 0, 'by' => 0, 'upto' => 0];
        $at = now()->setTimestamp($opened['at']);
        $new = $this->newcomers()->select('id');
        $others = $this->others($opened['by'])->where('email_verified_at', '<=', $at)->select('id');
        $since = DB::table('audit_log')->select('subject_id')->where('subject_type', 'user')->whereNotNull('subject_id')
            ->whereIn('action', [...Approvals::YES, 'member.unsuspend'])->where('created_at', '>', $at);

        return User::query()->where('id', '<=', $opened['upto'])->where(fn (Builder $q) => $q->whereIn('id', $new)->orWhereIn('id', $others))
            ->whereNotIn('id', $since)->whereNotIn('id', DB::table('opening_emails')->select('user_id'));
    }

    /** A link to set the first password, good for two weeks and for one time. Null where a site has passwords of its own kind. */
    public function link(User $user): ?string
    {
        $broker = Password::broker(self::BROKER);

        return $broker instanceof PasswordBroker ? route('password.reset', ['token' => $broker->createToken($user), 'email' => $user->email]) : null;
    }

    /** Whoever signed in since. */
    public function arrived(int $since): int
    {
        return $this->members()->where('last_seen_at', '>=', now()->setTimestamp($since))->count();
    }
}
