{{-- The post's own pictures while editing it: order, take off, add. Nothing happens before Save (Groups\PictureChanges). --}}
@php
    $gone = array_map('intval', array_filter((array) old('remove', []), 'is_scalar'));
    $order = array_flip(array_filter((array) old('order', []), 'is_scalar'));
    $own = $post->images->sortBy(fn ($i) => $order[(string) $i->id] ?? $i->position + 100)->values();
    $canAdd = app(\Forumwright\Access\AccessResolver::class)->can(auth()->user(), 'upload.create', app(\Forumwright\Forum\PostAccess::class)->place($post, 'post.links')); // as Posting::edit() asks
    $most = (int) (ini_parse_quantity((string) ini_get('post_max_size')) * .95); // 0: no limit
    $each = min(array_filter([12288 * 1024, ini_parse_quantity((string) ini_get('upload_max_filesize'))]));
@endphp
@if ($own->isNotEmpty() || $canAdd)
    <fieldset class="min-w-0">
        <legend class="mb-2 text-sm font-semibold text-fw-text">{{ __('forumwright::groups.pictures.list') }}</legend>
        <input type="hidden" name="pictures" value="1">
        <ul data-fw-pics="form" data-max="{{ \Forumwright\Groups\PostImages::MAX_PER_POST }}" data-each="{{ $each }}" data-most="{{ $most }}" @include('forumwright::partials.pictures-attrs', ['shows' => $post->picturesOnCard()])>
            @foreach ($own as $img)
                @include('forumwright::partials.picture', ['key' => (string) $img->id, 'src' => $post->imageUrl($img->id), 'n' => $loop->iteration, 'total' => $own->count(), 'gone' => in_array($img->id, $gone, true)])
            @endforeach
        </ul>
        <template data-fw-pic-new>@include('forumwright::partials.picture', ['key' => 'new', 'src' => null, 'n' => 1, 'total' => 1, 'gone' => false])</template>
        <p class="fw-pics-help">{{ __('forumwright::groups.pictures.help', ['count' => $post->picturesOnCard()]) }}</p>
        @if ($canAdd)
            <label class="fw-btn fw-btn-quiet fw-pics-add mt-1 cursor-pointer !px-3">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-8 8"/></svg>
                <span>{{ __('forumwright::groups.add_photos') }}</span>
                <input type="file" name="photos[]" data-fw-pics-add multiple accept="image/jpeg,image/png,image/gif,image/webp" class="sr-only">
            </label>
        @endif
        @if (($outside['on'] ?? []) !== [])
            {{-- What the networks this post is on do with other pictures. --}}
            <p class="mt-1 text-sm text-fw-muted">{{ __('forumwright::groups.pictures.elsewhere') }}@foreach (['telegram', 'bluesky'] as $net)@if (in_array($net, array_column($outside['on'], 'key'), true)) {{ __('forumwright::groups.pictures.elsewhere_'.$net) }}@endif @endforeach</p>
        @endif
        <p class="fw-error" data-fw-pics-error role="alert">@error('photos'){{ $message }}@enderror @error('photos.*'){{ $message }}@enderror @if (session('pictures_again')){{ __('forumwright::groups.pictures.again') }}@endif</p>
    </fieldset>
@endif
