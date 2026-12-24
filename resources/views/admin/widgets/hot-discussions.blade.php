<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Hot right now</x-slot>
        <x-slot name="afterHeader"><a class="fwd-link" href="{{ route('forumwright.discussions') }}" target="_blank">Open the forum</a></x-slot>
        @php $hot = $this->hot(); @endphp
        @if ($hot->isEmpty())
            <p class="fwd-muted">Nothing busy in the last two weeks. Threads with fresh replies and votes show here.</p>
        @else
            <ol class="fwd-hot">
                @foreach ($hot as $i => $p)
                    <li>
                        <span class="fwd-hot-n" aria-hidden="true">{{ $i + 1 }}</span>
                        <span class="fwd-list-main">
                            <a href="{{ $p->url() }}" target="_blank" class="fwd-list-title">{{ $p->title ?: \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($p->body), 90) }}</a>
                            <span class="fwd-muted fwd-small">{{ $p->author?->display_name ?? 'Deleted member' }}@if ($p->group) · {{ $p->group->name }}@endif · {{ trans_choice('{0} no replies|{1} 1 reply|[2,*] :count replies', $p->replies_count, ['count' => number_format($p->replies_count)]) }} · {{ number_format($p->score) }} {{ $p->score === 1 ? 'vote' : 'votes' }} · active {{ $p->last_reply_at?->diffForHumans() }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
