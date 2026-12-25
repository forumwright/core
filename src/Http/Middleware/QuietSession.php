<?php

namespace Forumwright\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

/**
 * Laravel's own, but quiet for what an open page asks by itself again and again (/live): the session is read each time, so
 * signed out elsewhere counts at once, and written every two minutes, enough to stay signed in and to show as here, or
 * when something in it changed.
 */
final class QuietSession extends StartSession
{
    public const EVERY = 120;

    private string $was = '';

    protected function startSession(Request $request, $session)
    {
        parent::startSession($request, $session);
        $this->was = $request->routeIs('forumwright.live') ? serialize($session->all()) : '';

        return $session;
    }

    /** Not a page anyone was on: "back" doesn't lead here. */
    protected function storeCurrentUrl(Request $request, $session): void
    {
        if (! $request->routeIs('forumwright.live')) {
            parent::storeCurrentUrl($request, $session);
        }
    }

    protected function saveSession($request): void
    {
        if ($this->was === '') {
            parent::saveSession($request);

            return;
        }
        $session = $request->session();
        if ($this->was === serialize($session->all()) && $this->keptLately($session)) {
            return;
        }
        $session->put('kept', now()->getTimestamp());
        $session->reflash(); // a message meant for the next page still waits for it
        parent::saveSession($request);
    }

    private function keptLately(Session $session): bool
    {
        // An owner may sign people out after a few minutes: then it's written more often.
        $every = min(self::EVERY, intdiv($this->getSessionLifetimeInSeconds(), 4));

        return (int) $session->get('kept', 0) > now()->getTimestamp() - $every;
    }
}
