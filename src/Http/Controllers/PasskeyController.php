<?php

namespace Forumwright\Http\Controllers;

use Filament\Facades\Filament;
use Forumwright\Access\SecondStepTries;
use Forumwright\Access\WayIn;
use Forumwright\Models\User;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Refused;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;

/** Signing in with a passkey: instead of the password, or after it. */
final class PasskeyController extends Controller
{
    public function __construct(private readonly Passkeys $passkeys, private readonly WayIn $door) {}

    /** What the browser asks the person's device for. */
    public function ask(Request $request): JsonResponse
    {
        abort_unless($this->passkeys->inUse(), 404);
        if (! $request->boolean('step')) {
            return self::answer($this->passkeys->ask(Passkeys::SIGN_IN));
        }
        $user = $this->door->waiting();

        return $user === null ? self::no(__('forumwright::auth.code_late')) : self::answer($this->passkeys->ask(Passkeys::STEP, $user));
    }

    public function signIn(Request $request): JsonResponse
    {
        abort_unless($this->passkeys->inUse(), 404);
        $answer = (string) $request->string('answer');

        return $request->boolean('step') ? $this->afterPassword($answer) : $this->alone($answer, $request->boolean('remember'), $request->boolean('admin'));
    }

    private function alone(string $answer, bool $remember, bool $admin): JsonResponse
    {
        try {
            $user = User::query()->findOrFail($this->passkeys->check($answer, Passkeys::SIGN_IN)->user_id);
        } catch (Refused $e) {
            return self::no($e->getMessage());
        }
        if ($this->door->barred($user)) {
            return self::no($this->door->why($user));
        }
        $url = $this->door->enter($user, $remember);

        return self::answer(['url' => $admin ? ($user->canAccessPanel(Filament::getPanel('admin')) ? url('/admin') : route('forumwright.home')) : $url]);
    }

    /** Counted together with the codes: five tries for the second step, whatever it is. */
    private function afterPassword(string $answer): JsonResponse
    {
        $user = $this->door->waiting();
        if ($user === null) {
            return self::no(__('forumwright::auth.code_late'));
        }
        $tries = app(SecondStepTries::class);
        if (($wait = $tries->waits($user)) !== null) {
            return self::no($wait);
        }
        $key = 'login-code:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout(request()));

            return self::no(__('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)]));
        }
        RateLimiter::hit($key, 300);
        try {
            $this->passkeys->check($answer, Passkeys::STEP, $user);
        } catch (Refused $e) {
            $tries->wrong($user);

            return self::no($e->getMessage());
        }
        RateLimiter::clear($key);
        $tries->clear($user);

        return self::answer(['url' => $this->door->afterWaiting($user)]);
    }

    /** @param array<string, mixed> $data */
    public static function answer(array $data): JsonResponse
    {
        return response()->json($data, 200, ['Cache-Control' => 'no-store, private']);
    }

    private static function no(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422, ['Cache-Control' => 'no-store, private']);
    }
}
