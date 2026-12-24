<?php

namespace Forumwright\Extend;

use Forumwright\Admin\AdminRegistry;
use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;

/** Filament resources, pages and widgets in the admin: (new Admin)->resource(BadgeResource::class)->page(...). */
final class Admin extends BaseExtender
{
    /** @var list<class-string> */
    private array $resources = [];

    /** @var list<class-string> */
    private array $pages = [];

    /** @var list<class-string> */
    private array $widgets = [];

    /** @param class-string $class */
    public function resource(string $class): self
    {
        $this->resources[] = $class;

        return $this;
    }

    /** @param class-string $class */
    public function page(string $class): self
    {
        $this->pages[] = $class;

        return $this;
    }

    /** @param class-string $class */
    public function widget(string $class): self
    {
        $this->widgets[] = $class;

        return $this;
    }

    /** @return list<class-string> */
    public function pages(): array
    {
        return $this->pages;
    }

    public function register(Application $app, Extension $extension): void
    {
        $app->make(AdminRegistry::class)->add($this->resources, $this->pages, $this->widgets);
    }
}
