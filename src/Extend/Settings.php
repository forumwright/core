<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Forumwright\Settings\Settings as Store;
use Illuminate\Contracts\Foundation\Application;

/**
 * Setting defaults: (new Settings)->default('maker-hello.greeting', 'Hi'). Read with app(\Forumwright\Settings\Settings::class)->get('maker-hello.greeting').
 * Begin every key with your extension's id and a dot: those go when the owner removes it with everything it saved.
 */
final class Settings extends BaseExtender
{
    /** @var array<string, mixed> */
    private array $defaults = [];

    public function default(string $key, mixed $value): self
    {
        $this->defaults[$key] = $value;

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        $store = $app->make(Store::class);
        foreach ($this->defaults as $key => $value) {
            $store->default($key, $value);
        }
    }
}
