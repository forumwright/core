{{-- On a card: the faces of the most used reactions and how many there are in all. Needs $post. --}}
@if (($reacted = $post->reaction_counts['n'] ?? []) !== [] && app(\Forumwright\Reactions\Reactions::class)->on())
    <span class="fw-rx-faces" role="img" aria-label="{{ trans_choice('forumwright::reactions.total', array_sum($reacted), ['count' => number_format(array_sum($reacted))]) }}">@foreach (array_slice(array_keys($reacted), 0, 3) as $kind)@if ($src = \Forumwright\Reactions\Reactions::art($kind))<img src="{{ $src }}" alt="" width="24" height="24">@endif
@endforeach<b>{{ number_format(array_sum($reacted)) }}</b></span>
@endif
