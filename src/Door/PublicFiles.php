<?php

namespace Forumwright\Door;

use Closure;

/**
 * Pictures the web server hands out by itself, without asking us: which column names them. When the community closes, each
 * gets a new address (NewAddresses). DoorFilesTest looks through every table for one that isn't here.
 */
final class PublicFiles
{
    /** @var list<array{table: string, column: string, ends: Closure(object): list<string>}> */
    private array $all = [];

    /** @param (Closure(object): list<string>)|null $ends when a row's name stands for several files: what each of them ends in */
    public function add(string $table, string $column, ?Closure $ends = null): void
    {
        $this->all[] = ['table' => $table, 'column' => $column, 'ends' => $ends ?? fn (object $row): array => ['']];
    }

    /** @return list<array{table: string, column: string, ends: Closure(object): list<string>}> */
    public function all(): array
    {
        return $this->all;
    }
}
