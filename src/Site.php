<?php

namespace Forumwright;

use Forumwright\Errors\ErrorPage;
use Forumwright\Errors\Number;
use Forumwright\Extensions\ExtensionManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Throwable;

/**
 * Starts a site. Everything that changes with a version is here, in core, so an update brings it along. The site's own
 * folder holds only what belongs to that site: .env, storage, extensions, and settings or addresses of its own if it has any.
 */
final class Site
{
    public static function create(string $base): Application
    {
        $web = $base.'/routes/web.php';
        $app = Application::configure(basePath: $base)
            ->withRouting(web: is_file($web) ? $web : null, health: '/up')
            ->withMiddleware(function (Middleware $middleware): void {
                // Whose X-Forwarded-* are believed is in app-config/trustedproxy.php (FW_TRUSTED_PROXIES). Without the visitor's
                // own address, everyone shares the proxy's and one person trips everyone's rate limit.
                $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
            })
            ->withExceptions(function (Exceptions $exceptions): void {
                $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
                // Every error gets its number in the log, and the page shows the same one. An extension that breaks the site while
                // it starts is off with the next request.
                $exceptions->context(fn (Throwable $e): array => ['number' => Number::of($e)]);
                $exceptions->report(function (Throwable $e): void {
                    ExtensionManager::brokeTheStart($e);
                });
                $exceptions->render(fn (Throwable $e, Request $request) => ErrorPage::answer($e, $request));
                HtmlErrorRenderer::setTemplate(Forumwright::path('resources/errors/last.php'));
            })->create();

        // Our settings first, then what the site's own config folder changes in them.
        $own = $app->configPath();
        $app->useConfigPath(Forumwright::path('app-config'));
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($own): void {
            $app->useConfigPath($own);
            if ($app->configurationIsCached()) {
                return;
            }
            foreach (glob($own.'/*.php') ?: [] as $file) {
                $name = basename($file, '.php');
                $app['config']->set($name, self::merge((array) $app['config']->get($name, []), (array) require $file));
            }
            // Laravel took these from ours just now.
            $app->detectEnvironment(fn () => $app['config']->get('app.env', 'production'));
            date_default_timezone_set($app['config']->get('app.timezone', 'UTC'));
        });

        return $app;
    }

    /**
     * What a site says wins. Settings by name are joined, level by level; a plain list is replaced as a whole, or a site could
     * never make one of ours shorter.
     *
     * @param  array<array-key, mixed>  $ours
     * @param  array<array-key, mixed>  $theirs
     * @return array<array-key, mixed>
     */
    public static function merge(array $ours, array $theirs): array
    {
        foreach ($theirs as $key => $value) {
            $was = $ours[$key] ?? null;
            $ours[$key] = is_array($value) && is_array($was) && ! array_is_list($value) && ! array_is_list($was) ? self::merge($was, $value) : $value;
        }

        return $ours;
    }
}
