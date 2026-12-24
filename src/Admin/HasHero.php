<?php

namespace Forumwright\Admin;

use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;

/** The hero on a resource's list page. Its button opens one of the page's own actions, with the action's own checks. */
trait HasHero
{
    abstract protected function hero(): Hero;

    /** The name of the action its button opens ("create" for createAction()). */
    protected function heroButton(): ?string
    {
        return null;
    }

    public function content(Schema $schema): Schema
    {
        $list = parent::content($schema)->getComponents(withHidden: true);

        // Made when it's drawn, so it counts what an action on this page has just changed.
        return $schema->components([Html::make(fn (): string => view('forumwright::admin.list-hero', [
            'hero' => $this->hero(), 'action' => $this->heroButton() === null ? null : $this->getAction($this->heroButton()),
        ])->render()), ...$list]);
    }
}
