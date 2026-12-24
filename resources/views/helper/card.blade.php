@php $c = $helper['card']; @endphp
<section class="fw-card fwh-side p-4">
    <div class="fwh-side-top">@include('forumwright::helper.avatar', ['user' => $helper['user'], 'size' => 38])<h2>{{ $c['title'] }}</h2></div>
    <p class="fwh-mu">{{ $c['text'] }}</p>
    @if ($c['link'])<a href="{{ route('forumwright.settings.profile') }}#ai" class="fwh-link">{{ $c['link'] }}</a>@endif
    @if ($c['switch'] !== null)
        <form method="POST" action="{{ $post->actUrl() }}" class="fwh-let">@csrf<input type="hidden" name="do" value="{{ $c['switch'] ? 'ai-quiet' : 'ai-back' }}"><b id="fwh-let">{{ __('forumwright::helper.let', ['helper' => $helper['name']]) }}</b><button class="fwh-sw" role="switch" aria-checked="{{ $c['switch'] ? 'true' : 'false' }}" aria-labelledby="fwh-let"></button></form>
        <p class="fwh-lock">@include('forumwright::helper.icon', ['name' => 'lock', 'size' => 15]){{ __('forumwright::helper.only_staff') }}</p>
    @endif
</section>
