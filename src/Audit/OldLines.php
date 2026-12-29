<?php

namespace Forumwright\Audit;

use Forumwright\Access\AuditLog;
use Forumwright\Privacy\CoreData;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Once, for lines from before the log kept whom a line is about: they get that and their area, newest first, a batch at a
 * time from the cron. And what staff wrote in their own words goes from lines about members who are erased by then.
 */
final class OldLines
{
    private const BATCH = 5000;

    /** One look in an index: a line without an area is one that isn't done. */
    public static function left(): bool
    {
        return DB::table('audit_log')->whereNull('area')->exists();
    }

    public static function run(float $until): void
    {
        if (! self::left()) {
            return;
        }
        // Why a moderator hid something is on the post itself too. Finding nothing costs little, so every run may look.
        CoreData::forgetWhyHidden(self::erased());
        while (microtime(true) < $until && ($last = DB::table('audit_log')->whereNull('area')->max('id')) !== null) {
            $range = [max(1, (int) $last - self::BATCH + 1), (int) $last];
            DB::transaction(function () use ($range): void { // both or neither: a line with an area isn't looked at again
                DB::update(self::fill(), $range);
                self::forget($range);
            });
        }
        // Someone erased while a batch was being written: neither side saw the other.
        AuditLog::forgetWords(DB::table('audit_log')->whereIn('about_id', self::erased()->where('anonymized_at', '>=', now()->subHour())));
    }

    private static function fill(): string
    {
        $g = DB::getQueryGrammar();
        [$log, $c] = [$g->wrapTable('audit_log'), $g->wrap(...)];
        $number = fn (string $key): string => match (DB::getDriverName()) {
            'pgsql' => "({$c('details')}::json->>'{$key}')::bigint",
            'sqlite' => "cast(json_extract({$c('details')}, '$.{$key}') as integer)",
            default => "cast(json_unquote(json_extract({$c('details')}, '$.{$key}')) as unsigned)",
        };
        $of = fn (string $table, string $column, string $id): string => "(select {$g->wrapTable($table)}.{$c($column)} from {$g->wrapTable($table)} where {$g->wrapTable($table)}.{$c('id')} = {$id})";
        $id = $log.'.'.$c('subject_id');
        $type = $c('subject_type');
        $area = implode(' ', array_map(fn (string $a, array $words): string => "when {$c('action')} like '".implode(".%' or {$c('action')} like '", $words).".%' then '{$a}'", array_keys(AuditLog::AREAS), AuditLog::AREAS));

        return "update {$log} set {$c('area')} = case {$area} else '".AuditLog::OTHER."' end, {$c('about_id')} = case"
            ." when {$type} in ('user', 'member', 'profile') then {$id}"
            ." when {$type} = 'post' and {$c('details')} like '%\"reply\":%' and {$c('action')} like 'content.%' then {$of('replies', 'user_id', $number('reply'))}"
            ." when {$type} = 'post' then {$of('posts', 'user_id', $id)}"
            ." when {$type} = 'reply' then {$of('replies', 'user_id', $id)}"
            ." when {$type} = 'message' then {$of('messages', 'user_id', $id)}"
            ." when {$type} = 'report' then {$of('reports', 'subject_user_id', $id)}"
            ." when {$type} = 'course' and {$c('action')} in ('course.access_given', 'course.access_removed', 'course.access_restored', 'course.instructor_added', 'course.instructor_removed') then {$number('user')}"
            ." when {$type} = 'group' and {$c('action')} in ('group.approve', 'group.decline', 'group.role', 'group.remove', 'group.allow_again') then {$number('member')}"
            ." end where {$c('area')} is null and {$c('id')} between ? and ?";
    }

    /**
     * Where the post, reply or report is gone nothing says whose it was, and nothing ever will: those words go too, so
     * they can't be about someone who left.
     *
     * @param  array{int, int}  $range
     */
    private static function forget(array $range): void
    {
        $lines = DB::table('audit_log')->whereBetween('id', $range)->whereIn('area', ['posts', 'members'])->whereNotNull('details')
            ->where(fn (Builder $q) => $q->whereIn('about_id', self::erased())->orWhere(fn (Builder $q) => $q->where('area', 'posts')->whereNull('about_id')));
        AuditLog::forgetWords($lines);
    }

    private static function erased(): Builder
    {
        return DB::table('users')->select('id')->whereNotNull('anonymized_at');
    }
}
