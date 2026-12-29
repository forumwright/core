<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel's own, but quiet for what isn't a page: a picture, an answer to a script, what an open page asks by itself again
 * and again (/live). A message meant for the next page ("Saved.") still waits for it, and "back" doesn't lead there. The
 * session is read each time, so signed out elsewhere counts at once, and written every two minutes, enough to stay signed
 * in and to show as here, or when something in it changed.
 */
final class QuietSession extends StartSession
{
    public const EVERY = 120;

    /** Pieces of a page that a script fetches: HTML, but nobody is on them. */
    private const PIECES = ['forumwright.live.replies', 'forumwright.notifications.latest', 'forumwright.settings.time-zone'];

    private string $was = '';

    private ?Response $answer = null;

    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        return parent::handleStatefulRequest($request, $session, fn (Request $request) => $this->answer = $next($request));
    }

    protected function startSession(Request $request, $session)
    {
        parent::startSession($request, $session);
        $this->was = self::now($session);

        return $session;
    }

    protected function storeCurrentUrl(Request $request, $session): void
    {
        if ($this->isPage($request) || $this->answer?->isRedirection()) {
            parent::storeCurrentUrl($request, $session);
        }
    }

    protected function saveSession($request): void
    {
        $session = $request->session();
        if (! $this->isPage($request)) {
            if ($this->was === self::now($session) && $this->keptLately($session)) {
                return;
            }
            $session->put('kept', now()->getTimestamp());
            $session->reflash();
        }
        parent::saveSession($request);
    }

    /** Did somebody get to see a page? A form's answer that leads on is as good as one: what it had to say comes with it. */
    private function isPage(Request $request): bool
    {
        if ($this->answer === null) {
            return true;
        }
        if ($this->answer->isRedirection()) {
            return ! $request->isMethodSafe();
        }

        return $this->answer->getStatusCode() < 400 && ! $this->answer->isEmpty() && ! $request->isMethod('HEAD') && ! $request->routeIs(...self::PIECES)
            && str_starts_with((string) $this->answer->headers->get('Content-Type', 'text/html'), 'text/html');
    }

    private static function now(Session $session): string
    {
        return $session->getId().serialize($session->all());
    }

    private function keptLately(Session $session): bool
    {
        // An owner may sign people out after a few minutes: then it's written more often.
        $every = min(self::EVERY, intdiv($this->getSessionLifetimeInSeconds(), 4));

        return (int) $session->get('kept', 0) > now()->getTimestamp() - $every;
    }
}
