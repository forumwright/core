<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Forumwright\Uploads\Taken;
use Illuminate\Contracts\Foundation\Application;

/**
 * Members upload pictures. A Livewire component of your own that takes something else from them says so:
 *
 * (new Uploads)->component(Apply::class, kinds: ['pdf'], mb: 5)
 *
 * The file's content is looked at, not only its name. It counts toward the member's amount for the day, and a size above the
 * largest file the site takes this way is cut down to that. Your component still checks its own field, as always.
 */
final class Uploads extends BaseExtender
{
    /** @var list<array{class-string, list<string>, int}> */
    private array $components = [];

    /**
     * @param  class-string  $class  the component that uses Livewire's WithFileUploads
     * @param  list<string>  $kinds  file endings, as in Laravel's "mimes" rule: pdf, docx
     * @param  int  $mb  the largest file, in MB
     */
    public function component(string $class, array $kinds, int $mb): self
    {
        $this->components[] = [$class, $kinds, $mb];

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        foreach ($this->components as [$class, $kinds, $mb]) {
            $app->make(Taken::class)->add($class, $kinds, $mb);
        }
    }
}
