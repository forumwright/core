<?php

namespace Forumwright\Privacy;

use Closure;
use Forumwright\Helper\Privacy as Helper;
use Forumwright\Models\User;
use ReflectionClass;

/**
 * What the site holds about a member, table by table, and what erasing their account does with it. The erase runs
 * straight from this list, and a test fails when a table or a users column that refers to a member isn't on it: nothing
 * new can be stored about people without someone deciding what happens to it.
 *
 * Core's answers are in CoreData. Pro and extensions add theirs with Extend\PersonalData (or Support\WhenMade). The list
 * is only built when an account is erased, so it costs a page nothing.
 */
final class PersonalData
{
    /** The rows about the member go. */
    public const DELETE = "\0delete";

    /** The row belongs to something else and stays; the member's part in it goes (null). */
    public const CLEAR = "\0clear";

    /** Removed by a step of its own (during or later), because a plain delete by this column would be wrong. */
    public const STEP = "\0step";

    /** @var array<string, array<string, string>> table => member column => DELETE, CLEAR, STEP, or why it stays */
    private array $tables = [];

    /** @var array<string, string> table => why it says nothing about a member */
    private array $others = [];

    /** @var array<string, string> table, or users.column => the file of the member's download it's in */
    private array $inDownload = [];

    /** @var array<string, string> table, or users.column => why it isn't in the download */
    private array $notInDownload = [];

    /** @var array<string, array{mixed}|string> users column => [what it becomes] or why it stays */
    private array $user = [];

    /** @var list<Closure(User): void> */
    private array $during = [];

    /** @var list<Closure(User): iterable<array{string, string}>> */
    private array $files = [];

    /** @var array<string, Closure(int, float): bool> */
    private array $later = [];

    /** @var list<Closure(string, list<int>): void> */
    private array $posts = [];

    public function __construct()
    {
        CoreData::declare($this);
        CoreDownload::declare($this);
        Helper::declare($this);
    }

    /** Without anybody's answers: to hear one extension's alone. */
    public static function empty(): self
    {
        return (new ReflectionClass(self::class))->newInstanceWithoutConstructor();
    }

    /** Whether some of it is more than a list: something that has to run. */
    public function hasCode(): bool
    {
        return $this->during !== [] || $this->files !== [] || $this->later !== [];
    }

    /**
     * A table that refers to members. Every column holding a member's id gets an answer: DELETE, CLEAR, STEP, or a sentence
     * saying why it stays. A column that stays points at the emptied account ("Deleted member"), never at a name.
     *
     * @param  array<string, string>  $columns
     */
    public function table(string $table, array $columns): self
    {
        $this->tables[$table] = [...$this->tables[$table] ?? [], ...$columns];

        return $this;
    }

    /** A table that says nothing about a member, and why. */
    public function notAbout(string $why, string ...$tables): self
    {
        $this->others += array_fill_keys($tables, $why);

        return $this;
    }

    /**
     * Columns on users: [the value it becomes], or a sentence saying why it stays. A Closure value gets the member.
     *
     * @param  array<string, array{mixed}|string>  $columns
     */
    public function user(array $columns): self
    {
        $this->user = [...$this->user, ...$columns];

        return $this;
    }

    /**
     * Every table and users column declared above also says whether the member's own download has it. These are in that
     * file (or folder) of the zip; core writes its own, everyone else adds theirs with Members\ExportingAccount.
     */
    public function inDownload(string $file, string ...$tables): self
    {
        $this->inDownload = [...$this->inDownload, ...array_fill_keys($tables, $file)];

        return $this;
    }

    /** Tables (or users.column) that aren't in the member's own download, and why. */
    public function notInDownload(string $why, string ...$tables): self
    {
        $this->notInDownload = [...$this->notInDownload, ...array_fill_keys($tables, $why)];

        return $this;
    }

    /**
     * Runs in the erase's own transaction, before the rows go: counts to put right, text to take out of other rows.
     * Database only: nothing slow, nothing outside.
     *
     * @param  Closure(User): void  $do
     */
    public function during(Closure $do): self
    {
        $this->during[] = $do;

        return $this;
    }

    /**
     * Files of theirs, as [disk, path]: noted in the same transaction and removed after it, again and again until they're gone.
     *
     * @param  Closure(User): iterable<array{string, string}>  $list
     */
    public function files(Closure $list): self
    {
        $this->files[] = $list;

        return $this;
    }

    /**
     * What can't be done at once (a lot of rows, another server). Gets the member's id and the time (microtime) to stop
     * by; true when nothing is left, false to be asked again. It must be safe to run twice.
     *
     * @param  Closure(int, float): bool  $do
     */
    public function later(string $name, Closure $do): self
    {
        $this->later[$name] = $do;

        return $this;
    }

    /**
     * Called with the posts or replies whose words are being removed ("post" or "reply", up to 200 ids), for a copy kept elsewhere.
     *
     * @param  Closure(string, list<int>): void  $do
     */
    public function postsRemoved(Closure $do): self
    {
        $this->posts[] = $do;

        return $this;
    }

    /** @return array<string, array<string, string>> */
    public function tables(): array
    {
        return $this->tables;
    }

    /** @return array<string, string> */
    public function others(): array
    {
        return $this->others;
    }

    /** @return array<string, array{mixed}|string> */
    public function userColumns(): array
    {
        return $this->user;
    }

    /** @return array<string, string> table, or users.column => the file it's in */
    public function downloaded(): array
    {
        return $this->inDownload;
    }

    /** @return array<string, string> table, or users.column => why not */
    public function notDownloaded(): array
    {
        return $this->notInDownload;
    }

    /** @return array<string, mixed> what the member's row becomes */
    public function emptied(User $user): array
    {
        return array_map(fn (array $v) => $v[0] instanceof Closure ? $v[0]($user) : $v[0], array_filter($this->user, is_array(...)));
    }

    public function runDuring(User $user): void
    {
        foreach ($this->during as $do) {
            $do($user);
        }
    }

    /** @return list<array{string, string}> */
    public function filesOf(User $user): array
    {
        $out = [];
        foreach ($this->files as $list) {
            foreach ($list($user) as $file) {
                $out[] = $file;
            }
        }

        return $out;
    }

    /** @return array<string, Closure(int, float): bool> */
    public function laterSteps(): array
    {
        return $this->later;
    }

    /** @param list<int> $ids */
    public function tellPostsRemoved(string $type, array $ids): void
    {
        foreach ($this->posts as $do) {
            $do($type, $ids);
        }
    }
}
