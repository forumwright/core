{{-- $tags, each with a link to its permissions --}}
<ul class="fwa-taglinks">
    @foreach ($tags->take(100) as $t)
        <li><a href="{{ \Forumwright\Admin\Resources\Tags\TagsResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $t->id]) }}"><span aria-hidden="true" style="background:{{ $t->color }}"></span>{{ $t->name }}</a></li>
    @endforeach
    @if ($tags->count() > 100)<li><a href="{{ \Forumwright\Admin\Resources\Tags\TagsResource::getUrl('index') }}">And {{ $tags->count() - 100 }} more</a></li>@endif
</ul>
