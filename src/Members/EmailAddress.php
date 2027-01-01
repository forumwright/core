<?php

namespace Forumwright\Members;

use Forumwright\Access\AuditLog;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\Owed;
use Forumwright\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Changing the address a member signs in with: by themself (they open a link at the new one), or by staff. */
final class EmailAddress
{
    public function __construct(private readonly Delivery $delivery, private readonly AuditLog $audit, private readonly Owed $owed) {}

    /** @return bool whether the link could be sent */
    public function ask(User $user, string $email): bool
    {
        // "Has an account already" is said five times an hour: enough for a mistake, too few to ask it of address after address.
        $key = 'email-taken:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        try {
            $email = $this->valid($user, $email);
        } catch (ValidationException $e) {
            if (isset($e->validator->failed()['email']['Unique'])) {
                RateLimiter::hit($key, 3600);
            }
            throw $e;
        }
        if (! $user->hasVerifiedEmail()) {
            // Nothing to protect yet: the mistyped address goes, and the usual confirmation goes to the right one.
            $this->put($user, $email, confirmed: false);
            $user->sendEmailVerificationNotification();
        } else {
            $user->forceFill(['pending_email' => $email])->save();
            $this->owed->send($user, Owed::NEW_ADDRESS);
        }

        return ! $this->delivery->lastFailed && ! $this->owed->waits($user, Owed::CONFIRM, Owed::NEW_ADDRESS);
    }

    /** They opened the link. */
    public function confirm(User $user): void
    {
        $email = $this->valid($user, (string) $user->pending_email);
        [$old, $reach] = [$user->email, $user->email_problem !== 'gone'];
        $this->put($user, $email, confirmed: true);
        if ($reach) {
            $this->owed->send($user, Owed::ADDRESS_CHANGED, $old);
        }
    }

    /** Staff set it for someone who can't sign in any more. The new address still has to be confirmed. */
    public function set(User $actor, User $user, string $email): void
    {
        $email = $this->valid($user, $email);
        [$old, $reach] = [$user->email, $user->email_problem !== 'gone' && $user->hasVerifiedEmail()];
        $this->put($user, $email, confirmed: false);
        $this->audit->record($actor, 'member.email_change', 'user', $user->id);
        $user->sendEmailVerificationNotification();
        if ($reach) {
            $this->owed->send($user, Owed::ADDRESS_CHANGED, $old);
        }
    }

    private function valid(User $user, string $email): string
    {
        $email = Str::lower(trim($email));
        if ($email === $user->email) {
            throw ValidationException::withMessages(['email' => __('forumwright::members.email_same')]);
        }
        Validator::make(['email' => $email], ['email' => ['required', 'string', 'email:strict', 'max:255', 'unique:users,email']])->validate();

        return $email;
    }

    private function put(User $user, string $email, bool $confirmed): void
    {
        $old = $user->email;
        try {
            $user->forceFill(['email' => $email, 'email_verified_at' => $confirmed ? now() : null])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'email'])]);
        }
        // A reset link already sent to the old address stops working with it.
        DB::table('password_reset_tokens')->where('email', $old)->delete();
        $this->owed->forget($user, Owed::RESET, Owed::CONFIRM, Owed::NEW_ADDRESS);
        DB::table('opening_tokens')->where('email', $old)->delete();
    }
}
