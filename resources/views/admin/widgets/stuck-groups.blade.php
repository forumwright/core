<x-filament-widgets::widget>
    <section class="fwa-update-hero" aria-labelledby="fwa-stuck">
        <span class="fwa-update-kicker">Not finished</span>
        <h2 id="fwa-stuck">{{ $groups->count() === 1 ? 'A deleted group isn’t cleaned up yet' : 'Deleted groups aren’t cleaned up yet' }}</h2>
        <p>Nobody can see {{ $groups->count() === 1 ? 'it' : 'them' }} anymore, but posts and pictures are still being removed after more than a day. Usually the cron line isn’t running, or another server is slow to take its copies back. Is everything else that runs by itself working, such as emails? Then give it another day.</p>
        <ul class="fwa-taglinks">
            @foreach ($groups as $g)
                <li>{{ $g->name }}, deleted {{ \Forumwright\Members\Zones::atSite($g->deleting_at)->isoFormat('LL') }}</li>
            @endforeach
        </ul>
    </section>
</x-filament-widgets::widget>
