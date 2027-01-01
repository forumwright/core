<?php

namespace Forumwright\Access;

use Closure;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Forumwright\Mail\ConfirmNewEmail;
use Forumwright\Mail\Owed;
use Forumwright\Models\Passkey;
use Forumwright\Models\User;
use Forumwright\Notifications\Notifier;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Refused;
use Forumwright\Passkeys\Site;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A member's own two-factor sign-in. The second step is an authenticator app, a passkey, or both, with recovery codes beside
 * them; it's on as soon as there is one. on() is the only place that decides that, for every way into an account. Every change
 * asks for the password, and for a second step where one is set up (unless another one stays), and is one save of one locked row.
 */
final class TwoFactor
{
    public const MOVE = 'move';

    public const CODES = 'codes';

    public const OFF = 'off';

    public const ON = 'on';

    /** An app next to a passkey, and the app away while a passkey stays. */
    public const APP = 'app';

    public const APP_OFF = 'app_off';

    public const PASSKEY = 'passkey';

    public const PASSKEY_OFF = 'passkey_off';

    /** What takes one second step away while another stays: the password is enough. */
    private const PASSWORD_ONLY = [self::APP_OFF, self::PASSKEY_OFF];

    /** How many half minutes before and after now an authenticator's code still counts: for a clock that's a little off. */
    public const CODE_STEPS = 1;

    /** How long a new phone's key waits for its first code, and how long new recovery codes stay on the screen. */
    public const MINUTES = 10;

    /** How long the last recovery code counts for whoever just signed in with it. */
    public const LAST_MINUTES = 15;

    private const SETUP = 'two-factor.setup';

    private const ADDING = 'two-factor.passkey';

    private const SHOW = 'two-factor.codes';

    public const LAST = 'two-factor.last';

    /** For the page after signing in with a recovery code: how many are left. */
    public const LEFT = 'two-factor.left';

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AccessResolver $access,
        private readonly AuditLog $audit,
        private readonly NewPassword $passwords,
        private readonly Passkeys $passkeys,
    ) {}

    /** The one check that decides whether a member can turn it on here. (Admins always can: the admin asks them to.) */
    public function mayTurnOn(): bool
    {
        return true;
    }

    /** Does this member have a second step? */
    public function on(User $user): bool
    {
        return $this->hasApp($user) || $this->passkeys->has($user);
    }

    /** What the page about it is called. Where nobody can make a passkey and they have none, nothing speaks of them. */
    public function title(User $user): string
    {
        return __('forumwright::two_factor.title'.($this->passkeys->concern($user) ? '' : '_app'));
    }

    public function hasApp(User $user): bool
    {
        return filled($user->getRawOriginal('app_authentication_secret'));
    }

    /**
     * May this passkey go? Not while it's the last second step (that's turning it all off), or the last one that works here.
     *
     * @param  Collection<int, Passkey>|null  $theirs
     */
    public function mayRemove(User $user, Passkey $passkey, ?Collection $theirs = null): bool
    {
        $others = ($theirs ?? $this->passkeys->of($user))->where('id', '!=', $passkey->id);

        return $this->hasApp($user) || $others->contains(fn (Passkey $p) => ! $passkey->worksHere() || $p->worksHere());
    }

    private function stillMayRemove(User $row, ?Passkey $passkey): bool
    {
        $theirs = $this->passkeys->of($row);

        return $passkey !== null && $theirs->contains('id', $passkey->id) && $this->mayRemove($row, $passkey, $theirs);
    }

    /** May the app go? Only while a passkey that works on this address stays. */
    public function mayRemoveApp(User $user): bool
    {
        return $this->hasApp($user) && $this->passkeys->of($user)->contains(fn (Passkey $p) => $p->worksHere());
    }

    /** Whoever may open the admin keeps it, also while they can't get in for another reason (an email to confirm). */
    public function needed(User $user): bool
    {
        return $this->access->can($user, 'admin.access');
    }

    /** False when it was saved with an APP_KEY this site no longer has. */
    public function readable(User $user): bool
    {
        try {
            $user->getAppAuthenticationSecret();
            $user->getAppAuthenticationRecoveryCodes();

            return true;
        } catch (DecryptException) {
            return false;
        }
    }

    /** False for an account nobody knows the password of: imported with an old one that was never used here, or without any. */
    public function hasPassword(User $user): bool
    {
        return filled($user->getAuthPassword()) && $user->getRawOriginal('legacy_password') === null;
    }

    /** The first half of a move, or of turning it on: a key waits in this session, and the account stays as it is. */
    public function start(User $me, string $action, string $password, ?string $code, ?string $passkey = null): void
    {
        abort_unless($action === self::ON ? $this->mayTurnOn() && ! $this->hasApp($me) : $action === self::MOVE && $this->hasApp($me), 403);
        $action = $action === self::ON && $this->on($me) ? self::APP : $action;
        $print = $this->print($me); // before proving: if two-factor goes on meanwhile, what only the password started doesn't count
        $by = $this->prove($me, $action, $password, $code, $passkey, $used);
        session([self::SETUP => Crypt::encrypt([
            'id' => Str::random(20), 'user' => $me->id, 'action' => $action, 'by' => $by, 'used' => $used, 'secret' => self::app()->generateSecret(), 'print' => $print,
            // The same password with a new hash: saved with the new phone, it ends every other session, wherever sessions are kept.
            'password' => $action === self::MOVE ? Hash::make($password) : null, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ])]);
    }

    /**
     * What waits for the new phone's first code; null when there's nothing, it's too old, or the account changed since.
     *
     * @return array{id: string, user: int, action: string, by: string, used?: string|null, secret: string, print: string, password: string|null, until: int}|null
     */
    public function setup(User $me): ?array
    {
        /** @var array{id: string, user: int, action: string, by: string, used?: string|null, secret: string, print: string, password: string|null, until: int}|null $s */
        $s = self::opened(self::SETUP);

        return $s !== null && $s['user'] === $me->id && hash_equals($s['print'], $this->print($me)) ? $s : null;
    }

    /** Something was started here and never finished. Finishing and canceling leave nothing behind. */
    public function ranOut(): bool
    {
        return session()->has(self::SETUP) || session()->has(self::ADDING);
    }

    /** The picture a phone scans, and the same as a link. */
    public function picture(string $secret): string
    {
        return self::app()->brandName(ConfirmNewEmail::site())->generateQrCodeDataUri($secret);
    }

    public function link(User $me, string $secret): string
    {
        $site = rawurlencode(ConfirmNewEmail::site());

        return "otpauth://totp/$site:".rawurlencode($me->getAppAuthenticationHolderName())."?secret=$secret&issuer=$site";
    }

    /** The second half: the new phone shows a right code, so it takes over. False: start again, nothing changed. */
    public function confirm(User $me, string $id, string $code): bool
    {
        $s = $this->setup($me);
        if ($s === null || ! hash_equals($s['id'], $id) || ($s['action'] !== self::MOVE && ! $this->mayTurnOn())) {
            return false;
        }
        if (! self::app()->verifyCode((string) preg_replace('/\s+/', '', $code), $s['secret'], shouldPreventCodeReuse: true)) {
            throw ValidationException::withMessages(['code' => __('forumwright::two_factor.code_wrong')]);
        }
        $codes = $s['action'] === self::APP ? [] : self::app()->generateRecoveryCodes(); // next to a passkey, the codes they have stay
        $new = ['app_authentication_secret' => $s['secret']] + ($codes === [] ? [] : ['app_authentication_recovery_codes' => self::hashed($codes)]);
        if ($s['action'] === self::MOVE) {
            $new += ['password' => $s['password'], 'remember_token' => Str::random(60)];
        }

        return $this->change($me, $s['action'], $s['by'], $s['print'], $new, $codes, used: $s['used'] ?? null);
    }

    /** False: the account changed in the meantime, and nothing was done. */
    public function newCodes(User $me, string $password, ?string $code, ?string $passkey = null): bool
    {
        abort_unless($this->on($me), 403);
        $by = $this->prove($me, self::CODES, $password, $code, $passkey);
        $codes = self::app()->generateRecoveryCodes();

        return $this->change($me, self::CODES, $by, $this->print($me), ['app_authentication_recovery_codes' => self::hashed($codes)], $codes);
    }

    /** The app, every passkey and the recovery codes go. False: the account changed in the meantime, and nothing was done. */
    public function turnOff(User $me, string $password, ?string $code, ?string $passkey = null): bool
    {
        abort_unless($this->on($me) && ! $this->needed($me), 403);
        $by = $this->prove($me, self::OFF, $password, $code, $passkey);

        return $this->change($me, self::OFF, $by, $this->print($me), [
            'app_authentication_secret' => null, 'app_authentication_recovery_codes' => null,
            'password' => Hash::make($password), 'remember_token' => Str::random(60), // the same password: ends every other session
        ], also: fn (User $row) => Passkey::query()->where('user_id', $row->id)->delete());
    }

    /** The app goes and a passkey stays, so two-factor stays on. */
    public function removeApp(User $me, string $password): bool
    {
        abort_unless($this->mayRemoveApp($me), 403);
        $by = $this->prove($me, self::APP_OFF, $password, null);

        return $this->change($me, self::APP_OFF, $by, $this->print($me), ['app_authentication_secret' => null]);
    }

    /** The first half of adding a passkey: they proved themselves, and now their device may be asked. */
    public function startPasskey(User $me, string $password, ?string $code, ?string $passkey = null): void
    {
        abort_unless($this->mayTurnOn() && Site::offered(), 403);
        if ($this->passkeys->of($me)->count() >= Passkeys::MOST) {
            throw ValidationException::withMessages(['password' => __('forumwright::passkeys.most', ['count' => Passkeys::MOST])]);
        }
        $print = $this->print($me); // before proving, as in start()
        $by = $this->prove($me, self::PASSKEY, $password, $code, $passkey, $used);
        session([self::ADDING => Crypt::encrypt(['id' => Str::random(20), 'user' => $me->id, 'by' => $by, 'used' => $used, 'print' => $print, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()])]);
    }

    /** @return array{id: string, user: int, by: string, used?: string|null, print: string, until: int}|null */
    public function adding(User $me): ?array
    {
        /** @var array{id: string, user: int, by: string, used?: string|null, print: string, until: int}|null $s */
        $s = Site::offered() ? self::opened(self::ADDING) : null;

        return $s !== null && $s['user'] === $me->id && hash_equals($s['print'], $this->print($me)) ? $s : null;
    }

    /** The device made one. The first second step brings the recovery codes, in the same save. False: start again. */
    public function addPasskey(User $me, string $id, string $answer, ?string $browser): bool
    {
        $s = $this->adding($me);
        if ($s === null || ! hash_equals($s['id'], $id) || ! $this->mayTurnOn()) {
            return false;
        }
        try {
            $passkey = $this->passkeys->make($me, $answer, $browser);
        } catch (Refused $e) {
            throw ValidationException::withMessages(['passkey' => $e->getMessage()]);
        }
        $codes = $this->on($me) ? [] : self::app()->generateRecoveryCodes();
        try {
            return $this->change($me, self::PASSKEY, $s['by'], $s['print'], $codes === [] ? [] : ['app_authentication_recovery_codes' => self::hashed($codes)], $codes,
                fn () => $passkey->save(), ['passkey' => $passkey->name, 'device' => $passkey->device], $passkey, $s['used'] ?? null);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['passkey' => __('forumwright::passkeys.already')]);
        }
    }

    public function removePasskey(User $me, Passkey $passkey, string $password): bool
    {
        abort_unless($passkey->user_id === $me->id && $this->mayRemove($me, $passkey), 403);
        $by = $this->prove($me, self::PASSKEY_OFF, $password, null);

        return $this->change($me, self::PASSKEY_OFF, $by, $this->print($me), [], also: fn () => $passkey->delete(), said: ['passkey' => $passkey->name], passkey: $passkey);
    }

    public function cancel(): void
    {
        session()->forget([self::SETUP, self::ADDING]);
    }

    /**
     * New recovery codes, for the session that made them, until they're saved.
     *
     * @return list<string>
     */
    public function toSave(User $me): array
    {
        /** @var array{user: int, codes: list<string>}|null $s */
        $s = self::opened(self::SHOW);

        return $s !== null && $s['user'] === $me->id ? $s['codes'] : [];
    }

    /** Their first ones, so not "new" ones. */
    public function firstCodes(): bool
    {
        return (self::opened(self::SHOW)['first'] ?? false) === true;
    }

    public function saved(): void
    {
        session()->forget(self::SHOW);
    }

    /**
     * Someone just signed in with a recovery code. If it was the last one they have nothing left to prove themselves with, so
     * it counts once more: in this session, for a while, for a new phone or new codes. Call it once the session has its new id.
     *
     * @return int how many are left
     */
    public function signedInWithRecoveryCode(User $user): int
    {
        $user = $user->fresh() ?? $user;
        $left = count($user->getAppAuthenticationRecoveryCodes() ?? []);
        if ($this->on($user) && $left === 0) {
            session([self::LAST => ['user' => $user->id, 'session' => hash('sha256', session()->getId()), 'print' => $this->print($user), 'until' => now()->addMinutes(self::LAST_MINUTES)->getTimestamp()]]);
        }

        return $left;
    }

    /** Whether that is still so: gone after signing out, a password change, any change here, or too long. */
    public function lastCodeCounts(User $me): bool
    {
        return $this->lastCodeMinutes($me) > 0;
    }

    /** For how many more minutes; 0 when it doesn't count. */
    public function lastCodeMinutes(User $me): int
    {
        $s = session(self::LAST);
        $counts = is_array($s) && $s['user'] === $me->id && $s['until'] >= now()->getTimestamp()
            && hash_equals($s['session'], hash('sha256', session()->getId())) && hash_equals($s['print'], $this->print($me));

        return $counts ? max(1, (int) ceil(($s['until'] - now()->getTimestamp()) / 60)) : 0;
    }

    /**
     * The password first, so a wrong one never uses up a code. Then a passkey, the app's code, which works once, or a recovery
     * code, which is only looked at: it goes with the change itself.
     *
     * @param  string|null  $used  gets that recovery code, as it's stored
     * @return string what proved it, for the audit log
     */
    private function prove(User $me, string $action, string $password, ?string $code, ?string $passkey = null, ?string &$used = null): string
    {
        $used = null;
        if (! $this->hasPassword($me) || ! Hash::check($password, $me->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => __('forumwright::members.email_wrong_password')]);
        }
        if (in_array($action, self::PASSWORD_ONLY, true) || ! $this->on($me)) {
            return 'password';
        }
        $code = (string) preg_replace('/\s+/', '', (string) $code);
        if ($code === '' && blank($passkey)) {
            if ($action !== self::OFF && $this->lastCodeCounts($me)) {
                return 'last recovery code';
            }
            throw ValidationException::withMessages(['code' => __('forumwright::two_factor.code_missing'.($this->passkeys->has($me) ? '' : '_app'))]);
        }
        // Counted first, so that many at the same moment aren't all let through. Apart from the sign-in's count: whoever is in a
        // stolen session can't lock the member out with it.
        $key = 'two-factor-code:'.$me->id;
        if (RateLimiter::hit($key, 300) > 5) {
            throw ValidationException::withMessages(['code' => __('forumwright::auth.throttle', ['seconds' => max(1, RateLimiter::availableIn($key))])]);
        }
        if (filled($passkey)) {
            try {
                $this->passkeys->check((string) $passkey, Passkeys::PROVE, $me);
            } catch (Refused $e) {
                throw ValidationException::withMessages(['code' => $e->getMessage()]);
            }
            RateLimiter::clear($key);

            return 'passkey';
        }
        $isApp = $this->hasApp($me) && preg_match('/^\d{6}$/D', $code) === 1;
        $used = $isApp ? null : collect($me->getAppAuthenticationRecoveryCodes() ?? [])->first(fn (string $hash) => Hash::check($code, $hash));
        if ($isApp ? ! self::app()->verifyCode($code, (string) $me->getAppAuthenticationSecret(), shouldPreventCodeReuse: true) : $used === null) {
            throw ValidationException::withMessages(['code' => __($isApp ? 'forumwright::two_factor.code_wrong' : 'forumwright::auth.recovery_wrong')]);
        }
        RateLimiter::clear($key);

        return $isApp ? 'app' : 'recovery code';
    }

    /**
     * The one save. The row is locked and must be as it was when they proved themselves: another tab, another device, a recovery
     * code used at sign-in or a new password in between, and nothing happens.
     *
     * @param  array<string, mixed>  $new
     * @param  list<string>  $codes
     * @param  Closure(User): mixed|null  $also  what belongs to the same save
     * @param  array<string, mixed>  $said  for the audit log
     * @param  string|null  $used  the recovery code that proved it: used up here, where the others stay
     */
    private function change(User $me, string $action, string $by, string $print, array $new, array $codes = [], ?Closure $also = null, array $said = [], ?Passkey $passkey = null, ?string $used = null): bool
    {
        $done = $this->db->transaction(function () use ($me, $action, $by, $print, $new, $also, $said, $passkey, $used): ?User {
            $row = User::query()->whereKey($me->id)->lockForUpdate()->first();
            if ($row === null || ! hash_equals($print, $this->print($row))) {
                return null;
            }
            $this->access->flush(); // the role they have now, not when the page opened
            abort_if($action === self::OFF && $this->needed($row), 403);
            // Asked before, but checking the password takes a moment: another tab may have taken the other second step away since.
            if (($action === self::APP_OFF && ! $this->mayRemoveApp($row)) || ($action === self::PASSKEY_OFF && ! $this->stillMayRemove($row, $passkey))) {
                return null;
            }
            if ($used !== null) {
                $new += ['app_authentication_recovery_codes' => array_values(array_diff($row->getAppAuthenticationRecoveryCodes() ?? [], [$used]))];
            }
            $row->forceFill($new)->save();
            if ($also !== null) {
                $also($row);
            }
            $this->audit->record($row, 'user.two_factor_'.$action, 'user', $row->id, ['by' => $by] + $said);

            return $row;
        });
        if ($done === null) {
            return false;
        }
        $me->setRawAttributes($done->getAttributes(), true);
        session()->forget([self::SETUP, self::ADDING, self::LAST]);
        if (isset($new['app_authentication_recovery_codes']) || $action === self::OFF) {
            session()->forget(self::SHOW); // the ones on the screen no longer work
        }
        if ($codes !== []) {
            session([self::SHOW => Crypt::encrypt(['user' => $me->id, 'codes' => $codes, 'first' => in_array($action, [self::ON, self::PASSKEY], true), 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()])]);
        }
        if (isset($new['password'])) {
            $this->passwords->signOutOthers($me);
        }
        if ($action === self::PASSKEY && $passkey !== null) {
            self::quietly(fn () => app(Notifier::class)->passkeyAdded($me->id, $passkey->device));
        }
        self::quietly(fn () => app(Owed::class)->send($me, Owed::TWO_FACTOR.$action, passkey: $passkey?->name));

        return true;
    }

    /** It's done and the codes are on the screen: a mail server that doesn't answer mustn't hide them. */
    private static function quietly(Closure $do): void
    {
        try {
            $do();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** What the account signs in with, as it's stored: any change to it gives another print. */
    private function print(User $user): string
    {
        $row = array_map(fn (string $c) => (string) $user->getRawOriginal($c), ['app_authentication_secret', 'app_authentication_recovery_codes', 'password']);

        return hash('sha256', implode('|', [...$row, ...$this->passkeys->of($user)->pluck('credential_hash')->sort()->values()->all()]));
    }

    /** @return array<string, mixed>|null */
    private static function opened(string $key): ?array
    {
        $sealed = session($key);
        try {
            $s = is_string($sealed) ? Crypt::decrypt($sealed) : null;
        } catch (DecryptException) {
            $s = null;
        }

        return is_array($s) && $s['until'] >= now()->getTimestamp() ? $s : null;
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private static function hashed(array $codes): array
    {
        return array_map(fn (string $c) => Hash::make($c), $codes);
    }

    private static function app(): AppAuthentication
    {
        return AppAuthentication::make()->recoverable();
    }
}
