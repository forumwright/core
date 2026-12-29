<?php

namespace Forumwright\Extend;

use Forumwright\Door\Openings;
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

    /** @var array<string, array{0: string, 1: bool}> */
    private array $open = [];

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

    /**
     * Every address of an extension is closed while the community is closed to visitors, and nothing has to be done for
     * it. One that must be reachable anyway (a payment service calling, a calendar app fetching) says so here, by its
     * route's name and with the reason, which the owner reads. It then has to protect what it shows by itself.
     */
    public function openWhenClosed(string $name, string $why, bool $beforeOpening = false): self
    {
        $this->open[$name] = [$why, $beforeOpening];

        return $this;
    }

    public function boot(Application $app, Extension $extension): void
    {
        foreach ($this->open as $name => [$why, $early]) {
            $app->make(Openings::class)->add($name, $why, $early, $extension->id);
        }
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
        $scratch->getRoutes()->refreshNameLookups();
        foreach (array_keys($this->open) as $name) {
            if (! $scratch->getRoutes()->hasNamedRoute($name)) {
                throw new \LogicException("openWhenClosed('{$name}'): this extension has no route of that name.");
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
            $router->group(['middleware' => array_filter([$this->middlewareGroup]), 'extension' => $extension->name], function () {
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
