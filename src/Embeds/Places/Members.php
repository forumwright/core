<?php

namespace Forumwright\Embeds\Places;

use Forumwright\Embeds\Place;
use Forumwright\Members\Mutes;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/** A member, as their profile shows them to everybody. Not somebody who was muted, or where one blocked the other. */
final class Members implements Place
{
    public function __construct(private readonly Mutes $mutes) {}

    public function key(string $path, string $part): ?string
    {
        return preg_match('~^@([A-Za-z0-9_]{1,30})$~', $path, $m) ? strtolower($m[1]) : null;
    }

    public function open(array $keys, ?User $reader): array
    {
        $not = $reader === null ? [] : DB::table('user_blocks')->where('blocker_id', $reader->id)->pluck('blocked_id')
            ->merge(DB::table('user_blocks')->where('blocked_id', $reader->id)->pluck('blocker_id'))->merge($this->mutes->of($reader)['person'])->all();

        return User::query()->active()->people()->fromHere()->arrived()->whereIn('handle', $keys)
            ->when($not !== [], fn ($q) => $q->whereNotIn('id', array_map(intval(...), $not)))
            ->get(['id', 'handle', 'display_name', 'avatar_path', 'banner_path', 'bio', 'followers_count', 'created_at'])
            ->mapWithKeys(fn (User $u): array => [$u->handle => ['forumwright::embeds.member', ['member' => $u]]])->all();
    }
}
