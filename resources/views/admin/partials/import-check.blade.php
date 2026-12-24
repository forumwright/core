{{-- Tags an older version imported without looking at who could read them there: $unchecked --}}
@if ($unchecked->isNotEmpty())
    <section class="fwa-update-hero is-security" aria-labelledby="fwa-import-check">
        <span class="fwa-update-kicker">Please check</span>
        <h2 id="fwa-import-check">Your import brought areas that may have been private</h2>
        <p>Earlier versions didn’t look at who could read an area on your old community. If one of these was private there, people can read it here now. Open the tag and choose who can see it. If one stays open, replies that a later run brings to its discussions are open as well.</p>
        @include('forumwright::admin.partials.tag-links', ['tags' => $unchecked])
        <div class="fwa-actions"><x-filament::button type="button" color="gray" wire:click="checked" data-fw-confirm="Have you checked all of them? They stay as they are, and this message goes away." data-fw-confirm-ok="I’ve checked them">I’ve checked them</x-filament::button></div>
    </section>
@endif
