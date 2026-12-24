{{-- "3 members · 2 groups · 4 posts today": what there is none of isn't mentioned. $numbers: Activity\Numbers --}}
<p class="mt-2 text-sm text-[#a9b6d0]">{{ collect(['home_members_stat' => $numbers['members'], 'home_groups_stat' => $numbers['groups'], 'home_today_stat' => $numbers['today']])->filter()
    ->map(fn (int $n, string $key) => trans_choice('forumwright::ui.'.$key, $n, ['count' => number_format($n)]))->join(' · ') }}</p>
