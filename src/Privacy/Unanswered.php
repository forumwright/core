<?php

namespace Forumwright\Privacy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Reads the database itself and names every table and column about a member that PersonalData has no answer for. */
final class Unanswered
{
    /** Column names that point at a person, foreign key or not. */
    private const LOOKS_LIKE = '/^(users|members|people|participants|actors|sender|reader)$|(^|_)(user|member|author|actor|owner|sender|recipient|reader|person|participant|student|follower|followee|blocker|blocked|reporter|moderator|invited|other|learned_from)_ids?$|_by$|(^|_)(e?mail|handle|ip|ip_address)$/';

    public function __construct(private readonly PersonalData $data) {}

    /** @return list<string> each a sentence naming what is missing */
    public function list(): array
    {
        $prefix = DB::connection()->getTablePrefix();
        $out = $seen = [];
        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $t) {
            if (! str_starts_with($t['name'], $prefix)) {
                continue;
            }
            $table = Str::after($t['name'], $prefix);
            $columns = Schema::getColumnListing($table);
            $seen[$table] = $columns;
            if ($table === 'users') {
                foreach (array_diff($columns, array_keys($this->data->userColumns())) as $c) {
                    $out[] = "users.{$c} has no answer: what does it become when the account is erased?";
                }

                continue;
            }
            $answers = $this->data->tables()[$table] ?? null;
            if ($answers === null && ! isset($this->data->others()[$table])) {
                $out[] = "The table {$table} isn't declared: say what it holds about a member, or why it holds nothing.";

                continue;
            }
            $people = array_filter($columns, fn (string $c) => preg_match(self::LOOKS_LIKE, $c) === 1 && $c !== 'by_email'); // by_email: how it was sent, not who
            foreach (Schema::getForeignKeys($table) as $fk) {
                if ($fk['foreign_table'] === $prefix.'users') {
                    $people = [...$people, ...$fk['columns']];
                }
            }
            foreach (array_diff(array_unique($people), array_keys($answers ?? [])) as $c) {
                $out[] = "{$table}.{$c} refers to a member and has no answer.";
            }
        }
        // Every one of them is in the member's own download, or says why not.
        $said = $this->data->downloaded() + $this->data->notDownloaded();
        $ask = [...array_keys($this->data->tables()), ...array_map(fn (string $c) => 'users.'.$c, array_keys($this->data->userColumns()))];
        foreach (array_diff($ask, array_keys($said)) as $what) {
            $out[] = "{$what} has no answer for the member's download: is it in there, or why not?";
        }
        foreach (array_intersect_key($this->data->downloaded(), $this->data->notDownloaded()) as $what => $file) {
            $out[] = "{$what} is said to be in the download ({$file}) and not to be.";
        }
        foreach (array_keys($said) as $what) {
            $there = str_starts_with($what, 'users.') ? in_array(substr($what, 6), $seen['users'] ?? [], true) : isset($seen[$what]);
            if (! $there) {
                $out[] = "{$what} has an answer for the download but isn't in the database.";
            }
        }
        // The other way round: an answer for something that isn't there would fail the erase itself.
        foreach ($this->data->tables() as $table => $answers) {
            foreach (array_keys($answers) as $c) {
                if (! in_array($c, $seen[$table] ?? [], true)) {
                    $out[] = "{$table}.{$c} is declared but isn't in the database.";
                }
            }
        }
        foreach (array_diff(array_keys($this->data->userColumns()), $seen['users'] ?? []) as $c) {
            $out[] = "users.{$c} is declared but isn't in the database.";
        }

        return $out;
    }
}
