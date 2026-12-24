{{--
    Chat on a phone (below 1024px): a chat head over the page, the newest message beside it for a moment, and a full-screen
    sheet with the chats, then one chat. The sheet follows the visible viewport (visualViewport), so the composer sits on
    the keyboard, never behind it, on iOS and Android; the page under it doesn't scroll. Back (Android, or the browser's)
    goes from a chat to the list, then closes. Bottom bars an extension adds can set --fw-bottom-bar to stay clear.
--}}
<div class="lg:hidden"
     x-data="{
        vh: 0, top: 0,
        fit() { const v = window.visualViewport; if (! v) return; this.vh = v.height; this.top = v.offsetTop },
     }"
     x-init="const v = window.visualViewport; fit(); v?.addEventListener('resize', () => fit()); v?.addEventListener('scroll', () => fit());
             $wire.$watch('sheet', (on) => {
                 {{-- Open: the page behind steps away (hidden, not reflowed, and inert for screen readers), so nothing shows
                      through iOS's glass bars and VoiceOver stays in the chat. --}}
                 document.documentElement.classList.toggle('fw-sheet-open', on);
                 document.querySelectorAll('body > header, body > main, body > footer, body > p[role=note]').forEach((el) => el.toggleAttribute('inert', on));
             });
             {{-- Back steps out the way you came in: a chat to the list, the list to the page. The entries are added when tapped
                  (Chrome skips ones a page adds later), one for the sheet and one for each chat opened. --}}
             addEventListener('popstate', () => { if (! $wire.sheet) return; history.state?.fwChat === 'list' ? $wire.back() : $wire.closeSheet() });
             window.fwChatStep = (to) => { if (history.state?.fwChat !== to) history.pushState({ fwChat: to }, '') };"
     @if ($sheet && $active) wire:poll.4s.visible @endif>

    @unless ($sheet)
        {{-- The newest message, beside the head, until it's opened or dismissed. --}}
        @if ($peek && $peekUser)
            <div x-data x-init="setTimeout(() => $wire.dismissPeek(), 7000)" class="fixed end-3 z-40 w-[min(17rem,calc(100vw-6rem))]" style="bottom: calc(5.75rem + env(safe-area-inset-bottom) + var(--fw-bottom-bar, 0px))" role="status">
                <button type="button" wire:click="openConversation({{ (int) substr($peek['key'], 1) }}, true)" x-on:click="fwChatStep('list'); fwChatStep('chat')" class="block w-full rounded-[18px] rounded-ee-md bg-fw-surface px-3.5 py-2.5 text-start shadow-[0_18px_40px_-16px_rgba(13,27,61,.55),0_0_0_1px_rgba(13,27,61,.08)]">
                    <span class="block text-xs font-extrabold text-fw-accent">{{ $peekUser->display_name }}</span>
                    <span class="mt-0.5 line-clamp-2 block text-[15px] text-fw-text">{{ $peek['body'] }}</span>
                </button>
            </div>
        @endif
        {{-- It steps aside while it would lie over the button that sends a form: "Post reply" is what somebody wants to press there. --}}
        <button type="button" wire:click="openSheet" data-fw-chat-head
                x-data="{ aside: false, look() {
                    const a = $el.getBoundingClientRect(), near = (b) => { const r = b.getBoundingClientRect(); return r.width > 0 && r.right > a.left - 8 && r.left < a.right + 8 && r.bottom > a.top - 8 && r.top < a.bottom + 8 };
                    this.aside = [...document.querySelectorAll('main form button:not([type=button])')].some(near);
                } }"
                x-init="look(); new ResizeObserver(() => look()).observe(document.body)" x-on:scroll.window.passive.debounce.80ms="look()"
                x-bind:class="aside && 'invisible opacity-0'"
                x-on:click="fwChatStep('list')" class="fixed end-4 z-40 grid transition-[opacity,visibility] duration-150 size-[60px] place-items-center rounded-full shadow-[0_14px_30px_-10px_rgba(13,27,61,.65)] ring-4 ring-fw-surface {{ $peekUser ? 'bg-fw-surface' : 'bg-[#14213d] text-white dark:bg-fw-accent dark:text-fw-on-accent' }}" style="bottom: calc(1rem + env(safe-area-inset-bottom) + var(--fw-bottom-bar, 0px))"
                x-bind:aria-label="count > 0 ? @js(__('forumwright::chat.open_chats')) + ' · ' + count : @js(__('forumwright::chat.open_chats'))">
            @if ($peekUser)
                @include('forumwright::partials.avatar', ['user' => $peekUser, 'size' => 60])
            @else
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H8l-4 4z"/></svg>
            @endif
            <span x-show="count > 0" x-cloak x-text="count > 99 ? '99+' : count" class="absolute -end-1 -top-1 grid min-w-6 place-items-center rounded-full bg-fw-danger px-1.5 text-xs font-extrabold leading-6 text-fw-on-danger ring-2 ring-fw-surface" aria-hidden="true">{{ $count }}</span>
        </button>
    @else
        <section class="fixed inset-x-0 z-50 flex flex-col bg-fw-surface" x-bind:style="vh ? `top: ${top}px; height: ${vh}px` : 'top: 0; height: 100dvh'"
                 role="dialog" aria-modal="true" aria-label="{{ $phoneChat ? $phoneChat['title'] : __('forumwright::chat.chats') }}">

            @if ($phoneChat === null)
                {{-- The list. --}}
                <div class="flex items-center gap-2.5 px-3 pb-2" style="padding-top: max(.75rem, env(safe-area-inset-top))">
                    <button type="button" x-on:click="history.state?.fwChat ? history.back() : $wire.closeSheet()" class="grid size-11 shrink-0 place-items-center rounded-xl bg-fw-bg text-fw-text" aria-label="{{ __('forumwright::ui.close') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
                    <h2 class="text-[22px] font-extrabold text-fw-text">{{ __('forumwright::chat.chats') }}</h2>
                    <a href="{{ route('forumwright.messages') }}" class="ms-auto inline-flex min-h-11 items-center px-2 text-[15px] font-bold no-underline">{{ __('forumwright::chat.open_messages') }}</a>
                </div>
                <div class="px-3.5 pb-2.5">
                    <label for="dock-search-p" class="sr-only">{{ __('forumwright::chat.search') }}</label>
                    <input id="dock-search-p" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('forumwright::chat.search') }}" autocomplete="off" enterkeyhint="search"
                           class="min-h-11 w-full rounded-full border-0 bg-fw-bg px-4 text-[16px] text-fw-text placeholder:text-fw-muted focus:ring-2 focus:ring-fw-accent">
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain" style="padding-bottom: env(safe-area-inset-bottom)">
                    @if (mb_strlen(trim(ltrim($search, '@'))) >= 2)
                        @forelse ($panelData['found'] as $u)
                            <button type="button" wire:click="openUser({{ $u->id }}, true)" x-on:click="fwChatStep('chat')" wire:key="pf-{{ $u->id }}" class="flex min-h-16 w-full items-center gap-3 px-3.5 py-2 text-start active:bg-fw-bg">
                                @include('forumwright::partials.avatar', ['user' => $u, 'size' => 48])
                                <span class="min-w-0"><span class="block truncate text-[16px] font-bold text-fw-text">{{ $u->display_name }}</span><span class="block truncate text-sm text-fw-muted"><bdi dir="ltr">{{ '@'.$u->handle }}</bdi></span></span>
                            </button>
                        @empty
                            <p class="px-4 py-4 text-fw-muted">{{ __('forumwright::chat.no_one') }}</p>
                        @endforelse
                    @else
                        @if ($panelData['online']->isNotEmpty())
                            <p class="px-4 pb-1 text-xs font-extrabold uppercase tracking-[.08em] text-fw-muted">{{ $word ? $word.' · ' : '' }}{{ __('forumwright::chat.online') }}</p>
                            <ul data-fw-scroll-hint class="flex gap-3.5 overflow-x-auto px-3.5 pb-3 pt-1">
                                @foreach ($panelData['online'] as $u)
                                    <li class="shrink-0"><button type="button" wire:click="openUser({{ $u->id }}, true)" x-on:click="fwChatStep('chat')" class="flex w-[60px] flex-col items-center gap-1">
                                        <span class="relative">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 58])<span class="absolute bottom-0.5 end-0.5 size-3.5 rounded-full bg-green-500" style="box-shadow: 0 0 0 3px var(--fw-surface)"></span></span>
                                        <span class="w-full truncate text-center text-xs text-fw-text">{{ $u->firstName() }}</span>
                                    </button></li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($panelData['requests'] > 0)
                            <a href="{{ route('forumwright.messages', ['show' => 'requests']) }}" class="mx-3.5 mb-2 flex min-h-11 items-center gap-2 rounded-xl bg-amber-50 px-3 text-[15px] font-bold text-amber-900 no-underline dark:bg-amber-950/40 dark:text-amber-100">{{ trans_choice('forumwright::chat.requests', $panelData['requests'], ['count' => $panelData['requests']]) }} <span class="ms-auto" aria-hidden="true">›</span></a>
                        @endif
                        @forelse ($panelData['inbox'] as $row)
                            @php $c = $row['conversation']; $first = $c->is_group ? null : $row['others']->first(); $title = $c->title ?: $row['others']->pluck('display_name')->join(', '); @endphp
                            <button type="button" wire:click="openConversation({{ $c->id }}, true)" x-on:click="fwChatStep('chat')" wire:key="pib-{{ $c->id }}-{{ $row['request'] ? 'r' : 'a' }}" class="flex min-h-[72px] w-full items-center gap-3 px-3.5 py-2 text-start active:bg-fw-bg">
                                @if ($first)@include('forumwright::partials.avatar', ['user' => $first, 'size' => 54])@else<span class="grid size-[54px] shrink-0 place-items-center rounded-full bg-fw-accent-soft font-extrabold text-fw-accent">{{ $row['others']->count() + 1 }}</span>@endif
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center gap-1.5 text-[16px] text-fw-text {{ $row['unread'] ? 'font-extrabold' : 'font-semibold' }}"><span class="truncate">{{ $title }}</span>@if ($row['request'])<span class="shrink-0 rounded-full bg-amber-100 px-1.5 text-[10px] font-extrabold uppercase tracking-wide text-amber-900 dark:bg-amber-900/50 dark:text-amber-100">{{ __('forumwright::chat.request') }}</span>@endif</span>
                                    <span class="block truncate text-[14px] {{ $row['unread'] ? 'font-bold text-fw-accent' : 'text-fw-muted' }}">@if ($row['last']?->user_id === $me->id){{ __('forumwright::chat.you') }}: @endif{{ $row['last'] ? ($row['last']->deleted_at ? __('forumwright::messages.deleted') : (\Illuminate\Support\Str::limit($row['last']->body, 60) ?: __('forumwright::messages.picture'))) : '' }} · {{ $c->last_message_at?->shortAbsoluteDiffForHumans() }}</span>
                                </span>
                                @if ($row['unread'])<span class="size-3 shrink-0 rounded-full bg-fw-accent"><span class="sr-only">{{ __('forumwright::chat.new_messages') }}</span></span>@endif
                            </button>
                        @empty
                            <div class="px-6 py-10 text-center"><p class="text-lg font-bold text-fw-text">{{ __('forumwright::chat.none') }}</p><p class="mt-1 text-fw-muted">{{ __('forumwright::chat.none_help') }}</p></div>
                        @endforelse
                    @endif
                </div>
            @else
                {{-- One chat. --}}
                @php $w = $phoneChat; $k = $w['key']; $name = $w['first']?->display_name ?? $w['title']; @endphp
                <div class="flex items-center gap-2.5 px-2.5 pb-2.5 text-white" style="padding-top: max(.6rem, env(safe-area-inset-top)); background: linear-gradient(135deg, #1b3a80, color-mix(in oklab, var(--fw-accent) 62%, #0b1530))">
                    <button type="button" x-on:click="history.state?.fwChat === 'chat' ? history.back() : $wire.back()" class="grid size-11 shrink-0 place-items-center rounded-xl bg-white/15" aria-label="{{ __('forumwright::messages.back') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" class="rtl:-scale-x-100" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
                    <span class="relative shrink-0">
                        @if ($w['first'])@include('forumwright::partials.avatar', ['user' => $w['first'], 'size' => 40])@else<span class="grid size-10 place-items-center rounded-full bg-white/20 text-sm font-extrabold">{{ $w['people']->count() + 1 }}</span>@endif
                        @if ($w['online'])<span class="absolute -bottom-0.5 -end-0.5 size-3 rounded-full bg-green-500" style="box-shadow: 0 0 0 2px #2b59c3"></span>@endif
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-1.5 text-[16px] font-bold"><span class="truncate">{{ $w['title'] }}</span></span>
                        <span class="block truncate text-xs text-white/85">{{ $w['label'] ? $w['label'].' · ' : '' }}@if ($w['online']){{ __('forumwright::chat.active_now') }}@elseif ($w['conversation']?->is_group){{ trans_choice('forumwright::chat.people', $w['people']->count() + 1, ['count' => $w['people']->count() + 1]) }}@elseif ($w['first'])<bdi dir="ltr">{{ '@'.$w['first']->handle }}</bdi>@endif</span>
                    </span>
                    @if ($w['conversation'])
                        <a href="{{ route('forumwright.messages.show', $w['conversation']) }}" class="grid size-11 shrink-0 place-items-center rounded-xl bg-white/15 text-white no-underline" aria-label="{{ __('forumwright::chat.open_full') }}"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-8 8M10 6H5v13h13v-5"/></svg></a>
                    @endif
                </div>
                @include('forumwright::livewire.partials.chat-body', ['phone' => true])
            @endif
        </section>
    @endunless
</div>
