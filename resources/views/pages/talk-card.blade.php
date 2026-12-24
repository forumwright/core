{{-- One discussion as a card: its picture (or its tag's color), title, first words, who and how many replies. --}}
@php $photo = $p->images->first(); $hue = $place->color ?? '#2b59c3'; @endphp
<a href="{{ $p->url() }}" class="pb-card pb-tc {{ $small ? 'is-small' : '' }}">
    <span class="pb-tc-pic" style="--hue: {{ $hue }}">@if ($photo)<img src="{{ $p->imageUrl($photo->id) }}" alt="" loading="lazy" decoding="async">@else<span class="pb-glow" aria-hidden="true">{{ $d->icon('chat', 54, 1.4) }}</span>@endif @if ($place)<span class="pb-chip"><i style="background: {{ $hue }}"></i>{{ $place->name }}</span>@endif</span>
    <span class="pb-tc-in"><span class="pb-tc-t">{{ $p->title }}</span><span class="pb-mu">{{ \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($p->body), $small ? 110 : 170) }}</span>
        <span class="pb-by">@if ($p->author)@include('forumwright::partials.avatar', ['user' => $p->author, 'size' => 34]){{ $p->author->display_name }}@endif<span class="pb-count">{{ $d->icon('chat', 18) }}<span class="sr-only">{{ __('forumwright::pages.replies') }}</span>{{ number_format($p->replies_count) }}</span></span></span>
</a>
