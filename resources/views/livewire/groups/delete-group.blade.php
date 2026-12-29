@php $t = fn (string $k, array $with = []) => __('forumwright::groups.'.$k, ['group' => $group->name] + $with); @endphp
<section class="basis-full rounded-[18px] border-[1.5px] border-fw-danger/35 bg-fw-surface p-5 shadow-[0_2px_10px_rgba(15,26,46,.06)]" aria-labelledby="dg-card" x-data x-on:group-delete-shut="$nextTick(() => $refs.open.focus())">
    <div class="flex flex-wrap items-center gap-4">
        <div class="min-w-0 flex-[1_1_18rem]"><h2 id="dg-card" class="text-lg font-bold text-fw-text">{{ $t('delete_this') }}</h2><p class="mt-1 text-sm text-fw-muted">{{ $t('delete_help') }}</p></div>
        <button type="button" x-ref="open" wire:click="ask" wire:loading.attr="disabled" class="min-h-11 rounded-full border-[1.5px] border-fw-danger px-5 font-bold text-fw-danger">{{ $t('delete_open') }}</button>
    </div>
    @if ($asking)
        {{-- closedby: Android's Back closes it. wire:ignore.self: a refresh must not take away "open". --}}
        <dialog wire:key="delete-{{ $group->id }}" wire:ignore.self tabindex="-1" x-init="$el.showModal(); $el.focus()" closedby="closerequest" x-on:close="$dispatch('group-delete-shut'); $wire.shut()" x-on:click.self="$el.close()" aria-labelledby="dg-title" aria-describedby="dg-help"
            class="m-auto max-h-[calc(100dvh-2rem)] w-[min(29rem,calc(100vw-2rem))] overflow-y-auto rounded-[22px] bg-fw-surface p-0 text-fw-text shadow-2xl outline-none backdrop:bg-black/55">
            <form wire:submit="deleteGroup" class="p-5 sm:p-6">
                @if ($ways !== [])
                    <h2 id="dg-title" class="break-words text-xl font-extrabold leading-tight">{{ $t('delete_not_yet') }}</h2>
                    <div id="dg-help">
                        @foreach ($ways as $what => $them)
                            <div class="mt-3 rounded-xl bg-amber-100 px-4 py-3 leading-relaxed text-amber-950 dark:bg-amber-950/60 dark:text-amber-100">
                                <p>{{ trans_choice('forumwright::groups.delete_'.$what.'s', count($them), ['count' => count($them)]) }}</p>
                                <ul class="mt-2 list-disc ps-5">@foreach ($them as $one)<li class="break-words">@if ($one['url'] !== null)<a href="{{ $one['url'] }}" class="font-bold underline">{{ $one['title'] }}</a>@else{{ $one['title'] ?? $t('delete_a_'.$what) }}@endif</li>@endforeach</ul>
                            </div>
                            <p class="mt-3 text-fw-muted">{{ $t('delete_'.$what.'s_help') }}</p>
                        @endforeach
                    </div>
                    <div class="mt-5"><button type="button" x-on:click="$el.closest('dialog').close()" class="fw-btn fw-btn-primary min-h-[46px] w-full">{{ $t('delete_close') }}</button></div>
                @else
                    <h2 id="dg-title" class="break-words text-xl font-extrabold leading-tight">{{ $t('delete_sure') }}</h2>
                    <p id="dg-help" class="mt-2 text-fw-muted">{{ $t('delete_final') }}</p>
                    <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                        @foreach (['members', 'posts', 'replies'] as $what)
                            <div class="flex min-w-0 flex-col-reverse rounded-xl bg-fw-bg px-2 py-3"><dt class="break-words text-[13px] text-fw-muted">{{ trans_choice('forumwright::groups.delete_'.$what, $n[$what]) }}</dt><dd class="text-xl font-extrabold">{{ number_format($n[$what]) }}</dd></div>
                        @endforeach
                    </dl>
                    @if ($n['paying'] > 0)
                        <p class="mt-3.5 rounded-xl bg-amber-100 px-4 py-3 text-sm leading-relaxed text-amber-950 dark:bg-amber-950/60 dark:text-amber-100"><b>{{ trans_choice('forumwright::groups.delete_paying', $n['paying'], ['count' => number_format($n['paying'])]) }}</b>
                            @if ($n['running'] > 0){{ trans_choice('forumwright::groups.delete_running', $n['running'], ['count' => number_format($n['running'])]) }}@endif {{ $t('delete_money') }}</p>
                    @endif
                    <label class="mt-4 block break-words font-bold">{{ $t('delete_type') }}<input type="text" wire:model="name" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" class="fw-input mt-1.5 font-normal" @error('name') aria-invalid="true" aria-describedby="dg-error" @enderror></label>
                    @error('name')<p id="dg-error" class="fw-error" role="alert">{{ $message }}</p>@enderror
                    <div class="mt-5 flex flex-wrap gap-2.5">
                        <button type="submit" wire:loading.attr="disabled" class="fw-btn min-h-[46px] flex-[1_1_9rem] bg-fw-danger font-bold text-fw-on-danger">{{ $t('delete_now') }}</button>
                        <button type="button" x-on:click="$el.closest('dialog').close()" class="fw-btn fw-btn-ghost min-h-[46px] flex-[1_1_9rem]">{{ $t('cancel') }}</button>
                    </div>
                @endif
            </form>
        </dialog>
    @endif
</section>
