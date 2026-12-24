<?php

namespace Forumwright\Import;

use Forumwright\Mail\ImportInvite;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

/** Sends the invites 100 at a time, a minute apart, so a big import doesn't flood the mail server. */
final class SendImportInvites implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const BATCH = 100;

    public function __construct(public readonly string $source) {}

    public function handle(): void
    {
        $users = ImportInvites::waiting($this->source)->orderBy('id')->limit(self::BATCH)->get();
        foreach ($users as $user) {
            // Recorded first: a mail error never means a second email later.
            if (DB::table('import_invites')->insertOrIgnore(['user_id' => $user->id, 'source' => $this->source, 'sent_at' => now()]) === 0) {
                continue;
            }
            $broker = Password::broker();
            if (! $broker instanceof PasswordBroker) {
                return; // a custom broker without tokens: the "Forgot password" page still works for them
            }
            $token = $broker->createToken($user);
            Mail::to($user->email)->send(new ImportInvite($user, route('password.reset', ['token' => $token, 'email' => $user->email])));
        }
        if ($users->count() === self::BATCH) {
            self::dispatch($this->source)->delay(now()->addMinute());
        }
    }
}
