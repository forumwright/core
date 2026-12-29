@php $path = match ($p->device) {
    'phone' => '<rect x="7" y="3" width="10" height="18" rx="2.5"/><path d="M11 17.5h2"/>',
    'tablet' => '<rect x="5" y="3" width="14" height="18" rx="2.5"/><path d="M11 17.5h2"/>',
    'key' => '<rect x="8" y="9" width="8" height="12" rx="2"/><path d="M10 9V4h4v5M12 14v2"/>',
    default => '<rect x="4" y="5" width="16" height="11" rx="2"/><path d="M2 19.5h20"/>',
}; @endphp
<div class="fw-pk" x-data="{ open: @js($open === 'remove_'.$p->id ? 'remove' : '') }">
    <span class="fw-tf-icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $path !!}</svg></span>
    <div class="fw-pk-what">
        <b><bdi>{{ $p->name }}</bdi>@unless ($p->worksHere())<span class="fw-mail-chip is-bad">{{ __('forumwright::passkeys.not_here') }}</span>@endunless</b>
        <small>@if ($p->worksHere()){{ __('forumwright::passkeys.added', ['date' => \Forumwright\Members\Zones::reader($p->created_at)?->isoFormat('ll')]) }} · {{ $p->last_used_at ? __('forumwright::passkeys.used', ['when' => $p->last_used_at->diffForHumans()]) : __('forumwright::passkeys.not_used') }}@else{{ __('forumwright::passkeys.made_for', ['site' => $p->site]) }}@endif</small>
        @unless ($mayGo)<small>{{ __('forumwright::passkeys.only') }}</small>@endunless
    </div>
    {{-- Whoever has a passkey has JavaScript: these two open with it. Turning it all off works without. --}}
    <span class="fw-pk-acts">
        <button type="button" x-on:click="open = open === 'rename' ? '' : 'rename'; open && $nextTick(() => $refs.name.focus())" x-bind:aria-expanded="open === 'rename'" aria-controls="pk-rename-{{ $p->id }}">{{ __('forumwright::passkeys.rename') }}<span class="sr-only"> {{ $p->name }}</span></button>
        @if ($mayGo)<button type="button" class="is-off" x-on:click="open = open === 'remove' ? '' : 'remove'" x-bind:aria-expanded="open === 'remove'" aria-controls="pk-remove-{{ $p->id }}">{{ __('forumwright::passkeys.remove') }}<span class="sr-only"> {{ $p->name }}</span></button>@endif
    </span>
    <form id="pk-rename-{{ $p->id }}" x-cloak x-show="open === 'rename'" method="POST" action="{{ route('forumwright.settings.two-factor.passkey-name', $p->id) }}">
        @csrf
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1 sm:max-w-md"><label for="pk-name-{{ $p->id }}" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::passkeys.name') }}</label><input id="pk-name-{{ $p->id }}" x-ref="name" name="name" value="{{ $p->name }}" required maxlength="60" class="fw-input w-full"></div>
            <button type="submit" class="fw-btn fw-btn-primary min-h-11">{{ __('forumwright::passkeys.save') }}</button>
        </div>
    </form>
    @if ($mayGo)
        <form id="pk-remove-{{ $p->id }}" x-cloak x-show="open === 'remove'" method="POST" action="{{ route('forumwright.settings.two-factor.passkey-remove', $p->id) }}" x-data="{ sent: false }" x-on:submit="sent = true" x-on:pageshow.window="sent = false">
            @csrf
            <div class="grid gap-4">
                <p class="text-fw-text">{{ __('forumwright::passkeys.remove_help') }}</p>
                @include('forumwright::settings.partials.prove', ['do' => 'remove_'.$p->id, 'step' => false])
                <div><button type="submit" x-bind:disabled="sent" class="fw-btn min-h-11 w-full bg-fw-danger font-bold text-fw-on-danger hover:opacity-90 sm:w-auto">{{ __('forumwright::passkeys.remove') }}</button></div>
            </div>
        </form>
    @endif
</div>
