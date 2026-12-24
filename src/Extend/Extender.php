<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;

/**
 * One unit of an extension's extend.php. register() runs while providers register (bindings only);
 * boot() runs once everything is registered. Both run inside the registry's isolation, so a throw
 * switches the extension off instead of taking the site down.
 */
interface Extender
{
    public function register(Application $app, Extension $extension): void;

    public function boot(Application $app, Extension $extension): void;
}
