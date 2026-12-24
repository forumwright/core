<x-filament-widgets::widget>
    @unless ($hidden)
        <section class="fwd-pro" aria-labelledby="fwd-pro-title">
            <div class="fwd-pro-glow" aria-hidden="true"></div>
            <div class="fwd-pro-main">
                <p class="fwd-pro-kicker"><span class="fwd-pro-dot" aria-hidden="true"></span> You’re on Forumwright Free</p>
                <h2 id="fwd-pro-title" class="fwd-pro-title">Give your community the Pro features</h2>
                <p class="fwd-pro-lead">Everything you run today stays free, for good. Pro adds what busy communities ask for, on your own server, with no fees on what you earn.</p>
                <ul class="fwd-pro-list">
                    <li><strong>Decisions</strong><span>What a thread settled, pinned at the top</span></li>
                    <li><strong>Live topics</strong><span>Who’s reading now, and what you missed</span></li>
                    <li><strong>Push notifications</strong><span>On phones and desktops, app closed</span></li>
                    <li><strong>Paid groups</strong><span>Your own Stripe, Forumwright takes 0%</span></li>
                    <li><strong>Paid courses</strong><span>Sell a course, or include it with a group</span></li>
                    <li><strong>Image editor</strong><span>Crop, arrows, blur, before posting</span></li>
                    <li><strong>Advanced theming</strong><span>Every color, font and custom CSS</span></li>
                </ul>
            </div>
            <div class="fwd-pro-side">
                <p class="fwd-pro-price"><span>from</span> $149<small>/year</small></p>
                <a class="fwd-pro-cta" href="https://forumwright.com/pricing" target="_blank" rel="noopener">See Forumwright Pro</a>
                <a class="fwd-pro-key" href="{{ \Forumwright\Admin\Pages\ProLicense::getUrl() }}">I have a license key</a>
                <button type="button" class="fwd-pro-later" wire:click="dismiss">Not now</button>
            </div>
        </section>
    @endunless
</x-filament-widgets::widget>
