<?php

namespace Forumwright\Members;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** For what <x-fw::time-zone> sends: ['zone' => ['required', new ZoneRule]]. Keep Zones::find($name), which is a name PHP knows. */
final class ZoneRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || Zones::find($value) === null) {
            $fail('forumwright::toolkit.zone_wrong')->translate();
        }
    }
}
