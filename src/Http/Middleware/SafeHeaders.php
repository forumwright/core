<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * What browsers may not do with our pages, on every answer and every host: guess at a file's type, show us inside somebody
 * else's page (where a click on theirs could be a click on ours), tell other sites which page someone came from, ask for a
 * camera in a frame, or keep a page of somebody signed in. Only what's missing is filled in: a page or an extension may be stricter. The scripts of a page are not
 * limited here: Livewire, Alpine and extensions need too much for that to protect anybody.
 *
 * Files the web server sends by itself never get here: public/.htaccess and deploy/*.conf have "nosniff" for those.
 */
final class SafeHeaders
{
    private const ALWAYS = [
        'X-Content-Type-Options' => 'nosniff',
        // Other sites learn our address, not the page. Not "same-origin": YouTube shows no video to a page that hides itself.
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        // Calls need the first three, on our own pages.
        'Permissions-Policy' => 'camera=(self), microphone=(self), display-capture=(self), geolocation=(), payment=(), usb=(), serial=(), hid=(), bluetooth=(), midi=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;
        foreach (self::ALWAYS as $name => $value) {
            if (! $headers->has($name)) {
                $headers->set($name, $value);
            }
        }
        // A page for somebody signed in isn't kept, or going back shows it to the next person at that computer, after signing out.
        // Livewire says so only on pages with one of its parts. hasUser(): nobody is looked up for this.
        if (str_starts_with(strtolower((string) $headers->get('Content-Type')), 'text/html') && ! $headers->hasCacheControlDirective('no-store') && Auth::guard('web')->hasUser()) {
            $headers->set('Cache-Control', 'no-store, private');
        }
        // What anybody may keep is nobody's: a proxy that kept it with its cookies would hand one visitor's session to the next.
        if ($headers->hasCacheControlDirective('public')) {
            foreach ($headers->getCookies() as $cookie) {
                $headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
            }
        }
        // Whoever says more about frames says it all: two different answers would close the page to everybody.
        if (str_contains(strtolower(implode(';', $headers->all('Content-Security-Policy'))), 'frame-ancestors') || $headers->has('X-Frame-Options')) {
            return $response;
        }
        $others = self::framedBy();
        $headers->set('Content-Security-Policy', 'frame-ancestors '.implode(' ', ["'self'", ...$others])."; base-uri 'self'; object-src 'none'", ! $headers->has('Content-Security-Policy'));
        if ($others === []) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN'); // for old browsers. It can't name other sites, so with those it stays away
        }

        return $response;
    }

    /**
     * FW_FRAMED_BY: the owner's other websites that may show this community in a frame.
     *
     * @return list<string>
     */
    public static function framedBy(): array
    {
        $said = preg_split('/[\s,]+/', (string) config('forumwright.framed_by'), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $out = $wrong = [];
        foreach ($said as $one) {
            // As someone copies it from the address bar: a path after it doesn't matter.
            if (preg_match('~^https://((?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9])(:\d{1,5})?(?:[/?#][^;]*)?$~i', $one, $m) === 1) {
                $out[] = 'https://'.strtolower($m[1]).($m[2] ?? '');
            } else {
                $wrong[] = $one;
            }
        }
        if ($wrong !== []) {
            try {
                if (Cache::add('framed_by.wrong:'.md5(implode(' ', $wrong)), 1, now()->addDay())) {
                    Log::warning('FW_FRAMED_BY: only addresses like https://example.com count. Ignored: '.implode(', ', $wrong));
                }
            } catch (Throwable) {
                // Without a database there may be no cache either, and the page matters more.
            }
        }

        return array_values(array_unique($out));
    }
}
