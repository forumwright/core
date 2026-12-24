@if (! $isChild && isset($children[$reply->id]))
    <div class="mt-2 border-s-[3px] border-fw-line ps-3.5" data-fw-children="{{ $reply->id }}" x-data="{ all: {{ $children[$reply->id]->count() <= 3 ? 'true' : 'false' }} }">
        @foreach ($children[$reply->id] as $i => $child)
            <div @if ($i >= 3) x-show="all" x-cloak @endif>
                @include('forumwright::posts.partials.reply', ['reply' => $child])
            </div>
        @endforeach
        @if ($children[$reply->id]->count() > 3)
            <button type="button" x-show="! all" x-on:click="all = true" class="mt-2 font-bold text-fw-accent">{{ __('forumwright::groups.show_more', ['count' => $children[$reply->id]->count() - 3]) }}</button>
        @endif
    </div>
@endif
