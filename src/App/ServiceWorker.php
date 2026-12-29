<?php

namespace Forumwright\App;

/**
 * The installed app's service worker, built from parts like Flarum 2.1's: Forumwright's own (the offline page)
 * plus any script a plugin adds with add(), loaded with importScripts(). Served at /sw so it covers the whole site.
 */
final class ServiceWorker
{
    /** @var list<string> */
    private array $parts = [];

    /**
     * A plugin's own worker script (same site), e.g. for push notifications. Put something behind it that changes with the
     * script ("/acme/worker?" and a short hash of it): only then does every browser get a changed one for sure.
     */
    public function add(string $url): void
    {
        if (! in_array($url, $this->parts, true)) {
            $this->parts[] = $url;
        }
    }

    /**
     * Where pages register it: with a short hash of the script, so a changed one has a new address and every browser gets it with
     * the next page. The address alone has to do it: once it has changed, Safari 27.2 never looks for a new script there by itself
     * again, and went on with a worker from days ago (it had been /sw.js, then /sw).
     */
    public function address(): string
    {
        return '/sw?'.substr(hash('xxh128', $this->script()), 0, 12);
    }

    public function script(): string
    {
        $imports = $this->parts === [] ? '' : 'importScripts('.implode(', ', array_map(fn ($u) => json_encode($u, JSON_UNESCAPED_SLASHES), $this->parts)).");\n";

        return $imports.<<<'JS'
// Forumwright's service worker: the installed app opens even with no connection, on a friendly offline page.
// Pages themselves are never kept (a signed-in page is only ever shown fresh); only the offline page is. Same
// approach as Flarum core's offline page worker: navigation preload, so the worker never slows a page down.
const CACHE = 'fw-offline-v2';
const OFFLINE = '/offline';
const SKIP = ['/admin', '/livewire', '/broadcasting', '/app'];
const CLOCK = '/offline?clock';
const MINUTE = 60000;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(Promise.all([
        caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith('fw-') && key !== CACHE).map((key) => caches.delete(key)))),
        self.registration.navigationPreload?.enable(),
    ]));
});

// Going back, a browser may answer from a copy it kept, however old: Safari showed one from days ago, whose stylesheet was long gone,
// and doesn't tell the worker that somebody went back. So an answer that was sent more than a minute ago is asked for anew. On a device
// whose clock is wrong every answer looks old: how far it is off is noted the first time, and then no page is asked for twice.
const fresh = async (request, response) => {
    const sent = Date.parse(response?.headers?.get('date'));
    if (!(Date.now() - sent > MINUTE)) return response;
    const cache = await caches.open(CACHE);
    const off = Number(await cache.match(CLOCK).then((noted) => noted?.text()) ?? NaN);
    if (Math.abs(Date.now() - sent - off) < MINUTE) return response;
    const anew = await fetch(request, { cache: 'reload' });
    const now = Date.parse(anew.headers.get('date'));
    if (now) await cache.put(CLOCK, new Response(String(Date.now() - now)));
    return anew;
};

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.mode !== 'navigate' || request.method !== 'GET') return;
    const path = new URL(request.url).pathname;
    // The browser has asked for the page already (preload). Leave its answer unused and it asks again: every admin page twice, and
    // what's shown only once ("Saved.") would go to the copy nobody sees.
    const page = Promise.resolve(event.preloadResponse).then((response) => response || fetch(request)).then((response) => fresh(request, response));
    if (SKIP.some((skip) => path === skip || path.startsWith(skip + '/'))) return event.respondWith(page);
    event.respondWith(
        page.catch(() => caches.match(OFFLINE, { cacheName: CACHE }).then((response) => response || Response.error())),
    );
});

JS;
    }
}
