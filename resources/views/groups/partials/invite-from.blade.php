{{-- Who invites, and the answers: $invite, $group, $code (null: by name), $viewer, $signUps, $pay (what joining costs, in the button's words). --}}
@php
    $by = $invite->by;
    $until = \Forumwright\Members\Zones::reader($invite->ends_at)->isoFormat('MMMM D');
    $runs = $by !== null && $code === null && app(\Forumwright\Groups\GroupAccess::class)->membership($by, $group)?->isStaff();
    $t = fn (string $k, array $with = []) => __('forumwright::groups.'.$k, ['group' => $group->name, 'date' => $until, 'site' => app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name'))] + $with);
@endphp
<div class="fw-gi-from">
    @if ($by)@include('forumwright::partials.avatar', ['user' => $by, 'size' => 48])@endif
    <div class="min-w-0"><b><bdi>{{ $by->display_name ?? $t('invite_team') }}</bdi></b> <span>{{ $t('invites_you') }}</span>
        @if ($invite->note)<q>{{ $invite->note }}</q>@endif
        <small>{{ $code !== null || $invite->link_id !== null ? $t('invite_shared') : ($runs ? $t('invite_runs') : $t('invite_open')) }}</small></div>
</div>
@if ($viewer === null)
    @if ($signUps)
        <div class="fw-gi-go"><a href="{{ route('register') }}" class="fw-btn fw-gi-white">{{ $t('invite_register') }}</a><a href="{{ route('login') }}" class="fw-btn fw-gi-glass">{{ $t('invite_sign_in') }}</a></div>
        <p class="fw-gi-sm">{{ $t('invite_free') }}</p>
    @else
        <div class="fw-gi-shut"><b>{{ $t('invite_shut') }}</b><p>{{ $t('invite_shut_help') }}</p></div>
        <div class="fw-gi-go"><a href="{{ route('login') }}" class="fw-btn fw-gi-white">{{ $t('invite_have') }}</a></div>
    @endif
@elseif (! $viewer->hasVerifiedEmail())
    <div class="fw-gi-shut"><b>{{ $t('invite_confirm') }}</b><p>{{ $t('invite_confirm_help') }}</p></div>
    <div class="fw-gi-go"><a href="{{ route('verification.notice') }}" class="fw-btn fw-gi-white">{{ $t('invite_confirm_go') }}</a></div>
@elseif ($viewer->awaiting_approval_at !== null)
    <div class="fw-gi-shut"><b>{{ $t('invite_wait') }}</b><p>{{ $t('invite_wait_help') }}</p></div>
@else
    <div class="fw-gi-go">
        <form method="POST" action="{{ $code !== null ? route('forumwright.invite.join', $code) : route('forumwright.groups.answer', $group) }}">@csrf<input type="hidden" name="answer" value="yes"><button class="fw-btn fw-gi-white" @if ($pay) data-fw-pays @endif>{{ $pay ?? $t('invite_yes') }}</button></form>
        @if ($code === null)<form method="POST" action="{{ route('forumwright.groups.answer', $group) }}">@csrf<input type="hidden" name="answer" value="no"><button class="fw-btn fw-gi-glass">{{ $t('invite_no') }}</button></form>
        @else<a href="{{ route('forumwright.groups') }}" class="fw-btn fw-gi-glass">{{ $t('invite_no') }}</a>@endif
    </div>
    <div class="fw-gi-sm">@if ($pay)<p>{{ $t('invite_pay') }}</p>@elseif ($code === null)<p>{{ $t('invite_no_told') }}</p>@endif
        @if ($code === null)<form method="POST" action="{{ route('forumwright.groups.answer', $group) }}">@csrf<input type="hidden" name="answer" value="never"><button>{{ $t('invite_never') }}</button></form>
            @if ($invite->note)<form method="POST" action="{{ route('forumwright.groups.answer', $group) }}">@csrf<input type="hidden" name="answer" value="report"><button class="is-quiet" data-fw-confirm="{{ $t('invite_report_ask') }}" data-fw-confirm-ok="{{ $t('invite_report') }}">{{ $t('invite_report') }}</button></form>@endif
        @endif</div>
@endif
