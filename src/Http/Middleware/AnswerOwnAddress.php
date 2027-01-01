<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Door\Door;
use Forumwright\Http\Controllers\PageController;
use Forumwright\Http\Controllers\SeoController;
use Forumwright\Models\Page;
use Forumwright\Pages\OwnAddress;
use Forumwright\Pages\Pages;
use Forumwright\Support\SiteAddress;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * An address that belongs to one built page (Pages\OwnAddress). It's answered here, before any route: no session, no cookie,
 * nobody signed in, the same page for everybody. The rest of the site isn't there, and a closed community doesn't close it.
 */
final class AnswerOwnAddress
{
    /** Its length, on the page and nothing else: a web server that keeps a copy knows a real one by it. */
    public const MARK = 'X-Fw-Page';

    public function __construct(private readonly OwnAddress $own, private readonly Door $door) {}

    public function handle(Request $request, Closure $next): Response
    {
        $origin = $this->own->asked($request);
        if ($origin === null) {
            $meant = $this->own->meant($request);

            return $meant === null ? $next($request) : new RedirectResponse($meant.$request->getRequestUri(), $request->isMethodSafe() ? 301 : 308, ['Cache-Control' => 'no-cache']);
        }
        $path = $request->getPathInfo();
        $own = $request->isMethodSafe() ? $this->own->at($origin, $path) : null;
        $html = $own === null ? null : $this->there($origin, fn (PageController $pages): ?View => $pages->elsewhere($origin, $own));
        if ($html === null) {
            return $this->otherwise($request, $origin, $path, $own !== null);
        }

        return $this->answer($origin, $html, 200, [self::MARK => (string) strlen($html), 'Cache-Control' => 'no-cache']);
    }

    /** No page stands here: the two lists search engines ask for, where it went, or a page that says so. */
    private function otherwise(Request $request, string $origin, string $path, bool $down): Response
    {
        $plain = ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];
        if (! $request->isMethodSafe()) {
            return new Response("Not found\n", 404, $plain);
        }
        if ($path === '/robots.txt') {
            return new Response(config('forumwright.indexing') ? "User-agent: *\nDisallow:\n\nSitemap: {$origin}/sitemap.xml\n" : "User-agent: *\nDisallow: /\n", 200, $plain);
        }
        if ($path === '/sitemap.xml') {
            return app(SeoController::class)->elsewhere($origin);
        }
        if (strlen($path) > 1 && str_ends_with($path, '/') && $this->own->at($origin, rtrim($path, '/')) !== null) {
            return new RedirectResponse($origin.rtrim($path, '/'), 301);
        }
        // Whoever keeps copies of these pages (a web server in front) may only let go of one when it says so here: an outage never does.
        $was = $this->own->was($origin, $path);
        $marked = $path !== '/' && ($down || $was !== null) ? [self::MARK => 'gone'] : [];
        $now = $was === null ? null : Page::query()->whereNotNull('published_at')->where('audience', 'everyone')->find($was, ['id', 'kind', 'slug']);
        if ($now !== null) {
            $to = $this->own->of($now->id);

            // For good only when it has another address of its own: one that was taken away may come back.
            return new RedirectResponse($to === null ? SiteAddress::root().'/'.$now->slug : $now->url(), $to === null ? 302 : 301, $marked + ['Cache-Control' => 'no-cache']);
        }
        if (preg_match('~^/[\p{L}\p{N}-]{1,100}$~u', rawurldecode($path)) !== 1) {
            return new Response("Not found\n", 404, $plain); // what machines try
        }

        return $this->answer($origin, (string) $this->there($origin, fn (PageController $pages): View => $pages->nowhere($origin)), 404, $marked + ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** @param array<string, string> $with */
    private function answer(string $origin, string $html, int $status, array $with): Response
    {
        $home = SiteAddress::root();

        // Symfony's own Response, not Laravel's: Livewire puts its script behind every page of that kind, and here the rules forbid it and the
        // length is said already.
        return new Response($html, $status, $with + [
            'Content-Type' => 'text/html; charset=utf-8', 'Content-Length' => (string) strlen($html),
            // No script that isn't one of ours, and nothing in the page itself: whoever smuggled one in gets nowhere.
            'Content-Security-Policy' => "default-src 'none'; script-src {$origin}/build/; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data: {$home}; media-src 'self' {$home}; connect-src 'self' {$home}; frame-src https:; manifest-src 'self'; form-action 'self' {$home}; base-uri 'none'; object-src 'none'; frame-ancestors 'none'",
            'X-Frame-Options' => 'DENY', 'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
        ]);
    }

    /**
     * Links lead to the community, files come from here.
     *
     * @param  Closure(PageController): ?View  $draw
     */
    private function there(string $origin, Closure $draw): ?string
    {
        $guard = Auth::getDefaultDriver();
        Pages::asVisitor();
        $this->door->stayOutside($this->door->closed());
        SiteAddress::start();
        URL::useAssetOrigin($origin);
        try {
            return $draw(app(PageController::class))?->render();
        } finally {
            URL::useAssetOrigin(null);
            SiteAddress::stop();
            $this->door->stayOutside(false);
            Auth::shouldUse($guard);
        }
    }
}
