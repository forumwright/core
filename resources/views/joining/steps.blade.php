{{-- Where they are: their account, then the owner's questions. $at, $n --}}
<ol class="fw-ask-steps">
    <li class="{{ $at > 1 ? 'is-done' : '' }}" @if ($at === 1) aria-current="step" @endif><i aria-hidden="true">@if ($at > 1)<x-fw::icon name="check" :size="14" />@else 1 @endif</i>{{ __('forumwright::joining.step_you') }}</li>
    <li @if ($at === 2) aria-current="step" @endif><i aria-hidden="true">2</i>{{ trans_choice('forumwright::joining.questions', $n, ['n' => $n]) }}</li>
</ol>
