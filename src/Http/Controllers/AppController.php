<?php

namespace Forumwright\Http\Controllers;

use Forumwright\App\HomeScreen;
use Forumwright\App\ServiceWorker;
use Forumwright\Settings\Settings;
use Forumwright\Settings\ShareImage;
use Forumwright\Settings\Theme;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

/** The installed app: what home screens read (the manifest), and the page shown with no connection. */
final class AppController extends Controller
{
    public function manifest(Settings $settings, HomeScreen $app, Theme $theme): JsonResponse
    {
        $name = (string) $settings->get('site.name', config('app.name'));
        $description = (string) $settings->get('site.description', '');

        return response()->json(array_filter([
            'id' => '/',
            'name' => $name,
            'short_name' => Str::limit($name, 12, ''),
            'description' => $description !== '' ? Str::limit($description, 200) : null,
            'lang' => str_replace('_', '-', app()->getLocale()),
            'start_url' => '/?source=app',
            'scope' => '/',
            // Switched off in the admin: it still installs, but opens in the browser.
            'display' => $app->enabled() ? 'standalone' : 'browser',
            'background_color' => $app->background(),
            'theme_color' => $theme->themeColor(false),
            'icons' => [
                ['src' => $theme->icon(192), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $theme->icon(512), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $theme->icon('maskable'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ]), 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    /** An iPhone or iPad splash screen ("1290x2796" or "1290x2796-dark"). */
    public function splash(string $size, HomeScreen $app): Response
    {
        preg_match('/^(\d{3,4})x(\d{3,4})(-dark)?$/', $size, $m);
        $png = $m ? $app->splash((int) $m[1], (int) $m[2], isset($m[3])) : null;
        abort_if($png === null, 404);

        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public function shareImage(ShareImage $image): Response
    {
        return response($image->generated(), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** The service worker; while the app is switched off, one that removes itself. */
    public function worker(HomeScreen $app, ServiceWorker $worker): Response
    {
        $script = $app->enabled() ? $worker->script()
            : "self.addEventListener('install', () => self.skipWaiting());\nself.addEventListener('activate', () => self.registration.unregister());\n";

        return response($script, 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-cache', 'Service-Worker-Allowed' => '/']);
    }

    public function offline(Settings $settings): Response
    {
        return response()->view('forumwright::app.offline', ['siteName' => (string) $settings->get('site.name', config('app.name'))])
            ->header('Cache-Control', 'no-cache');
    }
}
