@php $need = $helper['needs']; @endphp
<section class="fwh-need" aria-labelledby="fwh-need">
    <div class="fwh-need-top"><span class="fwh-hand">@include('forumwright::helper.icon', ['name' => 'hand', 'size' => 24])</span><div><h2 id="fwh-need">{{ $need['title'] }}</h2><p>{{ $need['why'] }}, <time datetime="{{ $need['look']->created_at?->toIso8601String() }}">{{ $need['look']->created_at?->diffForHumans() }}</time></p></div>
        <form method="POST" action="{{ $post->actUrl() }}">@csrf<input type="hidden" name="do" value="ai-take"><input type="hidden" name="look" value="{{ $need['look']->id }}"><button>{{ __('forumwright::helper.take') }}</button></form></div>
    @if ($need['problem'] !== '' || $need['guides'] !== [] || $need['talks'] > 0 || $need['missing'] !== '')
        <dl>
            @if ($need['problem'] !== '')<div><dt>{{ __('forumwright::helper.wrong') }}</dt><dd>{{ $need['problem'] }}</dd></div>@endif
            @if ($need['guides'] !== [] || $need['talks'] > 0)<div><dt>{{ __('forumwright::helper.checked') }}</dt><dd>@foreach ($need['guides'] as $rowGuide)<a href="{{ $rowGuide['url'] }}">{{ $rowGuide['title'] }}</a>{{ $loop->last ? '' : ', ' }}@endforeach{{ $need['talks'] > 0 ? ($need['guides'] === [] ? '' : ', ').trans_choice('forumwright::helper.talks', $need['talks'], ['count' => $need['talks']]) : '' }}</dd></div>@endif
            @if ($need['missing'] !== '')<div><dt>{{ __('forumwright::helper.missing') }}</dt><dd>{{ $need['missing'] }}</dd></div>@endif
        </dl>
    @endif
    <p class="fwh-lock">@include('forumwright::helper.icon', ['name' => 'lock', 'size' => 15]){{ __('forumwright::helper.only_staff') }}</p>
</section>
