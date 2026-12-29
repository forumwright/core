<section class="fw-gi-card">
    @php $t = fn (string $k, array $with = []) => __('forumwright::groups.'.$k, ['group' => $group->name] + $with); @endphp
    <h2>{{ $t('invites') }}@if ($count > 0)<span class="fw-gi-tag">{{ trans_choice('forumwright::groups.invites_open', $count, ['count' => number_format($count)]) }}</span>@endif<button type="button" x-data x-on:click="$dispatch('group-invite', { tab: 'name' })" class="fw-btn fw-btn-primary">{{ $t('invite_people') }}</button></h2>
    @error('invites')<p class="fw-error px-5" role="alert">{{ $message }}</p>@enderror
    @foreach ($open as $i)
        <div class="fw-gi-row" wire:key="invite-{{ $i->id }}">
            @include('forumwright::partials.avatar', ['user' => $i->user, 'size' => 38])
            <div><b><bdi>{{ $i->user->display_name }}</bdi></b><small>{{ $i->by === null ? $t('invites_sent', ['when' => $i->created_at?->diffForHumans()]) : $t('invites_by', ['name' => $i->by->display_name, 'when' => $i->created_at?->diffForHumans()]) }}</small></div>
            <button type="button" wire:click="takeBack({{ $i->id }})" wire:loading.attr="disabled" class="fw-btn fw-btn-ghost" aria-label="{{ $t('invites_back_of', ['name' => $i->user->display_name]) }}">{{ $t('invites_back') }}</button>
        </div>
    @endforeach
    <div class="fw-gi-pad">
        @if ($link)
            @include('forumwright::groups.partials.invite-link', ['at' => 'manage'])
            <div class="fw-gi-two">
                <button type="button" x-data x-on:click="$dispatch('group-invite', { tab: 'link' })" class="fw-btn fw-btn-ghost">{{ $t('link_change') }}</button>
                <button type="button" wire:click="linkOff" wire:loading.attr="disabled" class="fw-btn fw-btn-ghost fw-gi-off">{{ $t('link_off') }}</button>
            </div>
        @else
            <div class="flex flex-wrap items-center gap-3"><p class="min-w-0 flex-[1_1_16rem] text-sm text-fw-muted">{{ $t('link_none') }}</p><button type="button" x-data x-on:click="$dispatch('group-invite', { tab: 'link' })" class="fw-btn fw-btn-ghost min-h-11">{{ $t('link_make') }}</button></div>
        @endif
    </div>
    @if ($canManage)
        <div class="fw-gi-pad"><x-fw::switch :label="$t('members_invite')" :help="$t('members_invite_help')" id="gi-members" :checked="$group->members_invite" wire:click="everyMember({{ $group->members_invite ? 'false' : 'true' }})" /></div>
    @endif
</section>
