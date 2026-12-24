{{-- A new post's pictures, in the order they'll have (Livewire\Concerns\OrdersPhotos). $shows: how many its card shows. --}}
@if ($photos)
<div class="mt-2.5">
    <ul data-fw-pics="live" @include('forumwright::partials.pictures-attrs')>
        @foreach ($photos as $i => $photo)
            @include('forumwright::partials.picture', ['key' => $photo->getFilename(), 'src' => $photo->isPreviewable() ? $photo->temporaryUrl() : null, 'n' => $loop->iteration, 'total' => count($photos), 'photo' => $i, 'name' => $photo->getClientOriginalName()])
        @endforeach
    </ul>
    @if (count($photos) > $shows)<p class="fw-pics-help">{{ __('forumwright::groups.pictures.help', ['count' => $shows]) }}</p>@endif
</div>
@endif
