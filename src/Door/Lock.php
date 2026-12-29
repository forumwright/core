<?php

namespace Forumwright\Door;

use Closure;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * The lock of a closed community. It hangs on the router: Laravel says which address was matched before anything of it
 * runs, and there every one gets the lock, whoever made it. An extension does nothing for it and can't forget it.
 *
 * It stands first, and Laravel's own order moves the session and the sign-in before it: so it knows who asks, and stands
 * before anything looks something up. An address without a session has nobody to let in, and is closed.
 */
final class Lock
{
    public function __construct(private readonly Door $door, private readonly Openings $openings, private readonly Settings $settings) {}

    /** While the community is open this costs one look at the settings. */
    public static function hang(RouteMatched $matched): void
    {
        $route = $matched->route;
        if (! app(Door::class)->closed() || ($route->action['middleware'][0] ?? null) === self::class) {
            return;
        }
        $route->action['middleware'] = [self::class, ...(array) ($route->action['middleware'] ?? [])];
        $route->action['excluded_middleware'] = array_values(array_diff((array) ($route->action['excluded_middleware'] ?? []), [self::class]));
        $route->computedMiddleware = null;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->hasSession() ? $request->user() : null;
        $user = $user instanceof User ? $user : null;
        if ($this->door->lets($user)) {
            return $next($request);
        }
        $route = $request->route();
        $livewire = str_ends_with((string) $route->getName(), 'livewire.update');
        $listed = $livewire ? $this->openings->hasParts($request->json('components')) : $this->openings->has($route, $this->door->waiting());
        if (! $listed && ! $this->settings->wereRead()) { // the database is away: that isn't a closed community, and nobody gets in either
            abort_if(in_array($route->getName(), [Nowhere::NAME, 'forumwright.pages.show'], true), 404); // which pages there are is in the settings: without them there's none
            DB::table('settings')->value('key'); // breaks as every page does then, with the reason for the log and the owner
            abort(500);                          // or it came back this very moment
        }
        if ($listed || (! $livewire && $this->openings->ticked($request, $this->door->waiting()))) {
            $this->door->stayOutside(true);
            try {
                $response = $next($request);
                if ($this->door->waiting()) {
                    $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
                }

                return $response;
            } finally {
                $this->door->stayOutside(false);
            }
        }

        return $this->answer($request, $user, $livewire);
    }

    /** The same for an address that exists and one that doesn't. */
    private function answer(Request $request, ?User $user, bool $livewire): Response
    {
        $home = $request->route()->getName() === 'forumwright.home' && $request->isMethodSafe();
        if ($livewire) {
            $response = response('', 419); // the page was open from before: Livewire offers to load it again, and there is the door
        } elseif ($request->expectsJson() || ! $request->isMethodSafe()) {
            $response = response()->json(['message' => __('forumwright::door.closed')], 403);
        } else {
            if ($user === null && ! $home && $request->hasSession()) {
                $request->session()->put('url.intended', $request->fullUrl()); // after signing in they land there
            }
            $response = response()->view('forumwright::door.show', [
                'why' => match (true) {
                    $user === null => 'visitor',
                    $user->isSuspended() => 'suspended', // first, as at the sign-in: also somebody who was turned away while they waited
                    ! $user->hasVerifiedEmail() => 'unconfirmed',
                    $user->awaiting_approval_at !== null => 'unapproved',
                    default => 'early',
                },
                'viewer' => $user, 'waiting' => $this->door->waiting(), 'says' => $this->door->says(), 'home' => $home,
            ], $home ? 200 : 403);
            if ($request->hasSession()) {
                $request->session()->forget('status'); // "Your email is confirmed" stood right there: not once more on the first page after they're let in
            }
        }
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Vary', 'Cookie, Accept');
        if (! $home || $this->door->waiting()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
