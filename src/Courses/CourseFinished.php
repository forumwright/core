<?php

namespace Forumwright\Courses;

use Forumwright\Models\Course;
use Forumwright\Models\CourseEnrollment;
use Forumwright\Models\User;

/** A member finished every required lesson of a course. A listener may set $url to take them there next. */
final class CourseFinished
{
    public ?string $url = null;

    /** @param string|null $zone the time zone their browser gave, unchecked: whose day it was */
    public function __construct(public readonly User $user, public readonly Course $course, public readonly CourseEnrollment $enrollment, public readonly ?string $zone = null) {}
}
