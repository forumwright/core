<div x-data="{ from: null }" x-on:group-invite.window="from = $event.target.closest?.('button') ?? document.activeElement" x-on:group-invite-shut="$nextTick(() => from?.isConnected && from.focus())">
    @if ($open)
        @php $t = fn (string $k, array $with = []) => __('forumwright::groups.'.$k, ['group' => $group->name] + $with); @endphp
        {{-- closedby: Android's Back closes it. wire:ignore.self: a refresh must not take away "open". --}}
        <dialog wire:key="invite" wire:ignore.self tabindex="-1" x-init="$el.showModal()" closedby="closerequest" x-on:close="$dispatch('group-invite-shut'); $wire.shut()" x-on:click.self="$el.close()" aria-labelledby="gi-title" class="fw-gi-dialog">
            <div class="fw-gi-top">
                <button type="button" class="fw-gi-x" x-on:click="$el.closest('dialog').close()" aria-label="{{ __('forumwright::ui.close') }}"><x-fw::icon name="close" :size="20" /></button>
                <h2 id="gi-title">{{ $t('invite_title') }}</h2>
                <p>{{ $t('invite_themselves') }}</p>
                @if ($mayLink)
                    <div class="fw-gi-tabs" role="tablist" aria-label="{{ $t('invite_how') }}">
                        @foreach (['name', 'link'] as $x)
                            <button type="button" role="tab" id="gi-tab-{{ $x }}" aria-controls="gi-panel" aria-selected="{{ $tab === $x ? 'true' : 'false' }}" tabindex="{{ $tab === $x ? '0' : '-1' }}" wire:click="turn('{{ $x }}')"
                                x-on:keydown.arrow-right.prevent="$el.parentNode.querySelector('[aria-selected=false]').click(); $el.parentNode.querySelector('[aria-selected=false]').focus()" x-on:keydown.arrow-left.prevent="$el.parentNode.querySelector('[aria-selected=false]').click(); $el.parentNode.querySelector('[aria-selected=false]').focus()"><x-fw::icon :name="$x === 'name' ? 'user-plus' : 'link'" :size="18" />{{ $t('invite_by_'.$x) }}</button>
                        @endforeach
                    </div>
                @else
                    <div class="pb-4"></div>
                @endif
            </div>
            <div class="fw-gi-in" @if ($mayLink) role="tabpanel" id="gi-panel" aria-labelledby="gi-tab-{{ $tab }}" @endif>
                @if ($tab === 'name')
                    <form wire:submit="invite" wire:key="by-name">
                        @if ($done !== '')<p class="fw-gi-done" role="status">{{ $done }}</p>@endif
                        <label class="fw-gi-lab" for="gi-who">{{ $t('invite_who') }}</label>
                        <div class="fw-gi-field" x-on:click="$refs.who.focus()">
                            @foreach ($people as $u)
                                <span class="fw-gi-chip" wire:key="chip-{{ $u->id }}">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 28])<bdi>{{ $u->display_name }}</bdi><button type="button" wire:click="off({{ $u->id }})" aria-label="{{ $t('invite_off', ['name' => $u->display_name]) }}"><x-fw::icon name="close" :size="15" /></button></span>
                            @endforeach
                            {{-- Return takes the first who can be invited; with nothing typed it doesn't send by mistake. --}}
                            <input id="gi-who" x-ref="who" type="text" wire:model.live.debounce.250ms="term" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="60" placeholder="{{ $people->isEmpty() ? $t('invite_type') : '' }}" aria-controls="gi-found" x-init="$nextTick(() => $el.focus())"
                                x-on:keydown.enter.prevent="document.querySelector('#gi-found button:enabled')?.click()" x-on:keydown.arrow-down.prevent="document.querySelector('#gi-found button:enabled')?.focus()" x-on:keydown.backspace="$el.value === '' && $wire.picked.length && $wire.off($wire.picked.at(-1))">
                        </div>
                        @error('who')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                        <p class="sr-only" role="status">{{ mb_strlen(trim($term)) < 2 ? '' : trans_choice('forumwright::groups.invite_found', $found->count(), ['count' => $found->count()]) }}</p>
                        @if (mb_strlen(ltrim(trim($term), '@')) >= 2)
                            <ul id="gi-found" class="fw-gi-list" x-on:keydown.arrow-down.prevent="const all = [...$el.querySelectorAll('button:enabled')]; all[all.indexOf(document.activeElement) + 1]?.focus()" x-on:keydown.arrow-up.prevent="const all = [...$el.querySelectorAll('button:enabled')], i = all.indexOf(document.activeElement); (all[i - 1] ?? $refs.who).focus()">
                                @forelse ($found as $u)
                                    @php ['state' => $s, 'at' => $at] = $states[$u->id]; $can = in_array($s, ['add', 'asked'], true); @endphp
                                    <li wire:key="found-{{ $u->id }}" class="{{ $can ? '' : 'is-no' }}">
                                        <button type="button" wire:click="add({{ $u->id }})" x-on:mousedown.prevent @disabled(! $can)>
                                            @include('forumwright::partials.avatar', ['user' => $u, 'size' => 38])
                                            <span><b><bdi>{{ $u->display_name }}</bdi></b><small><bdi dir="ltr">{{ '@'.$u->handle }}</bdi>@if ($s === 'asked') · {{ $t('invite_asked', ['when' => $at?->diffForHumans()]) }}@elseif ($s === 'out') · {{ $t('invite_out_help') }}@endif</small></span>
                                            @if ($s === 'add')<i class="fw-gi-plus"><x-fw::icon name="plus" :size="16" /></i>
                                            @else<em class="fw-gi-tag {{ ['asked' => 'is-green', 'out' => 'is-amber'][$s] ?? '' }}">{{ $t('invite_is_'.$s, ['date' => \Forumwright\Members\Zones::reader($at)?->isoFormat('MMM D')]) }}</em>@endif
                                        </button>
                                    </li>
                                @empty
                                    <li class="fw-gi-none">{{ $t('invite_none') }}</li>
                                @endforelse
                            </ul>
                        @endif
                        <label class="fw-gi-lab" for="gi-note">{{ $t('invite_note') }} <small>{{ $t('invite_note_if') }}</small></label>
                        <textarea id="gi-note" wire:model="note" rows="2" maxlength="{{ \Forumwright\Groups\Invites::WORDS }}" class="fw-gi-area"></textarea>
                        @error('note')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                        <div class="fw-gi-foot"><p>{{ $t('invite_foot', ['date' => \Forumwright\Members\Zones::reader($until)->isoFormat('MMMM D')]) }}</p>
                            <button type="submit" wire:loading.attr="disabled" wire:target="invite" class="fw-btn fw-btn-primary">{{ $people->isEmpty() ? __('forumwright::groups.invite') : trans_choice('forumwright::groups.invite_send', $people->count(), ['count' => $people->count()]) }}</button></div>
                    </form>
                @else
                    <div wire:key="by-link">
                        @if ($link)@include('forumwright::groups.partials.invite-link', ['at' => 'dialog'])
                        @else<p class="text-fw-muted">{{ $t('link_none') }}</p>@endif
                        @php $chosen = $days > 0 ? $days : null; @endphp
                        <fieldset><legend class="fw-gi-lab">{{ $t('link_until') }}</legend>
                            <div class="fw-gi-pills">
                                @foreach (\Forumwright\Livewire\Groups\InvitePeople::DAYS as $d)<button type="button" wire:click="ends({{ $d }})" aria-pressed="{{ $chosen === $d ? 'true' : 'false' }}">{{ trans_choice('forumwright::groups.link_days', $d, ['count' => $d]) }}</button>@endforeach
                                <label class="fw-gi-date {{ $chosen === null ? 'is-on' : '' }}"><span>{{ $t('link_date') }}</span><input type="date" wire:model.live="date" min="{{ \Forumwright\Members\Zones::reader(now())->toDateString() }}" max="{{ \Forumwright\Members\Zones::reader(now())->addYear()->toDateString() }}"></label>
                            </div>
                            @error('date')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                        </fieldset>
                        <fieldset><legend class="fw-gi-lab">{{ $t('link_most') }}</legend>
                            <div class="fw-gi-pills">
                                @foreach ([...\Forumwright\Livewire\Groups\InvitePeople::MOST, 0] as $n)<button type="button" wire:click="for({{ $n }})" aria-pressed="{{ (int) $most === $n ? 'true' : 'false' }}">{{ $n === 0 ? $t('link_no_limit') : $n }}</button>@endforeach
                            </div>
                        </fieldset>
                        <div class="fw-gi-two">
                            @if ($link)
                                <button type="button" wire:click="newLink" wire:loading.attr="disabled" @if ($on) data-fw-confirm="{{ $t('link_new_ask') }}" data-fw-confirm-ok="{{ $t('link_new') }}" @endif class="fw-btn fw-btn-ghost">{{ $t('link_new') }}</button>
                                <button type="button" wire:click="linkOff" wire:loading.attr="disabled" class="fw-btn fw-btn-ghost fw-gi-off">{{ $t('link_off') }}</button>
                            @else
                                <button type="button" wire:click="newLink" wire:loading.attr="disabled" class="fw-btn fw-btn-primary">{{ $t('link_make') }}</button>
                            @endif
                        </div>
                        <p class="fw-gi-help">{{ $t('link_help') }}</p>
                    </div>
                @endif
            </div>
        </dialog>
    @endif
</div>
