<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Access\PasswordGuesses;
use Forumwright\Access\WayIn;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Notes when a signed-in member was last here: one small write per member every two minutes at most. And whoever may no longer be here goes. */
final class TouchLastSeen
{
    public const EVERY = 120;

    /** What still answers somebody suspended who is signed in: their data to take along or erase, signing out, and an invitation's page, which says it to them. */
    private const STILL_THEIRS = ['forumwright.settings.data', 'forumwright.settings.data.*', 'logout', 'forumwright.invite'];

    public function __construct(private readonly PasswordGuesses $guesses, private readonly WayIn $door) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // Erased, suspended or turned away while signed in somewhere: out at their next page, wherever sessions are kept, and
        // "keep me signed in" with it. What's left to somebody suspended is their own data, which the door leads to.
        if ($user instanceof User && $this->door->barred($user) && ($user->anonymized_at !== null || ! $request->routeIs(...self::STILL_THEIRS))) {
            $why = $this->door->why($user);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($user->anonymized_at !== null) {
                return redirect('/');
            }

            return $request->expectsJson() ? response()->json(['message' => $why], 401) : redirect()->route('login')->with('status', $why);
        }
        // Signed out everywhere since this browser signed in: the same, for a session that isn't a row somebody could delete.
        // Somebody suspended keeps the way to their own data, as above.
        if ($user instanceof User && ! $this->door->barred($user) && $this->door->signedOut($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $why = __('forumwright::auth.signed_out_everywhere');

            return $request->expectsJson() ? response()->json(['message' => $why], 401) : redirect()->route('login')->with('status', $why);
        }
        $response = $next($request);
        $user = $request->user();
        // Signed in since before that cookie existed, or with a new password: once, and never on a page someone else may be shown.
        if ($user instanceof User && $user->anonymized_at === null && ! $response->headers->hasCacheControlDirective('public') && ! Cookie::hasQueued(PasswordGuesses::COOKIE) && ! $this->guesses->knows($user)) {
            $response->headers->setCookie($this->guesses->remember($user));
        }
        $due = now()->subSeconds(self::EVERY);
        if ($user instanceof User && $user->anonymized_at === null && ($user->last_seen_at === null || $user->last_seen_at <= $due)) {
            DB::table('users')->where('id', $user->id)->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<=', $due))->update(['last_seen_at' => now()]);
        }

        return $response;
    }
}
