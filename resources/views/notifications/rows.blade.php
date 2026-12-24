{{-- The notifications themselves, for the page and the bell's drop-down. $items from Notifications\Inbox. The buttons are
     ordinary: they send the form #fw-nt-form (see list.blade.php) to their own address; notifications.js saves the page load. --}}
@php
    $byNew = collect($items)->groupBy(fn ($i) => $i['unread'] ? 'new' : 'earlier');
@endphp
@foreach (['new', 'earlier'] as $part)
    @continue(! $byNew->has($part))
    <section class="fw-nt-group" data-part="{{ $part }}">
        <{{ $h }} class="fw-nt-part" data-earlier="{{ __('forumwright::notifications.earlier') }}">{{ __('forumwright::notifications.'.$part) }}</{{ $h }}>
        <ul>
            @foreach ($byNew[$part] as $i)
                @php [$color, $path, $alone] = \Forumwright\Notifications\Badge::of($i['sign']); $rowId = $i['row']->id; @endphp
                <li class="fw-nt-row{{ $i['unread'] ? ' is-new' : '' }}" data-id="{{ $rowId }}">
                    <a href="{{ $i['url'] }}">
                        @if ($alone)
                            <span class="fw-nt-sign" style="background: {{ $color }}"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $path !!}</svg></span>
                        @else
                            <span class="fw-nt-who">
                                @if ($i['actor'])@include('forumwright::partials.avatar', ['user' => $i['actor'], 'size' => 44])@endif
                                @if ($i['reaction'] && ($src = \Forumwright\Reactions\Reactions::art($i['reaction'])))<img src="{{ $src }}" alt="" width="30" height="30" class="fw-nt-reaction">@else<span class="fw-nt-kind" style="background: {{ $color }}"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $path !!}</svg></span>@endif
                            </span>
                        @endif
                        <span class="fw-nt-said">
                            <span class="fw-nt-text">{!! $i['html'] !!}</span>
                            <span class="fw-nt-when">{{ $i['row']->updated_at?->diffForHumans() }}@if ($i['unread'])<span class="sr-only fw-nt-is-new">, {{ __('forumwright::notifications.new') }}</span>@endif</span>
                        </span>
                    </a>
                    <span class="fw-nt-do">
                        @if ($i['unread'])<button form="fw-nt-form" formaction="{{ route('forumwright.notifications.read-one', $rowId) }}" data-do="read" title="{{ __('forumwright::notifications.mark_read') }}" aria-label="{{ __('forumwright::notifications.mark_read') }}: {{ $i['text'] }}"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></button>@endif
                        <button form="fw-nt-form" formaction="{{ route('forumwright.notifications.delete', $rowId) }}" name="_method" value="DELETE" data-do="delete" title="{{ __('forumwright::notifications.delete') }}" aria-label="{{ __('forumwright::notifications.delete') }}: {{ $i['text'] }}"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M9 7V4.500h6V7M6.500 7l1 13h9l1-13M10 11v5.500M14 11v5.500"/></svg></button>
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
