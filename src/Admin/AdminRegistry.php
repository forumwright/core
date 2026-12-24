<?php

namespace Forumwright\Admin;

/** What extensions add to the Filament admin; ForumwrightPlugin hands it to the panel. */
final class AdminRegistry
{
    /** @var list<class-string> */
    public array $resources = [];

    /** @var list<class-string> */
    public array $pages = [];

    /** @var list<class-string> */
    public array $widgets = [];

    /**
     * @param  list<class-string>  $resources
     * @param  list<class-string>  $pages
     * @param  list<class-string>  $widgets
     */
    public function add(array $resources, array $pages, array $widgets): void
    {
        array_push($this->resources, ...$resources);
        array_push($this->pages, ...$pages);
        array_push($this->widgets, ...$widgets);
    }
}
