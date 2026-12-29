{{-- "Who gets in" has two halves: the door, and what's asked of people who join. $at --}}
@php $asked = count(app(\Forumwright\Joining\Questions::class)->all()); @endphp
<nav class="fwg-tabs" aria-label="Who gets in">
    <a href="{{ \Forumwright\Admin\Pages\WhoGetsIn::getUrl() }}" @if ($at === 'door') aria-current="page" @endif>The door</a>
    <a href="{{ \Forumwright\Admin\Pages\JoiningQuestions::getUrl() }}" @if ($at === 'questions') aria-current="page" @endif>Questions @if ($asked > 0)<i>{{ $asked }}</i>@endif</a>
</nav>
