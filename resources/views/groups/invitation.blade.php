@extends('forumwright::layouts.app', ['title' => __('forumwright::groups.invited'), 'noindex' => true, 'wide' => true])

{{-- What somebody who's invited sees before they say yes: what the group is, never its posts or its people. $group is null for whoever may not read here yet: a guest where only members read, and everybody a closed community hasn't let in. --}}
@section('content')
    @vite('resources/css/invites.css')
    <div class="mx-auto max-w-6xl">
        <section class="fw-gi-hero">
            <p class="fw-gi-eye">{{ __('forumwright::groups.invited') }}</p>
            @if ($group === null)
                <h1 class="fw-gi-plain">{{ __('forumwright::groups.invited_to_site', ['site' => app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name'))]) }}</h1>
                @if ($viewer === null)
                    <p class="fw-gi-sm">{{ __('forumwright::groups.invited_plain') }}</p>
                    <div class="fw-gi-go">@if ($signUps)<a href="{{ route('register') }}" class="fw-btn fw-gi-white">{{ __('forumwright::groups.invite_register') }}</a>@endif<a href="{{ route('login') }}" class="fw-btn {{ $signUps ? 'fw-gi-glass' : 'fw-gi-white' }}">{{ __('forumwright::groups.'.($signUps ? 'invite_sign_in' : 'invite_have')) }}</a></div>
                    @unless ($signUps)<div class="fw-gi-shut"><b>{{ __('forumwright::groups.invite_shut') }}</b><p>{{ __('forumwright::groups.invite_shut_help') }}</p></div>@endunless
                @else
                    @php [$title, $help] = match (true) {
                        $viewer->isSuspended() => ['auth.suspended', filled($viewer->suspended_reason) ? 'door.suspended_line' : null],
                        ! $viewer->hasVerifiedEmail() => ['groups.invite_confirm', 'groups.invite_confirm_help'], $viewer->awaiting_approval_at !== null => ['groups.invite_wait', 'groups.invite_wait_help'], default => ['door.early_title', 'door.early_line'],
                    }; @endphp
                    <div class="fw-gi-shut"><b>{{ __('forumwright::'.$title) }}</b>@if ($help)<p>{{ __('forumwright::'.$help, ['site' => app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name')), 'reason' => $viewer->suspended_reason]) }}</p>@endif</div>
                    @unless ($viewer->hasVerifiedEmail() || $viewer->isSuspended())<div class="fw-gi-go"><a href="{{ route('verification.notice') }}" class="fw-btn fw-gi-white">{{ __('forumwright::groups.invite_confirm_go') }}</a></div>@endunless
                @endif
            @else
                <div class="fw-gi-id"><span class="fw-gi-icon" style="background: {{ $group->color }}" aria-hidden="true">{{ $group->letter() }}</span>
                    <div class="min-w-0"><h1>{{ $group->name }}</h1><p>@if ($group->tagline){{ $group->tagline }}<br>@endif{{ __('forumwright::groups.'.($group->isPrivate() ? 'private_group' : 'public_group')) }} · <b>{{ number_format($group->members_count) }}</b> {{ trans_choice('forumwright::groups.members', $group->members_count, ['count' => '']) }}</p></div></div>
                @include('forumwright::groups.partials.invite-from')
            @endif
        </section>
        @if ($group !== null)
            <div class="fw-gi-cols">
                @if ($group->about)<section class="fw-card"><h2>{{ __('forumwright::groups.about') }}</h2><p class="whitespace-pre-line">{{ $group->about }}</p></section>@endif
                @if ($group->ruleList() !== [])<section class="fw-card"><h2>{{ __('forumwright::groups.rules_title') }}</h2><ol>@foreach ($group->ruleList() as $i => $rule)<li><span aria-hidden="true">{{ $i + 1 }}</span><p>{{ $rule }}</p></li>@endforeach</ol></section>@endif
            </div>
        @endif
    </div>
@endsection
