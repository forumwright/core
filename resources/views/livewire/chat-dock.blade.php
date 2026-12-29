@php $open = collect($wins)->contains(fn ($w) => ! $w['min']); $wide = '(min-width: 1024px)'; @endphp
<div data-fw-chat x-data="{ count: @js($count), key: 'fw-dock:{{ $me->id }}', wide: matchMedia('{{ $wide }}').matches }"
     x-init="{{-- Desktop: the windows this browser had open come back. Phones never restore them (a hidden window would mark messages read). --}}
             const saved = JSON.parse(localStorage.getItem(key) || '[]'); if (wide && Array.isArray(saved) && saved.length) $wire.restore(saved);
             $wire.$watch('windows', (v) => { if (wide) localStorage.setItem(key, JSON.stringify(v)) });
             matchMedia('{{ $wide }}').addEventListener('change', (e) => { wide = e.matches; if (wide && $wire.sheet) $wire.closeSheet() });"
     x-on:fw:pulse.document="const was = count; count = $event.detail.messages ?? count;
             if ($wire.panel || $wire.windows.length || $wire.sheet) $wire.$refresh(); else if (! wide && count > was) $wire.peekNewest()"
     x-on:fw-chat-open.window="if (! wide && window.fwChatStep) { fwChatStep('list'); fwChatStep('chat') } $wire.openUser($event.detail.id, ! wide)">
<div class="fw-dock pointer-events-none fixed bottom-0 end-4 z-40 hidden items-end gap-3 lg:flex xl:end-6"
     @if ($open) wire:poll.4s.visible @endif
     x-init="{{-- The page can always scroll its end above the dock: room at the bottom as tall as the dock (none where it's hidden). --}}
             new ResizeObserver(() => { document.body.style.paddingBottom = getComputedStyle($el).display === 'none' ? '' : ($el.offsetHeight + 12) + 'px' }).observe($el)"
     aria-label="{{ __('forumwright::chat.chats') }}" role="region">

    @foreach ($wins as $i => $w)
        @php $name = $w['first']?->display_name ?? $w['title']; $k = $w['key']; @endphp
        {{-- Windows keep their width; on a laptop below 1280px the oldest of three waits until there's room. --}}
        <section wire:key="win-{{ $k }}" aria-label="{{ $w['title'] }}"
                 class="pointer-events-auto {{ count($wins) === 3 && $i === 0 ? 'hidden xl:flex' : 'flex' }} w-[340px] shrink-0 flex-col overflow-hidden rounded-t-2xl bg-fw-surface shadow-[0_18px_50px_-18px_rgba(13,27,61,.55),0_0_0_1px_rgba(13,27,61,.08)] {{ $w['min'] ? '' : 'h-[470px]' }}">
            {{-- The header: who, label, online; then open in Messages, minimize, close. --}}
            <div class="flex items-center gap-1.5 px-3 py-2.5 text-white" style="background: linear-gradient(135deg, #1b3a80, color-mix(in oklab, var(--fw-accent) 62%, #0b1530))">
                <button type="button" wire:click="toggleMin('{{ $k }}')" class="flex min-w-0 flex-1 items-center gap-2.5 text-start" aria-expanded="{{ $w['min'] ? 'false' : 'true' }}" aria-label="{{ $w['min'] ? __('forumwright::chat.restore', ['name' => $name]) : __('forumwright::chat.minimize') }}">
                    <span class="relative shrink-0">
                        @if ($w['first'])@include('forumwright::partials.avatar', ['user' => $w['first'], 'size' => 34])@else<span class="grid size-[34px] place-items-center rounded-full bg-white/20 text-xs font-extrabold">{{ $w['people']->count() + 1 }}</span>@endif
                        @if ($w['online'])<span class="absolute -bottom-0.5 -end-0.5 size-3 rounded-full bg-green-500" style="box-shadow: 0 0 0 2px #2b59c3"></span>@endif
                    </span>
                    <span class="min-w-0">
                        <span class="block truncate font-bold">{{ $w['title'] }}</span>
                        <span class="block truncate text-xs text-white/80">
                            @if ($w['state'] === 'request'){{ __('forumwright::messages.request_title', ['name' => $name]) }}
                            @elseif ($w['online']){{ $w['label'] ? $w['label'].' · ' : '' }}{{ __('forumwright::chat.active_now') }}
                            @elseif ($w['conversation']?->is_group){{ trans_choice('forumwright::chat.people', $w['people']->count() + 1, ['count' => $w['people']->count() + 1]) }}
                            @elseif ($w['first']){{ $w['label'] ? $w['label'].' · ' : '' }}<bdi dir="ltr">{{ '@'.$w['first']->handle }}</bdi>@endif
                        </span>
                    </span>
                    @if ($w['min'] && $w['unread'])<span class="ms-auto size-2.5 shrink-0 rounded-full bg-amber-300"><span class="sr-only">{{ __('forumwright::chat.new_messages') }}</span></span>@endif
                </button>
                @if ($w['conversation'])
                    <x-forumwright::slot name="chat.actions" :conversation="$w['conversation']" :other="$w['first']" :me="$me" :state="$w['state']" place="dock" />
                    <a href="{{ route('forumwright.messages.show', $w['conversation']) }}" class="grid size-8 shrink-0 place-items-center rounded-lg bg-white/10 text-white no-underline hover:bg-white/20" aria-label="{{ __('forumwright::chat.open_full') }}" title="{{ __('forumwright::chat.open_full') }}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-8 8M10 6H5v13h13v-5"/></svg></a>
                @endif
                <button type="button" wire:click="close('{{ $k }}')" class="grid size-8 shrink-0 place-items-center rounded-lg bg-white/10 text-lg leading-none hover:bg-white/20" aria-label="{{ __('forumwright::chat.close', ['name' => $name]) }}">×</button>
            </div>

            @unless ($w['min'])
                @include('forumwright::livewire.partials.chat-body', ['phone' => false])
            @endunless
        </section>
    @endforeach

    <div class="pointer-events-auto flex flex-col items-end gap-2.5 pb-4">
        @if ($panel && $panelData !== null)
            <section aria-label="{{ __('forumwright::chat.chats') }}" class="flex max-h-[min(560px,calc(100vh-7rem))] w-80 flex-col overflow-hidden rounded-[18px] bg-fw-surface shadow-[0_24px_60px_-20px_rgba(13,27,61,.55),0_0_0_1px_rgba(13,27,61,.08)]">
                <div class="flex items-center gap-2 px-4 pb-2 pt-3.5">
                    <h2 class="text-xl font-extrabold text-fw-text">{{ __('forumwright::chat.chats') }}</h2>
                    <a href="{{ route('forumwright.messages') }}" class="ms-auto text-sm font-bold no-underline">{{ __('forumwright::chat.open_messages') }}</a>
                </div>
                <div class="px-4 pb-2.5">
                    <label for="dock-search" class="sr-only">{{ __('forumwright::chat.search') }}</label>
                    <input id="dock-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('forumwright::chat.search') }}" autocomplete="off" class="min-h-10 w-full rounded-full border-0 bg-fw-bg px-4 text-[14px] text-fw-text placeholder:text-fw-muted focus:ring-2 focus:ring-fw-accent">
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto pb-2">
                    @if (trim($search) !== '' && mb_strlen(trim(ltrim($search, '@'))) >= 2)
                        @forelse ($panelData['found'] as $u)
                            <button type="button" wire:click="openUser({{ $u->id }})" wire:key="f-{{ $u->id }}" class="flex w-full items-center gap-3 px-4 py-2 text-start hover:bg-fw-bg">
                                @include('forumwright::partials.avatar', ['user' => $u, 'size' => 40])
                                <span class="min-w-0"><span class="block truncate font-semibold text-fw-text">{{ $u->display_name }}</span><span class="block truncate text-xs text-fw-muted"><bdi dir="ltr">{{ '@'.$u->handle }}</bdi></span></span>
                            </button>
                        @empty
                            <p class="px-4 py-3 text-sm text-fw-muted">{{ __('forumwright::chat.no_one') }}</p>
                        @endforelse
                    @else
                        @if ($panelData['online']->isNotEmpty())
                            <p class="px-4 pb-1 text-[11px] font-extrabold uppercase tracking-[.08em] text-fw-muted">{{ $word ? $word.' · ' : '' }}{{ __('forumwright::chat.online') }}</p>
                            <ul data-fw-scroll-hint class="flex gap-3 overflow-x-auto px-4 pb-3 pt-1">
                                @foreach ($panelData['online'] as $u)
                                    <li class="shrink-0"><button type="button" wire:click="openUser({{ $u->id }})" class="flex w-12 flex-col items-center gap-1">
                                        <span class="relative">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 44])<span class="absolute bottom-0 end-0 size-3 rounded-full bg-green-500" style="box-shadow: 0 0 0 2px var(--fw-surface)"></span></span>
                                        <span class="w-full truncate text-center text-[11px] text-fw-text">{{ $u->firstName() }}</span>
                                    </button></li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($panelData['requests'] > 0)
                            <a href="{{ route('forumwright.messages', ['show' => 'requests']) }}" class="mx-4 mb-2 flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm font-bold text-amber-900 no-underline dark:bg-amber-950/40 dark:text-amber-100">{{ trans_choice('forumwright::chat.requests', $panelData['requests'], ['count' => $panelData['requests']]) }} <span class="ms-auto" aria-hidden="true">›</span></a>
                        @endif
                        @forelse ($panelData['inbox'] as $row)
                            @php $c = $row['conversation']; $first = $c->is_group ? null : $row['others']->first(); $title = $c->title ?: $row['others']->pluck('display_name')->join(', '); @endphp
                            <button type="button" wire:click="openConversation({{ $c->id }})" wire:key="ib-{{ $c->id }}-{{ $row['request'] ? 'r' : 'a' }}" class="flex w-full items-center gap-3 px-4 py-2 text-start hover:bg-fw-bg {{ $row['unread'] ? 'bg-fw-accent-soft/60' : '' }}">
                                @if ($first)@include('forumwright::partials.avatar', ['user' => $first, 'size' => 44])@else<span class="grid size-11 shrink-0 place-items-center rounded-full bg-fw-accent-soft text-sm font-extrabold text-fw-accent">{{ $row['others']->count() + 1 }}</span>@endif
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center gap-1.5 text-[14px] text-fw-text {{ $row['unread'] ? 'font-extrabold' : 'font-semibold' }}"><span class="truncate">{{ $title }}</span>@if ($row['request'])<span class="shrink-0 rounded-full bg-amber-100 px-1.5 text-[10px] font-extrabold uppercase tracking-wide text-amber-900 dark:bg-amber-900/50 dark:text-amber-100">{{ __('forumwright::chat.request') }}</span>@endif</span>
                                    <span class="block truncate text-[13px] {{ $row['unread'] ? 'font-bold text-fw-accent' : 'text-fw-muted' }}">@php $drawn = app(\Forumwright\Messaging\MessageKinds::class)->line($row['last'], $me); @endphp@if ($drawn === null && $row['last']?->user_id === $me->id){{ __('forumwright::chat.you') }}: @endif{{ $drawn ?? ($row['last'] ? ($row['last']->deleted_at ? __('forumwright::messages.deleted') : (\Illuminate\Support\Str::limit($row['last']->body, 60) ?: __('forumwright::messages.picture'))) : '') }}</span>
                                </span>
                                <span class="flex shrink-0 flex-col items-end gap-1"><span class="text-[11px] text-fw-muted">{{ $c->last_message_at?->shortAbsoluteDiffForHumans() }}</span>@if ($row['unread'])<span class="size-2.5 rounded-full bg-fw-accent"><span class="sr-only">{{ __('forumwright::chat.new_messages') }}</span></span>@endif</span>
                            </button>
                        @empty
                            <div class="px-4 py-5 text-center"><p class="font-bold text-fw-text">{{ __('forumwright::chat.none') }}</p><p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::chat.none_help') }}</p></div>
                        @endforelse
                    @endif
                </div>
            </section>
        @endif
        <button type="button" wire:click="togglePanel" aria-expanded="{{ $panelData !== null ? 'true' : 'false' }}"
                class="inline-flex min-h-12 items-center gap-2.5 rounded-full bg-[#14213d] py-2 pe-4 ps-4 font-extrabold text-white shadow-[0_14px_30px_-12px_rgba(13,27,61,.7)] hover:brightness-110 dark:bg-fw-accent dark:text-fw-on-accent"
                x-bind:aria-label="count > 0 ? @js(__('forumwright::chat.open_chats')) + ' · ' + (count === 1 ? @js(trans_choice('forumwright::chat.unread', 1)) : @js(trans_choice('forumwright::chat.unread', 2, ['count' => '__n__'])).replace('__n__', count)) : @js(__('forumwright::chat.open_chats'))">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>
            {{ __('forumwright::chat.chats') }}
            <span x-show="count > 0" x-cloak x-text="count > 99 ? '99+' : count" class="grid min-w-[22px] place-items-center rounded-full bg-fw-danger px-1.5 text-xs leading-[22px] text-fw-on-danger" aria-hidden="true">{{ $count }}</span>
        </button>
    </div>
</div>
@include('forumwright::livewire.partials.chat-phone')
</div>
