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

    /** A plugin's own worker script (same site), e.g. for push notifications. */
    public function add(string $url): void
    {
        if (! in_array($url, $this->parts, true)) {
            $this->parts[] = $url;
        }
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

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' }))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(Promise.all([
        caches.keys().then((keys) => Promise.all(keys.filter((key) => key.startsWith('fw-') && key !== CACHE).map((key) => caches.delete(key)))),
        self.registration.navigationPreload?.enable(),
    ]));
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.mode !== 'navigate' || request.method !== 'GET') return;
    const path = new URL(request.url).pathname;
    // The browser has asked for the page already (preload). Leave its answer unused and it asks again: every admin page twice, and
    // what's shown only once ("Saved.") would go to the copy nobody sees.
    const page = Promise.resolve(event.preloadResponse).then((response) => response || fetch(request));
    if (SKIP.some((skip) => path === skip || path.startsWith(skip + '/'))) return event.respondWith(page);
    event.respondWith(
        page.catch(() => caches.match(OFFLINE, { cacheName: CACHE }).then((response) => response || Response.error())),
    );
});

JS;
    }
}
