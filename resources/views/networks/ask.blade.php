{{-- Asked once per network, before anything of theirs goes there. --}}
@if ($asking !== [])
    @include('forumwright::networks.styles')
    <section class="fw-ask" aria-labelledby="fw-ask">
        <div class="flex gap-2">@foreach ($asking as $rowNet)@include('forumwright::networks.logo', ['key' => $rowNet, 's' => 34])@endforeach</div>
        <h2 id="fw-ask">{{ __('forumwright::networks.ask_title', ['networks' => \Forumwright\Networks\Networks::sentence($asking)]) }}</h2>
        <p>{{ __('forumwright::networks.ask_text') }}@if (in_array('bluesky', $asking, true)) {{ __('forumwright::networks.ask_bluesky') }}@endif</p>
        @isset($live)
            <div class="fw-ask-do"><button type="button" wire:click="shareMine(true)">{{ __('forumwright::networks.ask_yes') }}</button><button type="button" wire:click="shareMine(false)">{{ __('forumwright::networks.ask_no') }}</button></div>
        @else
            <form method="POST" action="{{ route('forumwright.networks.answer') }}" class="fw-ask-do">
                @csrf @foreach ($asking as $rowNet)<input type="hidden" name="networks[]" value="{{ $rowNet }}">@endforeach
                <button name="share" value="1">{{ __('forumwright::networks.ask_yes') }}</button><button name="share" value="0">{{ __('forumwright::networks.ask_no') }}</button>
            </form>
        @endisset
    </section>
@endif
