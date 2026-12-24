<div class="fwh-two is-even">
    <div>
        <section class="fwh-card"><h2>Where it answers</h2>
            @forelse ($places as $place)
                <div class="fwh-row" wire:key="place-{{ $place['id'] }}"><i class="fwh-dot" style="background:{{ $place['color'] }}"></i><div class="fwh-g"><b>{{ $place['name'] }}</b><p class="fwh-s">@if ($place['in'] !== '')In {{ $place['in'] }} · @endif{{ number_format($place['week']) }} new {{ $place['week'] === 1 ? 'post' : 'posts' }} a week</p></div>{!! $switch($place['name'], $place['on'], 'place('.$place['id'].', '.($place['on'] ? 'false' : 'true').')') !!}</div>
            @empty
                <p class="fwh-s" style="margin-top:10px">It answers in tags everyone can open, and there are none yet. <a href="{{ \Forumwright\Admin\Resources\Tags\TagsResource::getUrl() }}">Make one</a></p>
            @endforelse
            <div class="fwh-note">{{ $icon('info', 20) }}<p>New posts here, with their discussion, go to {{ $companyName }} so {{ $helper }} can answer and follow up. Never the posts of members who opted out.@if ($closed > 0) Tags that not everyone can open aren’t in this list.@endif</p></div>
        </section>
        <section class="fwh-card"><h2>Private places <span class="fwh-pro">PRO</span></h2>
            @foreach ([['people', '#2b59c3', 'Members-only places', 'It answers there with what those readers can open.'], ['lock', '#7a4bc2', 'Private groups', 'It uses that group’s posts and guides only inside the group.'], ['shield', '#475569', 'Staff guides', 'Only in places where everyone is staff.']] as [$rowIcon, $rowColor, $rowName, $rowText])
                <div class="fwh-row">{!! $tile($rowIcon, $rowColor) !!}<div class="fwh-g"><b>{{ $rowName }}</b><p class="fwh-s">{{ $rowText }}</p></div><span class="fwh-soon">Coming soon</span></div>
            @endforeach
        </section>
    </div>
    <div>
        <section class="fwh-card"><h2>Where answers come from</h2>
            <div class="fwh-row">{!! $tile('book', '#b45309') !!}<div class="fwh-g"><b>Public guides</b><p class="fwh-s">Always first.</p></div><span class="fwh-pl is-ok">Always</span></div>
            <div class="fwh-row">{!! $tile('globe', '#14713d') !!}<div class="fwh-g"><b>Public discussions</b><p class="fwh-s">What members wrote elsewhere on the site. <a href="{{ route('forumwright.settings.profile') }}#ai">Each member can opt out</a>.</p></div>{!! $switch('Public discussions', $discussions, 'allow(\'discussions\', '.($discussions ? 'false' : 'true').')') !!}</div>
        </section>
        <section class="fwh-card"><h2>Other networks</h2>
            <div class="fwh-row">{!! $tile('globe', '#475569') !!}<div class="fwh-g"><b>Answer posts from outside</b><p class="fwh-s">From the fediverse, Bluesky and the other networks. Those people never saw your privacy page.</p></div>{!! $switch('Answer posts from outside', $outside, 'allow(\'outside\', '.($outside ? 'false' : 'true').')') !!}</div>
        </section>
        <section class="fwh-card fwh-never"><h2>{{ $icon('lock', 21) }}Never, whatever you turn on</h2><p>Private messages, posts waiting for a moderator, removed posts, drafts, paid courses and the email address of an account.</p></section>
    </div>
</div>
