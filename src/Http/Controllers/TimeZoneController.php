<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** What the browser tells about where a member is (resources/js/zone.js). Whoever chose a zone themselves is left alone. */
final class TimeZoneController
{
    /** "Are you in Tokyo right now?", or nothing when there's nothing to ask. */
    public function ask(Request $request, Zones $zones): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $here = Zones::fromBrowser($request->query('zone'));
        $saved = Zones::known($user->time_zone);
        if ($here === null || $saved === null || $user->time_zone_fixed || now($here)->utcOffset() === now($saved)->utcOffset()) {
            return response()->noContent();
        }

        return response()->view('forumwright::settings.partials.time-zone-ask', ['here' => $here, 'saved' => $saved, 'time' => now($here)->isoFormat('LT')])->header('Cache-Control', 'no-store');
    }

    /** Saved without a question when there was none; after that only when they said yes (moved). */
    public function store(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        if (($here = Zones::fromBrowser($request->input('zone'))) !== null) {
            User::query()->whereKey($user->id)->where('time_zone_fixed', false)
                ->when(! $request->boolean('moved') && Zones::known($user->time_zone) !== null, fn ($q) => $q->whereNull('time_zone'))
                ->toBase()->update(['time_zone' => $here]);
        }

        return response()->noContent();
    }
}
