{{-- One chat's body (a dock window on a desktop, the full-screen chat on a phone): the request bar, the thread and the composer.
     Takes $w (the window), $k (its key), $me, $reactions, $pictures, $problems and $phone (bigger type and targets, a 16px field so iOS doesn't zoom). --}}
                @if ($w['state'] === 'request')
                    <div class="border-b border-fw-line bg-amber-50 px-3.5 py-3 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">
                        <p>{{ __('forumwright::messages.request_help') }}</p>
                        <div class="mt-2 flex gap-2">
                            <button type="button" wire:click="accept('{{ $k }}')" class="fw-btn fw-btn-primary !min-h-10 flex-1">{{ __('forumwright::messages.accept') }}</button>
                            <button type="button" wire:click="decline('{{ $k }}')" class="fw-btn fw-btn-ghost !min-h-10 flex-1">{{ __('forumwright::messages.decline') }}</button>
                        </div>
                    </div>
                @endif

                <ol wire:key="thread-{{ $k }}-{{ $w['conversation']?->last_message_id ?? 0 }}" x-data="{ pinned: true }" x-on:scroll.passive="pinned = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 48"
                    x-init="const go = () => { if (pinned) $el.scrollTop = $el.scrollHeight }; $nextTick(go); $el.querySelectorAll('img').forEach(i => i.complete || i.addEventListener('load', go, { once: true }));
                            {{-- Reading at the end, it stays at the end as lines arrive (typing, seen); reading further up, it stays put. --}}
                            new MutationObserver(go).observe($el, { childList: true, subtree: true, characterData: true })"
                    class="flex min-h-0 flex-1 flex-col gap-1.5 overflow-y-auto overscroll-contain bg-fw-bg/40 px-3 py-3 {{ $phone ? 'text-[15px]' : 'text-[14px]' }} leading-snug" aria-live="polite">
                    @if ($w['state'] === 'new')
                        <li class="m-auto max-w-[16rem] text-center text-sm text-fw-muted">
                            @include('forumwright::partials.avatar', ['user' => $w['first'], 'size' => 56])
                            <p class="mt-2">{{ $w['why'] ?? __('forumwright::chat.say_hi', ['name' => $name]) }}</p>
                        </li>
                    @endif
                    @foreach ($w['thread'] as $i => $m)
                        @php
                            $mine = $m->user_id === $me->id;
                            $prev = $w['thread'][$i - 1] ?? null;
                            $at = \Forumwright\Members\Zones::reader($m->created_at);
                            $newDay = ! $prev || \Forumwright\Members\Zones::reader($prev->created_at)?->toDateString() !== $at?->toDateString();
                            $counts = $m->reactions->groupBy('emoji')->map->count();
                            $rowCard = $w['state'] === 'active' && ($rowCard = app(\Forumwright\Embeds\Embeds::class)->message($m))->toHtml() !== '' ? $rowCard : null;
                            $showName = $w['conversation']?->is_group && ! $mine && (! $prev || $prev->user_id !== $m->user_id);
                        @endphp
                        @if ($newDay)<li class="my-1 self-center text-[11px] font-semibold text-fw-muted">{{ $at?->isToday() ? __('forumwright::messages.today') : $at?->isoFormat('ll') }}</li>@endif
                        @if ($drawn = app(\Forumwright\Messaging\MessageKinds::class)->view($m))
                            <li wire:key="dm-{{ $m->id }}" class="self-stretch">@include($drawn, ['m' => $m, 'me' => $me, 'can' => $w['state'] === 'active'])</li>
                            @continue
                        @endif
                        <li wire:key="dm-{{ $m->id }}" x-data="{ tools: false }" x-on:click.outside="tools = false" x-on:keydown.escape="if (tools) { $event.stopPropagation(); tools = false; $refs.more.focus() }" class="group flex max-w-[82%] flex-col {{ $mine ? 'items-end self-end' : 'items-start self-start' }}">
                            @if ($showName)<span class="mx-2 mb-0.5 text-[11px] font-bold text-fw-accent">{{ $m->author?->display_name ?? __('forumwright::members.deleted_member') }}</span>@endif
                            <div x-on:click="if (matchMedia('(hover: none)').matches && ! $event.target.closest('a')) tools = ! tools" class="relative rounded-2xl px-3 py-2 outline-offset-2 outline-fw-accent has-[[data-fw-more]:focus-visible]:outline-2 {{ $m->deleted_at ? 'border border-dashed border-fw-line italic text-fw-muted' : ($mine ? 'rounded-ee-md bg-fw-accent text-fw-on-accent' : 'rounded-es-md bg-fw-surface text-fw-text ring-1 ring-fw-line') }}">
                                @if ($m->deleted_at)
                                    {{ __('forumwright::messages.deleted') }}
                                @else
                                    @if ($m->replyTo)
                                        <span class="mb-1 block border-s-[3px] ps-2 text-xs {{ $mine ? 'border-fw-on-accent/50 text-fw-on-accent' : 'border-fw-accent text-fw-muted' }}"><strong class="block">{{ $m->replyTo->author?->display_name ?? __('forumwright::members.deleted_member') }}</strong><span class="line-clamp-1">{{ $m->replyTo->deleted_at ? __('forumwright::messages.deleted') : \Illuminate\Support\Str::limit($m->replyTo->body, 80) }}</span></span>
                                    @endif
                                    @if ($m->attachment_path)
                                        <a href="{{ route('forumwright.messages.attachment', $m) }}" target="_blank" rel="noopener" class="mb-1 block"><img src="{{ route('forumwright.messages.attachment', $m) }}" alt="{{ __('forumwright::messages.picture_from', ['name' => $m->author?->display_name ?? '']) }}" width="{{ $m->attachment_width }}" height="{{ $m->attachment_height }}" loading="lazy" class="h-auto max-h-48 w-auto max-w-full rounded-xl"></a>
                                    @endif
                                    @if ($m->body !== '')<span class="whitespace-pre-line break-words [&_a]:underline {{ $mine ? '[&_a]:text-fw-on-accent' : '' }}">{{ \Forumwright\Messaging\MessageFormatter::toHtml($m->body) }}</span>@endif
                                @endif
                                @if ($counts->isNotEmpty())
                                    <span class="absolute -bottom-3 {{ $mine ? 'start-1' : 'end-1' }} flex gap-0.5 rounded-full bg-fw-surface px-1.5 py-px text-[11px] text-fw-text shadow ring-1 ring-fw-line">@foreach ($counts as $emoji => $n)<span class="{{ $emoji === '♥' ? 'text-rose-600 dark:text-rose-400' : '' }}">{{ $emoji }}</span>@if ($n > 1)<span class="text-fw-muted">{{ $n }}</span>@endif @endforeach</span>
                                @endif
                                @if ($w['state'] === 'active' && ! $m->deleted_at)
                                    <x-forumwright::message-bar :$mine :big="$phone">
                                        @foreach ($reactions as $emoji)
                                            <button type="button" wire:click="react('{{ $k }}', {{ $m->id }}, @js($emoji))" class="grid {{ $phone ? 'size-10 text-lg' : 'size-7' }} place-items-center rounded-full hover:bg-fw-bg {{ $emoji === '♥' ? 'text-rose-600 dark:text-rose-400' : '' }}" aria-label="{{ __('forumwright::messages.react_with', ['emoji' => $emoji]) }}">{{ $emoji }}</button>
                                        @endforeach
                                        @if ($w['why'] === null)<button type="button" wire:click="reply('{{ $k }}', {{ $m->id }})" x-on:click="$nextTick(() => document.getElementById('dock-in-{{ $phone ? 'p' : 'd' }}-{{ $k }}')?.focus())" class="rounded-full px-2 {{ $phone ? 'min-h-10' : 'py-1' }} font-semibold hover:bg-fw-bg hover:text-fw-text">{{ __('forumwright::messages.reply') }}</button>@endif
                                        <span class="whitespace-nowrap px-1.5">{{ $at?->isoFormat('LT') }}</span>
                                    </x-forumwright::message-bar>
                                @endif
                            </div>
                            @if ($rowCard)<div class="fw-msg-card {{ $counts->isNotEmpty() ? 'mt-3' : '' }}">{{ $rowCard }}</div>@endif
                            @if ($counts->isNotEmpty() && $rowCard === null)
                                <span class="h-3" aria-hidden="true"></span>
                            @endif
                        </li>
                    @endforeach
                    @if ($w['typing'] !== [])
                        <li class="flex items-center gap-2 self-start text-xs text-fw-muted"><span class="inline-flex gap-1 rounded-full bg-fw-surface px-2.5 py-2 ring-1 ring-fw-line" aria-hidden="true">@include('forumwright::livewire.partials.typing-dots')</span>{{ trans_choice('forumwright::messages.typing', count($w['typing']), ['name' => implode(', ', $w['typing'])]) }}</li>
                    @endif
                    @if ($w['seen'] !== [])
                        <li class="self-end text-[11px] text-fw-muted">{{ __('forumwright::messages.seen_by', ['names' => implode(', ', $w['seen'])]) }}</li>
                    @endif
                </ol>

                @if (in_array($w['state'], ['active', 'new'], true) && $w['why'] === null)
                    <form wire:submit="send('{{ $k }}')" class="border-t border-fw-line bg-fw-surface p-2" @if ($phone) style="padding-bottom: max(.5rem, env(safe-area-inset-bottom))" @endif>
                        @if ($w['replying'])
                            <p class="mb-1.5 flex items-center gap-2 rounded-lg bg-fw-accent-soft px-2.5 py-1.5 text-xs text-fw-text"><span class="min-w-0 flex-1 truncate">↩ {{ __('forumwright::chat.replying', ['name' => $w['replying']->author?->display_name ?? '']) }}: {{ \Illuminate\Support\Str::limit($w['replying']->body, 60) }}</span><button type="button" wire:click="cancelReply('{{ $k }}')" class="font-bold" aria-label="{{ __('forumwright::messages.cancel') }}">×</button></p>
                        @endif
                        @if ($pictures[$k] ?? null)
                            <p class="mb-1.5 flex items-center gap-2 text-xs text-fw-muted"><span class="min-w-0 flex-1 truncate">📎 {{ __('forumwright::messages.picture') }}</span><button type="button" wire:click="clearPicture('{{ $k }}')" class="font-bold text-fw-text">{{ __('forumwright::messages.remove_picture') }}</button></p>
                        @endif
                        @if ($problem = $problems[$k] ?? (empty($pictures[$k]) ? $errors->first('pictures.'.$k) : null))<p class="fw-error mb-1.5 text-xs" role="alert">{{ $problem }}</p>@endif
                        <div class="flex items-center gap-1.5">
                            <label class="grid {{ $phone ? 'size-11' : 'size-9' }} shrink-0 cursor-pointer place-items-center rounded-xl bg-fw-accent-soft text-fw-accent hover:brightness-95" title="{{ __('forumwright::messages.add_picture') }}">
                                <span class="sr-only">{{ __('forumwright::messages.add_picture') }}</span>
                                <input type="file" accept="image/jpeg,image/png,image/gif,image/webp" wire:model="pictures.{{ $k }}" data-fw-smaller="8192" class="sr-only">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-6-6-9 8"/></svg>
                            </label>
                            <label for="dock-in-{{ $phone ? 'p' : 'd' }}-{{ $k }}" class="sr-only">{{ __('forumwright::chat.message_to', ['name' => $name]) }}</label>
                            <input id="dock-in-{{ $phone ? 'p' : 'd' }}-{{ $k }}" type="text" autocomplete="off" maxlength="{{ \Forumwright\Messaging\Messenger::MAX_BODY }}" wire:model.live.debounce.1000ms="drafts.{{ $k }}" placeholder="{{ __('forumwright::chat.message') }}"
                                   class="{{ $phone ? 'min-h-11 text-[16px]' : 'min-h-10 text-[14px]' }} min-w-0 flex-1 rounded-full border-0 bg-fw-bg px-4 text-fw-text placeholder:text-fw-muted focus:ring-2 focus:ring-fw-accent">
                            <button type="submit" class="grid {{ $phone ? 'size-11' : 'size-10' }} shrink-0 place-items-center rounded-full bg-fw-accent text-fw-on-accent hover:brightness-110" aria-label="{{ __('forumwright::messages.send') }}" wire:loading.attr="disabled" wire:target="send('{{ $k }}')"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" class="rtl:-scale-x-100" aria-hidden="true"><path d="M3 20 21 12 3 4v6l12 2-12 2z"/></svg></button>
                        </div>
                    </form>
                @elseif ($w['state'] === 'active')
                    <p class="border-t border-fw-line bg-fw-surface p-3 text-center text-sm text-fw-muted" @if ($phone) style="padding-bottom: max(.75rem, env(safe-area-inset-bottom))" @endif>{{ $w['why'] }}</p>
                @endif
