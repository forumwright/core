<?php

use Forumwright\Support\SteadyDate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** See SteadyDate. The days students joined come first: afterwards nothing shows anymore that they had moved. */
return new class extends Migration
{
    private const DATES = ['course_enrollments' => 'enrolled_at', 'poll_votes' => 'created_at', 'import_invites' => 'sent_at'];

    public function up(): void
    {
        if (SteadyDate::moves('course_enrollments', 'enrolled_at')) {
            $this->putRight(); // a second time changes nothing
        }
        foreach (self::DATES as $table => $column) {
            SteadyDate::make($table, $column);
        }
    }

    /**
     * The day a student joined had moved to their last visit, so lessons that open some days after joining never opened.
     * They got into the course's own group in the same moment, and that date stayed. Without one: their first lesson.
     *
     * @return int how many were put right
     */
    public function putRight(): int
    {
        $students = fn () => DB::table('course_enrollments as e');
        $first = DB::table('course_progress')->groupBy('course_id', 'user_id')
            ->selectRaw('course_id, user_id, min(coalesce(least(completed_at, updated_at), completed_at, updated_at)) as first_at');

        return $students()->join('courses as c', 'c.id', '=', 'e.course_id')
            ->join('group_members as g', fn ($on) => $on->on('g.group_id', '=', 'c.group_id')->on('g.user_id', '=', 'e.user_id')->where('g.role', '!=', 'owner'))
            ->whereColumn('g.created_at', '<', 'e.enrolled_at')->update(['e.enrolled_at' => DB::raw(DB::getQueryGrammar()->wrap('g.created_at'))])
            + $students()->joinSub($first, 'p', fn ($on) => $on->on('p.course_id', '=', 'e.course_id')->on('p.user_id', '=', 'e.user_id'))
                ->whereColumn('p.first_at', '<', 'e.enrolled_at')->update(['e.enrolled_at' => DB::raw(DB::getQueryGrammar()->wrap('p.first_at'))]);
    }

    public function down(): void
    {
        foreach (self::DATES as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->timestamp($column)->change());
        }
    }
};
