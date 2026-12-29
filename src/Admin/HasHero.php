<?php

namespace Forumwright\Admin;

use Filament\Actions\Action;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * The band at the top of an admin page, a page with a view of its own as well as a resource's list. Say what stands in it, and it's
 * drawn before everything else, each time the page is, so it counts what an action on the page has just changed:
 *
 *     use HasHero;
 *
 *     protected function hero(): Hero
 *     {
 *         return new Hero(area: 'content', icon: Icons::svg('book', 28), title: 'Recipes your members share', line: 'Twelve on a page.');
 *     }
 *
 * A page that needs more in it than one button puts <x-forumwright::admin.hero> first in its own view instead.
 */
trait HasHero
{
    abstract protected function hero(): Hero;

    /** The name of the action its button opens ("create" for createAction()), with the action's own checks. */
    protected function heroButton(): ?string
    {
        return null;
    }

    /** @return array{hero: Hero, action: ?Action} for Bands, which draws it */
    #[Unexposed]
    public function band(): array
    {
        return ['hero' => $this->hero(), 'action' => $this->heroButton() === null ? null : $this->getAction($this->heroButton())];
    }
}
