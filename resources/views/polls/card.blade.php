{{-- A post's poll: vote (tiles), then results (bars). The vote form swaps the card in place (app.js), or posts and reloads without JavaScript. --}}
@php
    $polls = app(\Forumwright\Polls\Polls::class);
    $viewer = auth()->user();
    $mine = $polls->mine($viewer, $poll);
    $can = $polls->canVote($viewer, $poll);
    $results = $mine !== [] || $poll->ended() || ! $can;
    $total = max(1, (int) $poll->options->sum('votes_count'));
    $lead = (int) $poll->options->max('votes_count');
    $voters = $polls->voters($poll);
    $multi = $poll->max_choices > 1;
    $canEnd = $viewer && ! $poll->ended() && ($viewer->id === $poll->post->user_id || app(\Forumwright\Forum\PostAccess::class)->canModerate($viewer, $poll->post));
@endphp
<section id="poll-{{ $poll->id }}" class="fw-poll mt-4 scroll-mt-24 overflow-hidden rounded-[20px]" data-fw-poll-card aria-labelledby="poll-q-{{ $poll->id }}">
    <header class="fw-poll-head px-5 py-4">
        <p class="flex items-center gap-1.5 text-xs font-extrabold tracking-[.08em] uppercase opacity-75">@include('forumwright::polls.icon'){{ __('forumwright::polls.label') }}</p>
        <h2 id="poll-q-{{ $poll->id }}" class="mt-1 text-xl leading-snug font-extrabold break-words sm:text-[22px]">{{ $poll->question }}</h2>
        <p class="mt-1 text-sm opacity-75">{{ $multi ? trans_choice('forumwright::polls.choose_up_to', $poll->max_choices, ['count' => $poll->max_choices]) : __('forumwright::polls.choose_one') }}@if ($poll->ends_at) · {{ $poll->ended() ? __('forumwright::polls.ended_on', ['date' => \Forumwright\Members\Zones::reader($poll->ends_at)->toFormattedDateString()]) : __('forumwright::polls.ends_in', ['when' => $poll->ends_at->diffForHumans(null, true)]) }}@endif</p>
    </header>
    <div class="fw-poll-body p-3 sm:p-4">
        <div data-fw-poll-results @if (! $results) hidden @endif>
            <ul class="grid gap-2">
                @foreach ($poll->options as $o)
                    @php $pct = (int) round($o->votes_count * 100 / $total); $chosen = in_array($o->id, $mine, true); @endphp
                    <li @class(['fw-poll-res relative overflow-hidden rounded-[14px] px-4 py-3', 'is-mine' => $chosen, 'is-lead' => $o->votes_count > 0 && $o->votes_count === $lead])>
                        <span class="fw-poll-bar absolute inset-y-0 start-0" style="inline-size: {{ $poll->options->sum('votes_count') ? $pct : 0 }}%" aria-hidden="true"></span>
                        <span class="relative flex items-center gap-3">
                            <span class="min-w-0 flex-1 font-bold break-words text-fw-text">@if ($chosen)<span class="fw-poll-tick me-1.5" aria-label="{{ __('forumwright::polls.your_choice') }}">✓</span>@endif{{ $o->text }}</span>
                            @if ($voters->has($o->id))<span class="hidden gap-1 sm:flex">@foreach ($voters[$o->id] as $u)<span class="rounded-full" title="{{ $u->display_name }}">@include('forumwright::partials.avatar', ['user' => $u, 'size' => 22])</span>@endforeach</span>@endif
                            <span class="shrink-0 text-end"><span class="block font-extrabold text-fw-text">{{ $poll->options->sum('votes_count') ? $pct : 0 }}%</span><span class="block text-xs text-fw-muted">{{ trans_choice('forumwright::polls.votes', $o->votes_count, ['count' => number_format($o->votes_count)]) }}</span></span>
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
        @if ($can)
            <form method="POST" action="{{ route('forumwright.polls.vote', $poll->id) }}" data-fw-poll @if ($results) hidden @endif @if (! $multi) data-fw-poll-instant @endif>
                @csrf
                <fieldset>
                    <legend class="sr-only">{{ $poll->question }}</legend>
                    <div class="grid gap-2">
                        @foreach ($poll->options as $o)
                            <label class="fw-poll-opt flex cursor-pointer items-center gap-3 rounded-[14px] px-4 py-3.5">
                                <input type="{{ $multi ? 'checkbox' : 'radio' }}" name="options[]" value="{{ $o->id }}" @checked(in_array($o->id, $mine, true)) class="fw-poll-box">
                                <span class="min-w-0 font-bold break-words text-fw-text">{{ $o->text }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="mt-3 flex flex-wrap items-center gap-2" @if (! $multi && $mine === []) data-fw-poll-nojs @endif>
                    <button class="fw-btn fw-btn-primary" @if (! $multi) data-fw-poll-submit @endif>{{ __('forumwright::polls.vote') }}</button>
                    @if ($mine !== [])<button type="submit" name="clear" value="1" class="fw-btn fw-btn-quiet">{{ __('forumwright::polls.take_back') }}</button>@endif
                </div>
            </form>
        @endif
    </div>
    <footer class="fw-poll-foot flex flex-wrap items-center gap-x-3 gap-y-1 px-5 pb-4 text-sm text-fw-muted">
        <span class="font-semibold">{{ trans_choice('forumwright::polls.voters', $poll->voters_count, ['count' => number_format($poll->voters_count)]) }}</span>
        @if ($poll->public_votes)<span>· {{ __('forumwright::polls.public_note') }}</span>@endif
        @if (! $viewer && ! $poll->ended())<span>· <a href="{{ route('login') }}" class="font-semibold">{{ __('forumwright::polls.sign_in') }}</a></span>@endif
        <span class="ms-auto flex flex-wrap gap-2">
            @if ($can && $results)<button type="button" class="fw-btn fw-btn-ghost !min-h-9 text-sm" data-fw-poll-change>{{ __('forumwright::polls.change') }}</button>@endif
            @if ($can && ! $results)<button type="button" class="fw-btn fw-btn-quiet !min-h-9 text-sm" data-fw-poll-peek>{{ __('forumwright::polls.see_results') }}</button>@endif
            @if ($canEnd)<form method="POST" action="{{ route('forumwright.polls.end', $poll->id) }}" data-fw-confirm="{{ __('forumwright::polls.end_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::polls.end') }}">@csrf<button class="fw-btn fw-btn-quiet !min-h-9 text-sm">{{ __('forumwright::polls.end') }}</button></form>@endif
        </span>
    </footer>
</section>
