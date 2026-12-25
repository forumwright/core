<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Forumwright\Support\WhenMade;
use Illuminate\Contracts\Foundation\Application;

/** Translations under the extension's id: (new Locales(__DIR__.'/lang')) → __('hello::messages.wave'). */
final class Locales extends BaseExtender
{
    public function __construct(private readonly string $path, private readonly ?string $namespace = null) {}

    public function register(Application $app, Extension $extension): void
    {
        WhenMade::tell($app, 'translator', fn ($translator) => $translator->addNamespace($this->namespace ?? $extension->id, $this->path));
    }
}
