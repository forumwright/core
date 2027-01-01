@php
    $open = $current !== null || $composing;
    $nameOf = function ($c, $others) {
        if ($c->is_group) {
            return $c->title ?: $others->pluck('display_name')->take(3)->join(', ').($others->count() > 3 ? ' +'.($others->count() - 3) : '');
        }
        return $others->first()?->display_name ?? __('forumwright::members.deleted_member');
    };
@endphp
<div wire:poll.4s class="flex flex-wrap items-stretch gap-4" style="min-height: calc(100vh - 11rem)">
    {{-- Conversation list --}}
    <aside aria-label="{{ __('forumwright::messages.conversations') }}" class="fw-card {{ $open ? 'hidden lg:flex' : 'flex' }} min-w-0 flex-[1_1_20rem] flex-col overflow-hidden lg:max-w-[24rem]">
        <div class="flex items-center justify-between gap-2 px-4 pt-4 pb-2">
            <h1 class="text-xl font-extrabold text-fw-text">{{ __('forumwright::messages.title') }}</h1>
            @if ($canSend)
                <button type="button" wire:click="compose" class="fw-btn fw-btn-primary !min-h-10 !px-4" aria-label="{{ __('forumwright::messages.new') }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                    <span>{{ __('forumwright::messages.new_short') }}</span>
                </button>
            @endif
        </div>
        <div role="tablist" aria-label="{{ __('forumwright::messages.show') }}" class="flex flex-wrap gap-1 px-4 pb-3">
            @foreach (['all' => __('forumwright::messages.tab_all'), 'unread' => __('forumwright::messages.tab_unread'), 'requests' => __('forumwright::messages.tab_requests')] as $key => $label)
                <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="setTab('{{ $key }}')"
                    class="min-h-9 whitespace-nowrap rounded-full px-3 text-sm font-bold {{ $tab === $key ? 'bg-fw-text text-fw-surface' : 'bg-fw-bg text-fw-muted hover:text-fw-text' }}">
                    {{ $label }}@if ($key === 'requests' && $requests > 0) <span class="ms-1 rounded-full bg-amber-400 px-1.5 text-xs text-black">{{ $requests }}</span>@endif
                </button>
            @endforeach
        </div>
        @if ($tab === 'requests')
            <p class="mx-4 mb-3 rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-950 dark:bg-amber-950/40 dark:text-amber-100">{{ __('forumwright::messages.requests_help') }}</p>
        @endif
        <ul class="flex-1 overflow-y-auto px-2 pb-2">
            @forelse ($inbox as $row)
                @php
                    $c = $row['conversation']; $rowPeople = $row['others']; $last = $row['last']; $rowFirst = $rowPeople->first();
                    $active = $current?->id === $c->id;
                    $preview = $last === null ? '' : ($last->deleted_at ? __('forumwright::messages.deleted') : ($last->body !== '' ? $last->body : __('forumwright::messages.picture')));
                    $drawn = app(\Forumwright\Messaging\MessageKinds::class)->line($last, $me);
                    $prefix = $drawn === null && $last && $last->user_id === $me->id ? __('forumwright::messages.you').': ' : '';
                    $preview = $drawn ?? $preview;
                @endphp
                <li wire:key="conv-{{ $c->id }}">
                    <button type="button" wire:click="open({{ $c->id }})" class="flex w-full min-w-0 items-center gap-3 rounded-2xl p-2.5 text-start {{ $active ? 'bg-fw-accent-soft' : 'hover:bg-fw-bg' }}">
                        @if ($c->is_group)
                            <span class="fw-avatar shrink-0 bg-fw-text! text-fw-surface!" style="inline-size: 46px; font-size: 15px" aria-hidden="true">{{ mb_substr($nameOf($c, $rowPeople), 0, 1) }}</span>
                        @elseif ($rowFirst)
                            @include('forumwright::partials.avatar', ['user' => $rowFirst, 'size' => 46])
                        @endif
                        <span class="min-w-0 flex-1">
                            <span class="flex justify-between gap-2"><span class="truncate text-fw-text {{ $row['unread'] && ! $active ? 'font-extrabold' : 'font-semibold' }}">{{ $nameOf($c, $rowPeople) }}</span><span class="shrink-0 text-xs text-fw-muted">{{ $c->last_message_at?->shortRelativeDiffForHumans() }}</span></span>
                            <span class="mt-0.5 flex items-center justify-between gap-2"><span class="truncate text-sm {{ $row['unread'] && ! $active ? 'text-fw-text' : 'text-fw-muted' }}">{{ $prefix }}{{ $preview }}</span>
                                @if ($row['unread'] && ! $active)<span class="size-2.5 shrink-0 rounded-full bg-fw-accent" aria-label="{{ __('forumwright::messages.unread') }}"></span>@endif
                                @if ($row['me']->muted)<span class="shrink-0 text-xs text-fw-muted">{{ __('forumwright::messages.muted') }}</span>@endif
                            </span>
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-3 py-10 text-center">
                    <p class="font-semibold text-fw-text">{{ $tab === 'requests' ? __('forumwright::messages.no_requests') : __('forumwright::messages.empty_inbox') }}</p>
                    @if ($tab !== 'requests' && $canSend)<p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::messages.empty_inbox_help') }}</p>@endif
                </li>
            @endforelse
        </ul>
    </aside>

    {{-- Conversation / new message --}}
    <section aria-label="{{ __('forumwright::messages.conversation') }}" class="fw-card {{ $open ? 'flex' : 'hidden lg:flex' }} min-w-0 flex-[999_1_30rem] flex-col overflow-hidden">
        @if ($composing)
            <div class="flex items-center gap-2 border-b border-fw-line px-3 py-3">
                <button type="button" wire:click="back" class="fw-btn fw-btn-quiet !min-h-11 !px-3 lg:hidden" aria-label="{{ __('forumwright::messages.back') }}">&larr;</button>
                <h2 class="text-lg font-bold text-fw-text">{{ __('forumwright::messages.new') }}</h2>
            </div>
            <div class="border-b border-fw-line px-4 py-3">
                <label for="to" class="fw-label !mt-0">{{ __('forumwright::messages.to') }}</label>
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach ($recipients as $r)
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-fw-accent-soft py-1 ps-1 pe-2 text-sm font-semibold text-fw-text">
                            @include('forumwright::partials.avatar', ['user' => $r, 'size' => 24]){{ $r->display_name }}
                            <button type="button" wire:click="removeRecipient({{ $r->id }})" class="ms-0.5 text-fw-muted hover:text-fw-text" aria-label="{{ __('forumwright::messages.remove', ['name' => $r->display_name]) }}">&times;</button>
                        </span>
                    @endforeach
                    <input id="to" type="search" wire:model.live.debounce.250ms="search" autocomplete="off" placeholder="{{ __('forumwright::messages.to_placeholder') }}" class="fw-input min-w-40 flex-1 !py-2">
                </div>
                @error('to')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                @if ($found->isNotEmpty())
                    <ul class="mt-2 overflow-hidden rounded-xl border border-fw-line">
                        @foreach ($found as $f)
                            <li class="border-t border-fw-line first:border-t-0">
                                <button type="button" wire:click="addRecipient({{ $f['user']->id }})" @disabled($f['why'] !== null) class="flex w-full min-w-0 items-center gap-3 px-3 py-2 text-start hover:bg-fw-bg disabled:cursor-not-allowed disabled:opacity-60">
                                    @include('forumwright::partials.avatar', ['user' => $f['user'], 'size' => 32])
                                    <span class="min-w-0 flex-1"><span class="block truncate font-semibold text-fw-text">{{ $f['user']->display_name }}</span><span class="block truncate text-sm text-fw-muted">@if ($f['why'] ?? null){{ $f['why'] }}@else<bdi dir="ltr">{{ '@'.$f['user']->handle }}</bdi>@endif</span></span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if (count($to) > 1)
                    <label for="gtitle" class="fw-label">{{ __('forumwright::messages.group_name') }}</label>
                    <input id="gtitle" type="text" wire:model="title" maxlength="80" class="fw-input" placeholder="{{ __('forumwright::messages.group_name_placeholder') }}">
                @endif
            </div>
            <div class="flex-1"></div>
        @elseif ($current)
            @php $first = $others->first()?->user; $isGroup = $current->is_group; $people = $others->map(fn ($p) => $p->user)->filter(); @endphp
            <div class="flex items-center gap-1.5 border-b border-fw-line px-3 py-3 sm:gap-3">
                <button type="button" wire:click="back" class="fw-btn fw-btn-quiet !min-h-11 !px-3 lg:hidden" aria-label="{{ __('forumwright::messages.back') }}">&larr;</button>
                @if (! $isGroup && $first)
                    @include('forumwright::partials.avatar', ['user' => $first, 'size' => 42])
                @endif
                <div class="min-w-0 flex-1">
                    <h2 class="line-clamp-2 break-words text-base leading-tight font-bold text-fw-text">{{ $nameOf($current, $people) }}</h2>
                    <p class="truncate text-sm text-fw-muted">
                        @if ($isGroup){{ trans_choice('forumwright::messages.people', $people->count() + 1, ['count' => $people->count() + 1]) }}@elseif ($first)<bdi dir="ltr">{{ '@'.$first->handle }}</bdi>@endif
                    </p>
                </div>
                <x-forumwright::slot name="chat.actions" :conversation="$current" :other="$isGroup ? null : $first" :me="$me" :state="$state" place="messages" />
                @if ($state === 'active')
                    {{-- wire:ignore.self: the chat asks for news every four seconds, and an open menu stays open. --}}
                    <details wire:ignore.self class="relative sm:hidden" x-data x-on:click.outside="$el.removeAttribute('open')">
                        <summary class="fw-btn fw-btn-quiet !min-h-11 !px-3 list-none" aria-label="{{ __('forumwright::messages.more') }}"><x-fw::icon name="more" :size="20" class="inline-block align-middle" /></summary>
                        <div class="fw-card absolute end-0 z-30 mt-1 flex w-48 flex-col p-1 shadow-xl">
                            <button type="button" wire:click="toggleMute" class="rounded-lg px-3 py-2.5 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ $muted ? __('forumwright::messages.unmute') : __('forumwright::messages.mute') }}</button>
                            @if ($isGroup)
                                <button type="button" wire:click="leave" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::messages.leave_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_leave') }}" class="rounded-lg px-3 py-2.5 text-start font-semibold text-fw-text hover:bg-fw-bg">{{ __('forumwright::messages.leave') }}</button>
                            @elseif ($first)
                                <button type="button" wire:click="blockOther(false)" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::messages.block_confirm', ['name' => $first->display_name]) }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_block') }}" class="rounded-lg px-3 py-2.5 text-start font-semibold text-fw-danger hover:bg-fw-bg">{{ __('forumwright::messages.block') }}</button>
                            @endif
                        </div>
                    </details>
                    <span class="hidden items-center gap-1 sm:flex">
                    <button type="button" wire:click="toggleMute" class="fw-btn fw-btn-quiet !min-h-10 !px-3" aria-pressed="{{ $muted ? 'true' : 'false' }}">{{ $muted ? __('forumwright::messages.unmute') : __('forumwright::messages.mute') }}</button>
                    @if ($isGroup)
                        <button type="button" wire:click="leave" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::messages.leave_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_leave') }}" class="fw-btn fw-btn-quiet !min-h-10 !px-3">{{ __('forumwright::messages.leave') }}</button>
                    @elseif ($first)
                        <button type="button" wire:click="blockOther(false)" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::messages.block_confirm', ['name' => $first->display_name]) }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_block') }}" class="fw-btn fw-btn-quiet !min-h-10 !px-3 !text-fw-danger">{{ __('forumwright::messages.block') }}</button>
                    @endif
                    </span>
                @endif
            </div>

            @if ($state === 'request')
                <div class="mx-4 mt-4 flex flex-wrap items-center gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
                    <p class="min-w-0 flex-[1_1_16rem]"><strong>{{ __('forumwright::messages.request_title', ['name' => $first?->display_name ?? $nameOf($current, $people)]) }}</strong> {{ __('forumwright::messages.request_help') }}</p>
                    <span class="flex flex-wrap gap-2">
                        <button type="button" wire:click="accept" class="fw-btn bg-fw-text text-fw-surface">{{ __('forumwright::messages.accept') }}</button>
                        <button type="button" wire:click="decline" class="fw-btn border-current text-inherit">{{ __('forumwright::messages.decline') }}</button>
                        @if (! $isGroup)<button type="button" wire:click="blockOther(true)" class="fw-btn !text-fw-danger">{{ __('forumwright::messages.block_report') }}</button>@endif
                    </span>
                </div>
            @endif

            <ol wire:key="thread-{{ $current->id }}-{{ $current->last_message_id }}" x-data x-init="const go = () => { $el.scrollTop = $el.scrollHeight }; $nextTick(go); $el.querySelectorAll('img').forEach(i => i.complete || i.addEventListener('load', go, { once: true }))" class="flex flex-1 flex-col gap-2 overflow-y-auto px-4 py-4" style="max-height: calc(100vh - 20rem); min-height: 18rem" aria-live="polite">
                @if ($thread->count() >= $show)
                    <li class="self-center"><button type="button" wire:click="olderMessages" class="fw-btn fw-btn-ghost !min-h-9 text-sm">{{ __('forumwright::messages.older') }}</button></li>
                @endif
                @foreach ($thread as $i => $m)
                    @php
                        $mine = $m->user_id === $me->id;
                        $prev = $thread[$i - 1] ?? null;
                        $showName = $isGroup && ! $mine && (! $prev || $prev->user_id !== $m->user_id);
                        $at = \Forumwright\Members\Zones::reader($m->created_at);
                        $newDay = ! $prev || \Forumwright\Members\Zones::reader($prev->created_at)?->toDateString() !== $at?->toDateString();
                        $counts = $m->reactions->groupBy('emoji')->map->count();
                        $minePicked = $m->reactions->where('user_id', $me->id)->pluck('emoji')->all();
                    @endphp
                    @if ($newDay)
                        <li class="my-1 self-center rounded-full bg-fw-bg px-3 py-1 text-xs font-semibold text-fw-muted">{{ $at?->isToday() ? __('forumwright::messages.today') : $at?->isoFormat('LL') }}</li>
                    @endif
                    @if ($drawn = app(\Forumwright\Messaging\MessageKinds::class)->view($m))
                        <li wire:key="m-{{ $m->id }}" class="w-full max-w-xl self-center">@include($drawn, ['m' => $m, 'me' => $me, 'can' => $state === 'active'])</li>
                        @continue
                    @endif
                    <li wire:key="m-{{ $m->id }}" x-data="{ tools: false }" x-on:click.outside="tools = false" x-on:keydown.escape="if (tools) { $event.stopPropagation(); tools = false; $refs.more.focus() }" class="group flex max-w-[85%] flex-col sm:max-w-[70%] {{ $mine ? 'items-end self-end' : 'items-start self-start' }}">
                        @if ($showName)<span class="mx-3 mb-0.5 text-xs font-bold text-fw-accent">{{ $m->author?->display_name ?? __('forumwright::members.deleted_member') }}</span>@endif
                        <div x-on:click="if (matchMedia('(hover: none)').matches && ! $event.target.closest('a')) tools = ! tools" class="relative rounded-[18px] px-3.5 py-2.5 leading-relaxed outline-offset-2 outline-fw-accent has-[[data-fw-more]:focus-visible]:outline-2 {{ $m->deleted_at ? 'border border-dashed border-fw-line italic text-fw-muted' : ($mine ? 'rounded-ee-md bg-fw-accent text-fw-on-accent' : 'rounded-es-md bg-fw-bg text-fw-text') }}">
                            @if ($m->deleted_at)
                                {{ __('forumwright::messages.deleted') }}
                            @else
                                @if ($m->replyTo)
                                    <div class="mb-1.5 border-s-[3px] ps-2 text-sm {{ $mine ? 'border-fw-on-accent/50 text-fw-on-accent' : 'border-fw-accent text-fw-muted' }}">
                                        <strong class="block text-xs">{{ $m->replyTo->author?->display_name ?? __('forumwright::members.deleted_member') }}</strong>
                                        <span class="line-clamp-2">{{ $m->replyTo->deleted_at ? __('forumwright::messages.deleted') : \Illuminate\Support\Str::limit($m->replyTo->body, 140) }}</span>
                                    </div>
                                @endif
                                @if ($m->attachment_path)
                                    <a href="{{ route('forumwright.messages.attachment', $m) }}" target="_blank" rel="noopener" class="mb-1.5 block">
                                        <img src="{{ route('forumwright.messages.attachment', $m) }}" alt="{{ __('forumwright::messages.picture_from', ['name' => $m->author?->display_name ?? '']) }}" width="{{ $m->attachment_width }}" height="{{ $m->attachment_height }}" loading="lazy" class="h-auto max-h-80 w-auto max-w-full rounded-xl">
                                    </a>
                                @endif
                                @if ($m->body !== '')<span class="whitespace-pre-line break-words [&_a]:underline {{ $mine ? '[&_a]:text-fw-on-accent' : '' }}">{{ \Forumwright\Messaging\MessageFormatter::toHtml($m->body) }}</span>@endif
                            @endif
                            @if ($state === 'active' && ! $m->deleted_at)
                                <x-forumwright::message-bar :$mine>
                                    @foreach ($reactions as $emoji)
                                        <button type="button" wire:click="react({{ $m->id }}, @js($emoji))" class="grid size-10 place-items-center rounded-full text-lg hover:bg-fw-bg sm:size-7 sm:text-xs {{ $emoji === '♥' ? 'text-rose-600 dark:text-rose-400' : '' }}" aria-label="{{ __('forumwright::messages.react_with', ['emoji' => $emoji]) }}">{{ $emoji }}</button>
                                    @endforeach
                                    @if ($canSend)<button type="button" wire:click="replyToMessage({{ $m->id }})" class="rounded-full px-2 py-1 font-semibold hover:bg-fw-bg hover:text-fw-text">{{ __('forumwright::messages.reply') }}</button>@endif
                                    @if ($mine)
                                        <button type="button" wire:click="deleteMessage({{ $m->id }})" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::messages.delete_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::ui.do_delete') }}" class="rounded-full px-2 py-1 font-semibold hover:bg-fw-bg hover:text-fw-text">{{ __('forumwright::messages.delete') }}</button>
                                    @else
                                        <button type="button" wire:click="startReport({{ $m->id }})" class="rounded-full px-2 py-1 font-semibold hover:bg-fw-bg hover:text-fw-danger">{{ __('forumwright::messages.report') }}</button>
                                    @endif
                                </x-forumwright::message-bar>
                            @endif
                        </div>
                        @if ($state === 'active' && ($rowCard = app(\Forumwright\Embeds\Embeds::class)->message($m))->toHtml() !== '')<div class="fw-msg-card">{{ $rowCard }}</div>@endif
                        <div class="mx-2 mt-1 flex flex-wrap items-center gap-1.5 text-xs text-fw-muted">
                            @foreach ($counts as $emoji => $n)
                                <button type="button" wire:click="react({{ $m->id }}, @js($emoji))" @disabled($state !== 'active') class="rounded-full border px-2 py-0.5 text-fw-text {{ in_array($emoji, $minePicked, true) ? 'border-fw-accent bg-fw-accent-soft' : 'border-fw-line bg-fw-surface' }}" aria-label="{{ __('forumwright::messages.reaction', ['emoji' => $emoji, 'count' => $n]) }}"><span class="{{ $emoji === '♥' ? 'text-rose-600 dark:text-rose-400' : '' }}">{{ $emoji }}</span> {{ $n }}</button>
                            @endforeach
                            <span>{{ $at?->isoFormat('LT') }}</span>
                        </div>
                        @if ($reporting === $m->id)
                            <form wire:submit="sendReport" class="mt-2 flex flex-wrap items-center gap-2 rounded-xl border border-fw-line bg-fw-surface p-2 text-sm">
                                <label for="reason-{{ $m->id }}" class="font-semibold text-fw-text">{{ __('forumwright::messages.report_why') }}</label>
                                <select id="reason-{{ $m->id }}" wire:model="reportReason" class="fw-input !w-auto !py-1.5">
                                    @foreach (\Forumwright\Models\Report::REASONS as $r)<option value="{{ $r }}">{{ __('forumwright::messages.reason_'.$r) }}</option>@endforeach
                                </select>
                                <button type="submit" class="fw-btn fw-btn-primary !min-h-9">{{ __('forumwright::messages.send_report') }}</button>
                                <button type="button" wire:click="$set('reporting', null)" class="fw-btn fw-btn-quiet !min-h-9">{{ __('forumwright::messages.cancel') }}</button>
                            </form>
                        @endif
                    </li>
                @endforeach
                @if ($typing !== [])
                    <li class="flex items-center gap-2 self-start text-sm text-fw-muted"><span class="inline-flex gap-1 rounded-full bg-fw-bg px-3 py-2.5" aria-hidden="true">@include('forumwright::livewire.partials.typing-dots')</span>{{ trans_choice('forumwright::messages.typing', count($typing), ['name' => implode(', ', $typing)]) }}</li>
                @endif
                @if ($seen !== [])
                    <li class="me-2 self-end text-xs text-fw-muted">{{ __('forumwright::messages.seen_by', ['names' => implode(', ', $seen)]) }}</li>
                @endif
            </ol>
        @else
            <div class="grid flex-1 place-items-center p-10 text-center">
                <div>
                    <p class="text-lg font-bold text-fw-text">{{ __('forumwright::messages.pick') }}</p>
                    <p class="mt-1 text-fw-muted">{{ __('forumwright::messages.pick_help') }}</p>
                </div>
            </div>
        @endif

        @if ($composing || ($current && $state === 'active'))
            <form wire:submit="send" class="border-t border-fw-line p-3">
                @if (! $canSend)
                    <p class="fw-status">{{ $whyNot }}</p>
                @else
                    @if ($replying)
                        <div class="mb-2 flex items-start gap-2 rounded-xl bg-fw-bg px-3 py-2 text-sm">
                            <span class="min-w-0 flex-1 border-s-[3px] border-fw-accent ps-2"><strong class="block text-xs text-fw-text">{{ __('forumwright::messages.replying_to', ['name' => $replying->author?->display_name ?? '']) }}</strong><span class="line-clamp-1 text-fw-muted">{{ \Illuminate\Support\Str::limit($replying->body, 120) }}</span></span>
                            <button type="button" wire:click="cancelReply" class="text-fw-muted hover:text-fw-text" aria-label="{{ __('forumwright::messages.cancel_reply') }}">&times;</button>
                        </div>
                    @endif
                    @if ($picture && method_exists($picture, 'isPreviewable') && $picture->isPreviewable())
                        <div class="mb-2 flex items-center gap-3">
                            <img src="{{ $picture->temporaryUrl() }}" alt="" class="size-16 rounded-xl object-cover">
                            <button type="button" wire:click="clearPicture" class="fw-btn fw-btn-quiet !min-h-9">{{ __('forumwright::messages.remove_picture') }}</button>
                        </div>
                    @endif
                    <div class="rounded-2xl border-[1.5px] border-fw-line bg-fw-surface focus-within:border-fw-accent">
                        <label for="draft" class="sr-only">{{ __('forumwright::messages.message') }}</label>
                        <textarea id="draft" wire:model.live.debounce.1500ms="draft" rows="2" maxlength="{{ \Forumwright\Messaging\Messenger::MAX_BODY }}"
                            x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send() }"
                            placeholder="{{ $composing ? __('forumwright::messages.write_first') : __('forumwright::messages.write') }}"
                            class="block w-full resize-none rounded-2xl border-0 bg-transparent px-3.5 pt-3 pb-1 text-fw-text outline-none"></textarea>
                        <div class="flex flex-wrap items-center gap-1 px-2 pb-2">
                            <label class="grid size-10 cursor-pointer place-items-center rounded-xl text-fw-muted hover:bg-fw-bg hover:text-fw-text" title="{{ __('forumwright::messages.add_picture') }}">
                                <span class="sr-only">{{ __('forumwright::messages.add_picture') }}</span>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 12.5l-8.5 8.5a5 5 0 0 1-7-7L14 5.5a3.3 3.3 0 0 1 4.7 4.7L10.2 18.7a1.7 1.7 0 0 1-2.4-2.4L15.5 8.6"/></svg>
                                <input type="file" wire:model="picture" data-fw-smaller="8192" accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only">
                            </label>
                            <span wire:loading wire:target="picture" class="text-xs text-fw-muted">{{ __('forumwright::ui.uploading') }}</span>
                            <span class="ms-auto hidden text-xs text-fw-muted sm:inline">{{ __('forumwright::messages.enter_hint') }}</span>
                            <button type="submit" class="fw-btn fw-btn-primary ms-2 !min-h-10" wire:loading.attr="disabled" wire:target="send,picture">{{ __('forumwright::messages.send') }}</button>
                        </div>
                    </div>
                    @error('draft')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                    @error('picture')<p class="fw-error" role="alert">{{ $message }}</p>@enderror
                @endif
            </form>
        @endif
    </section>
    @if (session('fw-toast'))
        <p class="fw-status fixed inset-x-4 bottom-4 z-50 mx-auto max-w-md text-center shadow-lg" role="status">{{ session('fw-toast') }}</p>
    @endif
</div>
