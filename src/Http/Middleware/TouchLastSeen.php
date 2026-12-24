<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Access\PasswordGuesses;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Notes when a signed-in member was last here: one small write per member every two minutes at most. */
final class TouchLastSeen
{
    public const EVERY = 120;

    public function __construct(private readonly PasswordGuesses $guesses) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->anonymized_at !== null) { // erased while signed in somewhere else
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect('/');
        }
        $response = $next($request);
        $user = $request->user();
        // Signed in since before that cookie existed, or with a new password: once, and never on a page someone else may be shown.
        if ($user instanceof User && $user->anonymized_at === null && ! $response->headers->hasCacheControlDirective('public') && ! Cookie::hasQueued(PasswordGuesses::COOKIE) && ! $this->guesses->knows($user)) {
            $response->headers->setCookie($this->guesses->remember($user));
        }
        if ($user instanceof User && $user->anonymized_at === null && Cache::add('forumwright:seen:'.$user->id, 1, self::EVERY)) {
            DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()]);
        }

        return $response;
    }
}
