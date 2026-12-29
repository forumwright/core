@extends('forumwright::layouts.app', ['title' => __('forumwright::moderation.title'), 'noindex' => true])

@section('content')
    <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold text-fw-text">{{ __('forumwright::moderation.title') }}</h1>
                <p class="mt-1 text-fw-muted">{{ __('forumwright::moderation.intro') }}</p>
            </div>
            <nav aria-label="{{ __('forumwright::moderation.title') }}" data-fw-tabs class="flex gap-1 rounded-full border border-fw-line bg-fw-surface p-1 text-[15px] font-semibold">
                @foreach (['queue', 'decided'] as $t)
                    <a href="{{ route('forumwright.moderation', $t === 'queue' ? [] : ['tab' => $t]) }}" @if ($tab === $t) aria-current="page" @endif class="whitespace-nowrap rounded-full px-4 py-2 no-underline {{ $tab === $t ? 'bg-fw-text text-fw-surface' : 'text-fw-muted hover:text-fw-text' }}">{{ __('forumwright::moderation.tab_'.$t) }}@if ($t === 'queue' && count($items)) <span class="ms-1 rounded-full bg-fw-danger px-1.5 text-xs text-fw-on-danger">{{ count($items) }}</span>@endif</a>
                @endforeach
            </nav>
        </div>
        @if ($errors->any())<p class="mb-4 font-semibold text-fw-danger" role="alert">{{ $errors->first() }}</p>@endif

        @if ($tab === 'queue')
            @forelse ($items as $item)
                <article class="fw-card mb-3.5 p-4 sm:p-5" aria-label="{{ __('forumwright::moderation.kind_'.$item['kind']) }}">
                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="rounded-full px-2.5 py-0.5 font-bold {{ $item['kind'] === 'report' ? 'bg-fw-danger/10 text-fw-danger' : ($item['kind'] === 'held' ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-100' : 'bg-fw-accent-soft text-fw-accent') }}">{{ __('forumwright::moderation.kind_'.$item['kind']) }}</span>
                        <span class="text-fw-muted">{{ __('forumwright::moderation.type_'.$item['type']) }}</span>
                        @if ($item['kind'] === 'report')
                            <span class="text-fw-muted">· {{ trans_choice('forumwright::moderation.reports', $item['count'], ['count' => $item['count']]) }}:
                                {{ collect($item['reasons'])->map(fn ($n, $r) => __('forumwright::messages.reason_'.$r).($n > 1 ? ' ×'.$n : ''))->implode(', ') }}</span>
                        @endif
                        @if ($item['since'])<span class="ms-auto text-fw-muted">{{ \Illuminate\Support\Carbon::parse($item['since'])->diffForHumans() }}</span>@endif
                    </div>
                    <div class="mt-3 flex min-w-0 gap-3">
                        @php($rowVia = $item['subject']->via ?? null)
                        @if ($item['author'] && $rowVia)@include('forumwright::networks.styles')@include('forumwright::networks.avatar', ['user' => $item['author'], 'size' => 38, 'via' => $rowVia])@elseif ($item['author'])@include('forumwright::partials.avatar', ['user' => $item['author'], 'size' => 38])@endif
                        <div class="min-w-0 flex-1">
                            <p class="text-sm"><strong class="text-fw-text">{{ $item['author']?->display_name ?? __('forumwright::members.deleted_member') }}</strong>
                                @if ($rowVia){{-- not a member: a level of trust would say nothing --}} @include('forumwright::networks.from', ['via' => $rowVia]) @elseif ($item['author'])<span class="text-fw-muted"><bdi dir="ltr">{{ '@'.$item['author']->handle }}</bdi> · {{ __('forumwright::moderation.joined', ['when' => $item['author']->created_at?->diffForHumans()]) }} · {{ __('forumwright::moderation.trust', ['level' => $item['author']->trust_level]) }}</span>@endif</p>
                            @if ($item['gone'])
                                <p class="mt-1 text-fw-muted">{{ __('forumwright::moderation.gone') }}</p>
                            @else
                                @if ($item['title'])<p class="mt-1 font-bold text-fw-text">@if ($item['url'])<a href="{{ $item['url'] }}" class="text-fw-text">{{ $item['title'] }}</a>@else{{ $item['title'] }}@endif</p>@endif
                                @if ($item['excerpt'])<p class="mt-1 whitespace-pre-line break-words text-fw-text">{{ $item['excerpt'] }}</p>@endif
                            @endif
                            @if (! empty($item['answers']))<div class="mt-3">@include('forumwright::joining.answers', ['answers' => $item['answers']])</div>@elseif (! empty($item['spared']))<p class="mt-2 text-fw-muted">{{ __('forumwright::joining.not_asked_'.$item['spared']) }}</p>@endif
                            @if (! empty($item['notes']))<p class="mt-2 text-sm text-fw-muted">{{ __('forumwright::moderation.reporters_said') }} “{{ implode('” · “', $item['notes']) }}”</p>@endif
                            @if (! empty($item['reporters']))<p class="mt-1 text-xs text-fw-muted">{{ __('forumwright::moderation.reported_by', ['names' => implode(', ', $item['reporters'])]) }}</p>@endif
                        </div>
                    </div>
                    <form method="POST" action="{{ route('forumwright.moderation.decide') }}" class="mt-4 grid gap-2.5 border-t border-fw-line pt-4 sm:grid-cols-[auto_1fr]">
                        @csrf
                        <input type="hidden" name="type" value="{{ $item['type'] }}"><input type="hidden" name="id" value="{{ $item['id'] }}">
                        <label class="sr-only" for="why-{{ $item['type'] }}-{{ $item['id'] }}">{{ __('forumwright::moderation.reason') }}</label>
                        <select id="why-{{ $item['type'] }}-{{ $item['id'] }}" name="reason" class="fw-input">@if ($item['type'] === 'member')<option value="">{{ __('forumwright::moderation.no_reason') }}</option>@endif
                            @foreach (\Forumwright\Moderation\ModQueue::REASONS as $r)<option value="{{ $r }}" @selected($item['kind'] === 'report' && array_key_first($item['reasons']) === $r)>{{ __('forumwright::moderation.reason_'.$r) }}</option>@endforeach
                        </select>
                        <label class="sr-only" for="note-{{ $item['type'] }}-{{ $item['id'] }}">{{ __('forumwright::moderation.note') }}</label>
                        <input id="note-{{ $item['type'] }}-{{ $item['id'] }}" name="note" maxlength="500" placeholder="{{ __('forumwright::moderation.note_placeholder') }}" class="fw-input min-w-0">
                        <div class="flex flex-wrap gap-2 sm:col-span-2">
                            <button name="action" value="keep" class="fw-btn {{ $item['type'] === 'member' ? 'fw-btn-primary' : 'fw-btn-ghost' }}">{{ __('forumwright::moderation.action_keep_'.$item['type']) }}</button>
                            @if ($item['type'] !== 'profile')
                                <button name="action" value="remove" class="fw-btn {{ $item['type'] === 'member' ? 'fw-btn-ghost text-fw-danger' : 'bg-fw-danger font-bold text-fw-on-danger hover:opacity-90' }}">{{ __('forumwright::moderation.action_remove_'.$item['type']) }}</button>
                            @endif
                            @if (in_array($item['type'], ['post', 'reply'], true))
                                <button name="action" value="spam" class="fw-btn fw-btn-ghost text-fw-danger">{{ __('forumwright::moderation.action_spam') }}</button>
                            @endif
                            @if ($item['author'] && $viewer->can('admin.access') && $viewer->can('moderate.members'))<a href="{{ \Forumwright\Admin\Resources\Members\MembersResource::getUrl('view', ['record' => $item['author']], panel: 'admin') }}" class="fw-btn fw-btn-quiet ms-auto">{{ __('forumwright::moderation.open_member') }}</a>@endif
                        </div>
                    </form>
                </article>
            @empty
                <section class="fw-card p-8 text-center">
                    <p class="text-xl font-extrabold text-fw-text">{{ __('forumwright::moderation.empty') }}</p>
                    <p class="mt-2 text-fw-muted">{{ __('forumwright::moderation.empty_help') }}</p>
                </section>
            @endforelse
        @else
            <ul class="fw-card divide-y divide-fw-line p-0">
                @forelse ($history as $h)
                    <li class="flex flex-wrap items-baseline gap-x-2 gap-y-1 px-4 py-3 text-sm">
                        <strong class="text-fw-text">{{ $h->actor?->display_name ?? __('forumwright::moderation.automatic') }}</strong>
                        <span class="text-fw-text">{{ __('forumwright::moderation.history_'.($h->subject_type !== 'member' ? substr($h->action, 4) : ($h->action === 'mod.keep' ? 'let_in' : 'turned_away')), ['type' => __('forumwright::moderation.type_'.$h->subject_type)]) }}</span>
                        @if (! empty($h->details['reason']) && $h->action !== 'mod.keep')<span class="rounded-full bg-fw-bg px-2 py-0.5 font-semibold text-fw-muted">{{ __('forumwright::moderation.reason_'.$h->details['reason']) }}</span>@endif
                        @if (! empty($h->details['note']))<span class="text-fw-muted">“{{ $h->details['note'] }}”</span>@endif
                        <span class="ms-auto text-fw-muted">{{ \Illuminate\Support\Carbon::parse($h->created_at)->diffForHumans() }}</span>
                    </li>
                @empty
                    <li class="p-6 text-center text-fw-muted">{{ __('forumwright::moderation.history_empty') }}</li>
                @endforelse
            </ul>
        @endif
    </div>
@endsection
