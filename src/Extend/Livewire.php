<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;
use Livewire\Livewire as LivewireManager;

/** Registers Livewire components: (new Livewire)->component('hello-wave', Wave::class). */
final class Livewire extends BaseExtender
{
    /** @var array<string, class-string> */
    private array $components = [];

    /** @param class-string $class */
    public function component(string $name, string $class): self
    {
        $this->components[$name] = $class;

        return $this;
    }

    public function boot(Application $app, Extension $extension): void
    {
        foreach ($this->components as $name => $class) {
            LivewireManager::component($name, $class);
        }
    }
}
