<?php

use Forumwright\Access\StaffOnly;
use Forumwright\Models\Role;
use Illuminate\Database\Migrations\Migration;

/**
 * A role that could no longer moderate posts kept its way into staff-only tags until each tag was saved again (and one
 * that could stayed out). Changing a role sees to it now; this puts right what was left behind.
 */
return new class extends Migration
{
    public function up(): void
    {
        $staffOnly = app(StaffOnly::class);
        $places = $staffOnly->places();
        if ($places === []) {
            return;
        }
        $not = $staffOnly->notStaff();
        foreach (Role::query()->get() as $role) {
            $staffOnly->follow($role, ! in_array((int) $role->id, $not, true), $places);
        }
    }
};
