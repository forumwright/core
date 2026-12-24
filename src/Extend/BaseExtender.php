<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;

/** No-op both phases; extenders override the one they need. */
abstract class BaseExtender implements Extender
{
    public function register(Application $app, Extension $extension): void {}

    public function boot(Application $app, Extension $extension): void {}
}
