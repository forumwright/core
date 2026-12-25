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

    /** @var array<class-string, string> page or resource => the extension it's from; core's and Pro's aren't here */
    public array $extensions = [];

    /**
     * @param  list<class-string>  $resources
     * @param  list<class-string>  $pages
     * @param  list<class-string>  $widgets
     */
    public function add(array $resources, array $pages, array $widgets, ?string $extension = null): void
    {
        if ($extension !== null) {
            $this->extensions += array_fill_keys([...$pages, ...$resources], $extension);
        }
        array_push($this->resources, ...$resources);
        array_push($this->pages, ...$pages);
        array_push($this->widgets, ...$widgets);
    }
}
