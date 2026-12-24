<?php

namespace Forumwright\Members;

use Forumwright\Access\AuditLog;
use Forumwright\Mail\ConfirmNewEmail;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\EmailChanged;
use Forumwright\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Changing the address a member signs in with: by themself (they open a link at the new one), or by staff. */
final class EmailAddress
{
    public function __construct(private readonly Delivery $delivery, private readonly AuditLog $audit) {}

    /** @return bool whether the link could be sent */
    public function ask(User $user, string $email): bool
    {
        $email = $this->valid($user, $email);
        if (! $user->hasVerifiedEmail()) {
            // Nothing to protect yet: the mistyped address goes, and the usual confirmation goes to the right one.
            $this->put($user, $email, confirmed: false);
            $user->sendEmailVerificationNotification();
        } else {
            $user->forceFill(['pending_email' => $email])->save();
            Mail::to($email)->send(new ConfirmNewEmail($user));
        }

        return ! $this->delivery->lastFailed;
    }

    /** They opened the link. */
    public function confirm(User $user): void
    {
        $email = $this->valid($user, (string) $user->pending_email);
        [$old, $reach] = [$user->email, $user->email_problem !== 'gone'];
        $this->put($user, $email, confirmed: true);
        if ($reach) {
            Mail::to($old)->send(new EmailChanged($user));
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
            Mail::to($old)->send(new EmailChanged($user));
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
    }
}
