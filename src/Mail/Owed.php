<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use LogicException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Emails about someone's account: a new password, confirm your address. They're sent while the page loads. When the mail
 * server says "not now" (over its limit, or it doesn't answer), what has to be sent is written down, never the email or its link,
 * and tried again every few minutes until it's no use anymore. Digests wait as long (Console\SendDigests).
 */
final class Owed
{
    public const RESET = 'reset';

    public const CONFIRM = 'confirm';

    public const NEW_ADDRESS = 'new_address';

    public const PASSWORD_CHANGED = 'password_changed';

    public const ADDRESS_CHANGED = 'address_changed';

    /** Somebody had their password and not their code. */
    public const WRONG_CODES = 'wrong_codes';

    /** With what was done after it, one of TwoFactor's: 2fa_move. The column holds 20 characters. */
    public const TWO_FACTOR = '2fa_';

    /** Minutes. Whoever waits for a link asks again after an hour; that somebody changed their password, or how they sign in, is still news the next day. */
    private const GOOD_FOR = [self::RESET => 60, self::CONFIRM => 60, self::NEW_ADDRESS => 60, self::PASSWORD_CHANGED => 1440, self::ADDRESS_CHANGED => 1440, self::WRONG_CODES => 1440];

    /** The most seconds one run takes. */
    private const SECONDS = 20;

    public function __construct(private readonly Connection $db, private readonly Delivery $delivery, private readonly Settings $settings) {}

    /**
     * Send it now, or as soon as the mail server takes emails again. Once per member and kind, however often they ask.
     *
     * @param  string  $address  for an email that doesn't go to the address they have now
     * @param  string|null  $token  the reset link's, when it was just made
     * @param  string|null  $passkey  its name, for the email that leaves now; one that waits does without
     * @return bool whether it's done: it left, or there's nothing to wait for
     */
    public function send(User $user, string $kind, string $address = '', #[\SensitiveParameter] ?string $token = null, ?string $passkey = null): bool
    {
        if ($this->delivery->resting() || ! $this->try($user, $kind, $address, $token, passkey: $passkey)) {
            $this->db->table('mail_owed')->upsert(
                [['user_id' => $user->id, 'kind' => $kind, 'address' => $address, 'until' => now()->addMinutes(self::GOOD_FOR[$kind] ?? 1440), 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'kind', 'address'], ['until', 'updated_at']);

            return false;
        }
        if (! $this->delivery->lastFailed) { // one that waits already isn't given up for a no we got just now
            $this->db->table('mail_owed')->where(['user_id' => $user->id, 'kind' => $kind, 'address' => $address])->delete();
        }

        return true;
    }

    /**
     * Every minute while something waits, the oldest first. "Not now" stops it, and so does a no to us: a wrong password, a
     * certificate. Then everything stays, and we ask again after ten minutes, because hosts lock out whoever keeps trying. A no
     * for good to one email, or a mistake of our own in it, is reported and costs only that one.
     */
    public function run(): int
    {
        $this->db->table('mail_owed')->where('until', '<', now())->delete();
        $sent = 0;
        $started = now();
        foreach ($this->db->table('mail_owed')->orderBy('created_at')->orderBy('id')->limit(500)->get() as $row) {
            if ($this->delivery->resting() || $this->delivery->turnedAway() || $started->diffInSeconds(now()) > self::SECONDS) {
                break;
            }
            $user = User::query()->whereNull('anonymized_at')->find($row->user_id);
            try {
                if ($user !== null && ! $this->try($user, $row->kind, $row->address, at: Carbon::parse($row->updated_at))) {
                    break;
                }
                $sent++;
            } catch (Throwable $e) {
                report($e);
                if ($e instanceof TransportExceptionInterface && (WatchedTransport::refused($e) === 'us' || $this->delivery->braked())) {
                    $this->delivery->turnAway();
                    break;
                }
            }
            $this->db->table('mail_owed')->where('id', $row->id)->delete();
        }

        return $sent;
    }

    /** Whether digests let these go first. Not while the mail server turns us away: that can last, and they find out themselves. */
    public function first(): bool
    {
        return ! $this->delivery->turnedAway() && $this->waits();
    }

    public function waits(?User $user = null, string ...$kinds): bool
    {
        return $this->db->table('mail_owed')->when($user !== null, fn ($q) => $q->where('user_id', $user->id))->when($kinds !== [], fn ($q) => $q->whereIn('kind', $kinds))
            ->where('until', '>=', now())->exists();
    }

    public function count(): int
    {
        return $this->db->table('mail_owed')->where('until', '>=', now())->count();
    }

    /** What they no longer need: a link to an address they gave up, or for a password they've changed since. */
    public function forget(User $user, string ...$kinds): void
    {
        $this->db->table('mail_owed')->where('user_id', $user->id)->whereIn('kind', $kinds)->delete();
    }

    /** False when the mail server says "not now". Anything else is final: it left, nobody needs it, or trying again wouldn't help. */
    private function try(User $user, string $kind, string $address, #[\SensitiveParameter] ?string $token = null, ?Carbon $at = null, ?string $passkey = null): bool
    {
        return $this->delivery->leaves(fn () => match ($kind) {
            self::RESET => $this->reset($user, $token),
            self::CONFIRM => $user->hasVerifiedEmail() ?: $user->notify(new VerifyEmail),
            self::NEW_ADDRESS => $user->pending_email === null ?: Mail::to($user->pending_email)->send(new ConfirmNewEmail($user)),
            self::PASSWORD_CHANGED => Mail::to($user->email)->send(new PasswordChanged($user)),
            self::ADDRESS_CHANGED => Mail::to($address)->send(new EmailChanged($user)),
            self::WRONG_CODES => Mail::to($user->email)->send(new WrongCodes($user)),
            self::TWO_FACTOR.'reset' => Mail::to($user->email)->send(new TwoFactorReset($user, $at ?? now(), route('password.reset', ['token' => $this->token($user), 'email' => $user->email]))),
            self::TWO_FACTOR.'reset_file' => Mail::to($user->email)->send(new TwoFactorReset($user, $at ?? now(), null)),
            default => str_starts_with($kind, self::TWO_FACTOR) ? Mail::to($user->email)->send(new TwoFactorChanged($user, substr($kind, strlen(self::TWO_FACTOR)), $at ?? now(), $passkey)) : null,
        });
    }

    private function reset(User $user, #[\SensitiveParameter] ?string $token): void
    {
        $user->notify(new ResetPassword($token ?? $this->token($user)));
    }

    /** A new one each time: a link that couldn't be sent is never kept. */
    private function token(User $user): string
    {
        $broker = Password::broker();

        return $broker instanceof PasswordBroker ? $broker->createToken($user) : throw new LogicException('No password broker.');
    }

    /**
     * For Admin → Email, while the mail server takes nothing.
     *
     * @return array{since: Carbon, next: Carbon, said: string, answers: bool, waiting: int}|null
     */
    public function state(): ?array
    {
        $rest = $this->settings->get(Delivery::REST);

        return is_array($rest) ? ['since' => Carbon::parse($rest['since']), 'next' => Carbon::parse($rest['next']), 'said' => (string) $rest['said'], 'answers' => (bool) $rest['answers'], 'waiting' => $this->count()] : null;
    }
}
