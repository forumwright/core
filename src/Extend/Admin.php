<?php

namespace Forumwright\Extend;

use Forumwright\Admin\AdminRegistry;
use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;

/**
 * Filament resources, pages and widgets in the admin: (new Admin)->resource(BadgeResource::class)->page(...).
 *
 * They aren't in the side menu, which stays the community's own. The Extensions page has a Settings button for them, which opens the
 * first one; the others with a navigation item are tabs at its top. $navigationLabel is the tab's name. Only staff who can't open the
 * Extensions page have them in the menu, with $navigationIcon and $navigationSort.
 *
 * getNavigationBadge() is for what waits for somebody, not for how many there are: it stands on the extension's row, puts it first in
 * the list, and counts in the number at "Extensions".
 */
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

    public function register(Application $app, Extension $extension): void
    {
        $app->make(AdminRegistry::class)->add($this->resources, $this->pages, $this->widgets, $extension->id);
    }
}
