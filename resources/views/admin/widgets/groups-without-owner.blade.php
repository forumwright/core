<x-filament-widgets::widget>
    <section class="fwa-update-hero" aria-labelledby="fwa-no-owner">
        <span class="fwa-update-kicker">Needs an owner</span>
        <h2 id="fwa-no-owner">{{ $count === 1 ? 'One group has no owner' : number_format($count).' groups have no owner' }}</h2>
        <p>Whoever ran them deleted their account, and there was no moderator to take over. Until then it’s up to you: open the members, press ••• beside a name and make them an owner.</p>
        <ul class="fwa-taglinks">
            @foreach ($groups as $g)
                <li><a href="{{ $g->url() }}?tab=members">{{ $g->name }}</a></li>
            @endforeach
        </ul>
        @if ($more > 0)<p>{{ $more === 1 ? 'And one more.' : 'And '.number_format($more).' more.' }}</p>@endif
    </section>
</x-filament-widgets::widget>
