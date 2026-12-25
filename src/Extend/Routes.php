<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Illuminate\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

/**
 * Adds routes. (new Routes('web'))->file(__DIR__.'/routes/web.php') or ->add(fn () => Route::get(...)).
 * A path ending in an asset extension (.js .css .png …) is refused: nginx serves those from disk and the
 * route would never be reached.
 */
final class Routes extends BaseExtender
{
    private const ASSET = '/\.(js|mjs|css|map|png|jpe?g|gif|svg|webp|avif|ico|woff2?|ttf|txt|xml|json)$/i';

    /** @var list<string> */
    private array $files = [];

    /** @var list<\Closure> */
    private array $closures = [];

    public function __construct(private readonly string $middlewareGroup = 'web') {}

    public function file(string $path): self
    {
        $this->files[] = $path;

        return $this;
    }

    public function add(\Closure $define): self
    {
        $this->closures[] = $define;

        return $this;
    }

    public function boot(Application $app, Extension $extension): void
    {
        if ($app->routesAreCached()) {
            return;
        }
        // Check on a scratch router first, so a refused route never reaches the real one.
        $scratch = new Router($app['events'], $app instanceof Container ? $app : null);
        $this->define($scratch, $extension);
        foreach ($scratch->getRoutes()->getRoutes() as $route) {
            if (preg_match(self::ASSET, $route->uri())) {
                throw new \LogicException("Route /{$route->uri()} ends in an asset extension; web servers serve those from disk, so it would never run.");
            }
        }
        $this->define($app['router'], $extension);
        $app['router']->getRoutes()->refreshNameLookups();
    }

    private function define(Router $router, Extension $extension): void
    {
        $previous = Route::getFacadeRoot();
        Route::swap($router);
        try {
            // Its name stays with the route, so the admin can say whose an address is.
            $router->group(['middleware' => $this->middlewareGroup, 'extension' => $extension->name], function () {
                foreach ($this->files as $file) {
                    require $file;
                }
                foreach ($this->closures as $define) {
                    $define();
                }
            });
        } finally {
            Route::swap($previous);
        }
    }
}
