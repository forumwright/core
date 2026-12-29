<?php

namespace Forumwright\Door;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

/**
 * The last address: it catches what no other one knows, so that the lock of a closed community stands before that too, and
 * somebody outside can't tell what exists. Past the lock, or while the community is open, it says what Laravel would have said:
 * wrong method, or not found. It does that before a session starts, so a crawler trying addresses costs what it did without it.
 */
final class Nowhere
{
    public const NAME = 'forumwright.nowhere';

    public const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(private readonly Router $router) {}

    public function handle(Request $request): never
    {
        // The router's own matcher, with a copy of the request for each method: with the routes cached that's quick, and going
        // through all of them isn't.
        $others = [];
        foreach (array_diff(self::METHODS, [$request->isMethod('HEAD') ? 'GET' : $request->method()]) as $method) {
            $copy = $request->duplicate();
            $copy->setMethod($method);
            if (! $this->router->getRoutes()->match($copy)->isFallback) {
                $others[] = $method;
            }
        }
        if ($others !== []) {
            throw new MethodNotAllowedHttpException($others);
        }
        abort(404);
    }
}
