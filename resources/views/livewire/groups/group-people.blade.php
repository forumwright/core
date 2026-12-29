<div x-data="{ from: null }" x-on:group-person.window="from = $event.target.closest?.('details')?.querySelector('summary') ?? $event.target" x-on:group-person-shut="$nextTick(() => from?.focus())">
    @if ($m && in_array($asking, ['remove', 'owner'], true))
        @php $t = fn (string $k) => __('forumwright::groups.'.$k, ['name' => $m->user->firstName(), 'group' => $group->name]); @endphp
        {{-- closedby: Android's Back closes it. wire:ignore.self: a refresh must not take away "open". The focus goes to the dialog itself: on the box, a browser marks it as if it were chosen. --}}
        <dialog wire:key="ask-{{ $asking }}-{{ $m->user_id }}" wire:ignore.self tabindex="-1" x-init="$el.showModal(); $el.focus()" closedby="closerequest"
            x-on:close="$dispatch('group-person-shut'); $wire.shut()" x-on:click.self="$el.close()" aria-labelledby="gp-title" aria-describedby="gp-help{{ $pays ? ' gp-pays' : '' }}"
            class="m-auto outline-none w-[min(29rem,calc(100vw-2rem))] rounded-[22px] bg-fw-surface p-0 text-fw-text shadow-2xl backdrop:bg-black/55">
            <form wire:submit="confirmed" class="p-5 sm:p-6">
                <div class="mb-3.5 flex min-w-0 items-center gap-3">
                    @include('forumwright::partials.avatar', ['user' => $m->user, 'size' => 44])
                    <div class="min-w-0"><p class="truncate font-bold">{{ $m->user->display_name }}</p><p class="truncate text-sm text-fw-muted"><bdi dir="ltr">{{ '@'.$m->user->handle }}</bdi> · {{ __('forumwright::groups.'.$m->role) }}</p></div>
                </div>
                <h2 id="gp-title" class="break-words text-xl font-extrabold leading-tight">{{ $t($asking === 'owner' ? 'owner_ask' : 'remove_ask') }}</h2>
                <p id="gp-help" class="mt-2 text-fw-muted">{{ $t($asking === 'owner' ? 'owner_help' : ($group->isPrivate() ? 'remove_help_private' : 'remove_help')) }}</p>
                @if ($pays)<p id="gp-pays" class="mt-3.5 rounded-xl bg-amber-100 px-4 py-3 text-sm leading-relaxed text-amber-950 dark:bg-amber-950/60 dark:text-amber-100">{{ $pays }}</p>@endif
                @php $box = $asking === 'owner' ? ['handOver', 'hand_over'] : ['keepOut', 'keep_out']; @endphp
                @if ($asking === 'remove' || $iOwn)
                    <label class="mt-4 flex cursor-pointer gap-3 rounded-xl border-[1.5px] border-fw-line p-3.5"><input type="checkbox" wire:model="{{ $box[0] }}" class="mt-0.5 size-5 shrink-0 accent-fw-accent"><span class="min-w-0"><strong class="block">{{ $t($box[1]) }}</strong><span class="block text-sm leading-snug text-fw-muted">{{ $t($box[1].'_help') }}@if ($asking === 'remove' && $linkOn) {{ $t('keep_out_link') }}@endif</span></span></label>
                @endif
                @error('person')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                <div class="mt-5 flex flex-wrap gap-2.5">
                    <button type="submit" wire:loading.attr="disabled" class="fw-btn min-h-[46px] flex-[1_1_9rem] {{ $asking === 'owner' ? 'fw-btn-primary' : 'bg-fw-danger font-bold text-fw-on-danger' }}">{{ $t($asking === 'owner' ? 'owner_ok' : 'remove_ok') }}</button>
                    <button type="button" x-on:click="$el.closest('dialog').close()" class="fw-btn fw-btn-ghost min-h-[46px] flex-[1_1_9rem]">{{ $t('cancel') }}</button>
                </div>
            </form>
        </dialog>
    @else
        @error('person')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
    @endif
</div>
