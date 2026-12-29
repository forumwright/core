@php
    $names = ['decisions' => ['Decisions', 'Record what a thread decided, pinned at the top.'], 'live_topics' => ['Live topics and summaries', 'Who’s reading now, and what you missed in long threads.'], 'push' => ['Push notifications', 'On phones and desktops, even when Forumwright isn’t open.'], 'paid_groups' => ['Paid groups', 'Charge for a group through your own Stripe. Forumwright takes 0%.'], 'paid_courses' => ['Paid courses', 'Sell a course for a one-off price through your own Stripe, or include it with a paid group.'], 'certificates' => ['Course certificates', 'Your own design, given on finishing a course, with a page anyone can check it on.'], 'resumes' => ['Resume designs', 'Three more designs with your members’ colors, and the certificates they earned with a code to check them.'], 'image_editor' => ['Image editor', 'Crop, mark up and blur pictures before they’re posted.'], 'highlighting' => ['Highlighting', 'A marker in four colors for posts, replies and lessons.'], 'reader_highlights' => ['Reader highlights', 'Members mark words in lessons and posts for themselves, add notes, and find them all again.'], 'advanced_theming' => ['Advanced theming', 'Every color and font, custom CSS, saved themes.'], 'networks' => ['Other social networks', 'Discussions go to Discord and Telegram, and what people answer there comes back.'], 'calls' => ['Voice and video calls', 'Between two members, from any chat. Rings on phones too.'], 'post_by_email' => ['Start discussions by email', 'Members write to your community’s address, or a tag’s own.'], 'search' => ['Search engines', 'OpenSearch, Elasticsearch or Typesense: typo fixing and results as you type.'], 'page_builder' => ['Page builder', 'Event, landing and about pages with their own look, and more to put on your home page.']];
@endphp
<x-filament-panels::page>
    <x-forumwright::admin.hero :hero="$hero">
        @unless ($license || ! $here)<a class="fh-do" href="https://forumwright.com/pricing" target="_blank" rel="noopener">See plans</a>@endunless
    </x-forumwright::admin.hero>
    @if ($here)
    <div @if (! $fixed) class="fwa-cols" style="margin-top:0" @endif>
        @unless ($fixed)
            <form wire:submit="save" class="fwa-stack">
                {{ $this->form }}
                <div><x-filament::button type="submit">Save key</x-filament::button></div>
            </form>
        @endunless
        <x-filament::section>
            <x-slot name="heading">Pro features</x-slot>
            <ul class="fwa-feat{{ $fixed ? ' is-wide' : '' }}">
                @foreach ($features as $f => $on)
                    <li>
                        <span class="fwa-tick{{ $on ? ' is-on' : '' }}">{{ $on ? '✓' : '·' }}</span>
                        <span><b>{{ $names[$f][0] }}</b><small>{{ $names[$f][1] }}</small></span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    </div>
    @else
    <x-filament::section>
        <x-slot name="heading">How this site gets Pro</x-slot>
        <ol class="fwa-steps">
            <li><b>Make a backup and download it.</b> Under <a href="{{ \Forumwright\Admin\Pages\BackupsAdmin::getUrl() }}">Backups</a>, to be on the safe side.</li>
            <li><b>Unpack the zip file in a new folder beside this site’s.</b> You get it on <a href="https://forumwright.com" target="_blank" rel="noopener">forumwright.com</a>.</li>
            <li><b>Copy <code>.env</code>, <code>storage</code>, <code>extensions</code> and <code>config</code></b> from this site’s folder into the new one.</li>
            <li><b>Point your web server and the cron job at the new folder,</b> and run in it: <code>php artisan forumwright:after-update</code></li>
        </ol>
        <p class="fwa-note" style="margin-top:12px">Do 3 and 4 in one go, at a quiet time: what’s uploaded in between stays in the old folder.</p>
        <p class="fwa-note">Everything is there as before: it’s the same database. Then paste your key here. Delete the old folder once you’re happy.</p>
    </x-filament::section>
    @endif
</x-filament-panels::page>
