<?php

namespace Forumwright\Extend;

use Forumwright\Extensions\Extension;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * Adds relationships and casts to a core model without subclassing it:
 * (new Model(User::class))->relation('badges', fn (User $u) => $u->belongsToMany(Badge::class))->cast('x', 'array').
 */
final class Model extends BaseExtender
{
    /** @var array<string, \Closure> */
    private array $relations = [];

    /** @var array<string, string> */
    private array $casts = [];

    /** @param class-string<Eloquent> $model */
    public function __construct(private readonly string $model) {}

    public function relation(string $name, \Closure $define): self
    {
        $this->relations[$name] = $define;

        return $this;
    }

    public function cast(string $attribute, string $cast): self
    {
        $this->casts[$attribute] = $cast;

        return $this;
    }

    public function register(Application $app, Extension $extension): void
    {
        foreach ($this->relations as $name => $define) {
            ($this->model)::resolveRelationUsing($name, $define);
        }
        if ($this->casts !== []) {
            $casts = $this->casts;
            ($this->model)::retrieved(static fn (Eloquent $m) => $m->mergeCasts($casts));
            ($this->model)::saving(static fn (Eloquent $m) => $m->mergeCasts($casts));
        }
    }
}
