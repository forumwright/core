{{-- They're somewhere with another clock: asked once, and a no is remembered in this browser (resources/js/zone.js). --}}
<section class="fw-zone-ask" data-fw-zone-ask aria-labelledby="fw-zone-ask">
    <h2 id="fw-zone-ask">{{ __('forumwright::zones.ask', ['city' => \Forumwright\Members\Zones::city($here)]) }}</h2>
    <p>{{ __('forumwright::zones.ask_help', ['time' => $time, 'city' => \Forumwright\Members\Zones::city($saved)]) }}</p>
    <div>
        <button type="button" data-yes>{{ __('forumwright::zones.ask_yes', ['city' => \Forumwright\Members\Zones::city($here)]) }}</button>
        <button type="button" data-no>{{ __('forumwright::zones.ask_no', ['city' => \Forumwright\Members\Zones::city($saved)]) }}</button>
    </div>
</section>
