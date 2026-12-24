@php $names = ['users' => 'Members', 'staff' => 'Admins and mods', 'tags' => 'Tags and categories', 'discussions' => 'Discussions', 'replies' => 'Replies', 'likes' => 'Likes', 'answers' => 'Best answers', 'polls' => 'Polls', 'counts' => 'Counts', 'avatars' => 'Avatars', 'courses' => 'Courses', 'lessons' => 'Lessons', 'enrollments' => 'Enrollments']; @endphp
<x-filament-panels::page>
    <x-forumwright::admin.hero :hero="$hero" />
    @include('forumwright::admin.partials.import-check')
    <div class="fwa-cols">
        <form wire:submit="check" class="fwa-stack">
            {{ $this->form }}
            <div class="fwa-actions">
                <x-filament::button type="submit" color="gray">Save and check</x-filament::button>
                @if ($configured)<x-filament::button type="button" color="gray" outlined wire:click="forget" data-fw-confirm="Remove the saved connection details?" data-fw-confirm-ok="Remove">Forget the connection</x-filament::button>@endif
            </div>
        </form>
        <div class="fwa-stack" @if ($running) wire:poll.3s @endif>
            @if ($survey)
                <x-filament::section>
                    <x-slot name="heading">What will come over</x-slot>
                    <ul class="fwa-servers">@foreach ($survey as $what => $n)<li><span>{{ ucfirst($what) }}</span><b>{{ number_format($n) }}</b></li>@endforeach</ul>
                    <p class="fwa-note" style="margin-top:10px">Members sign in with the same email and password they used on the old forum (older password types are upgraded at their first sign-in). Anyone who already has an account here with the same email is matched to it.</p>
                    @if ($closing)
                        <div class="fwa-areas">
                            <h3>{{ count($closing) === 1 ? '1 private area' : number_format(count($closing)).' private areas' }}</h3>
                            <p class="fwa-note">Guests couldn’t read {{ count($closing) === 1 ? 'this one' : 'these' }} on the old community, or it doesn’t say. Only admins can read {{ count($closing) === 1 ? 'it' : 'these' }} at first. You decide who else may.</p>
                            <ul class="fwa-taglinks">@foreach (array_slice($closing, 0, 100) as $name)<li><b>{{ $name }}</b></li>@endforeach @if (count($closing) > 100)<li><b>And {{ number_format(count($closing) - 100) }} more</b></li>@endif</ul>
                        </div>
                    @endif
                    @if (($moving['count'] ?? 0) > 0)
                        <div class="fwa-areas">
                            <h3>{{ $moving['count'] === 1 ? '1 discussion closes' : number_format($moving['count']).' discussions close' }}</h3>
                            <p class="fwa-note">An earlier version left {{ $moving['count'] === 1 ? 'it' : 'them' }} open here, though guests couldn’t read {{ $moving['count'] === 1 ? 'it' : 'them' }} on the old community. This run moves {{ $moving['count'] === 1 ? 'it' : 'them' }} to tags for admins only, out of: {{ implode(', ', array_slice($moving['from'], 0, 50)) }}{{ count($moving['from']) > 50 ? '…' : '' }}.</p>
                        </div>
                    @endif
                    @if ($wasPrivate)
                        <div class="fwa-areas">
                            <h3>Names and profiles</h3>
                            <p class="fwa-note">Your old community was private as a whole. Members’ names and profiles can be seen here by everyone, and there’s no setting to close them yet. If that’s not all right for your members, wait with the import.</p>
                        </div>
                    @endif
                </x-filament::section>
            @endif
            <x-filament::section>
                <x-slot name="heading">{{ $done ? 'Import finished' : ($stalled ? 'Import stopped' : ($running ? 'Importing…' : 'Import')) }}</x-slot>
                <p class="fwa-note" style="margin-bottom:10px">@if ($started){{ $done ? 'Last run' : 'This run' }}: {{ $ranName }} · {{ number_format((int) ($status['counts']['users'] ?? 0)) }} {{ (int) ($status['counts']['users'] ?? 0) === 1 ? 'member' : 'members' }}{{ ! empty($status['finished_at']) ? ' · finished '.\Illuminate\Support\Carbon::parse($status['finished_at'])->diffForHumans() : '' }}@else Nothing imported yet.@endif</p>
                <div class="fwa-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $percent }}"><span style="width: {{ $percent }}%"></span></div>
                <ul class="fwa-checks" style="margin-top:12px">
                    @foreach ($stages as $s)
                        @php $i = array_search($s, $stages, true); $cur = array_search($status['stage'] ?? $stages[0], $stages, true); $past = $done || ($cur !== false && $i < $cur); @endphp
                        @foreach ($s === 'courses' ? ['courses', 'lessons', 'enrollments'] : [$s] as $row)
                            <li><span class="fwa-check {{ $past ? 'is-ok' : '' }}" style="{{ $past ? '' : 'background:var(--gray-300)' }}">{{ $past ? '✓' : '' }}</span><span>{{ $names[$row] }}</span><b>{{ number_format((int) ($status['counts'][$row] ?? 0)) }}</b></li>
                        @endforeach
                    @endforeach
                </ul>
                @if (! empty($status['plain']))<p class="fwa-note" style="margin-top:10px">{{ count($status['plain']) === 1 ? 'One post' : \Forumwright\Import\ForumImporter::many($status['plain']).' posts' }} came over as plain text, because the formatting couldn’t be read. On the old forum: {{ implode(', ', array_slice($status['plain'], 0, 10)) }}{{ count($status['plain']) > 10 ? '…' : '' }}.</p>@endif
                @if (! empty($status['cut']))<p class="fwa-note" style="margin-top:10px">{{ count($status['cut']) === 1 ? 'One very long post' : \Forumwright\Import\ForumImporter::many($status['cut']).' very long posts' }} came over cut, because the database wouldn’t make room (its user may not be allowed to change tables). On the old forum: {{ implode(', ', array_slice($status['cut'], 0, 10)) }}{{ count($status['cut']) > 10 ? '…' : '' }}.</p>@endif
                @if (! empty($status['error']))<p class="fwa-note" style="margin-top:10px;color:light-dark(#dc2626,#f87171)">Stopped: {{ $status['error'] }}</p>@endif
                @if ($stalled)<p class="fwa-note" style="margin-top:10px;color:light-dark(#dc2626,#f87171)">Nothing has come over for a few minutes: the import stopped partway. Carry on, and it continues from here. Nothing is doubled.</p>@endif
                @if ($private->isNotEmpty())
                    <div class="fwa-areas">
                        <h3>{{ $private->count() === 1 ? '1 tag for private areas' : number_format($private->count()).' tags for private areas' }}</h3>
                        <p class="fwa-note">They came over for admins only. You decide who else may: open a tag to choose.</p>
                        <ul class="fwa-closed">
                            @foreach ($private->take(100) as $t)
                                @php $sees = $seenBy[$t->id] ?? 'everyone'; @endphp
                                <li><a href="{{ \Forumwright\Admin\Resources\Tags\TagsResource::getUrl('index', ['tableAction' => 'edit', 'tableActionRecord' => $t->id]) }}"><span aria-hidden="true" style="background:{{ $t->color }}"></span>{{ $t->name }}</a>
                                    @if ($sees === 'admins')<x-filament::button type="button" size="sm" color="gray" wire:click="letModeratorsIn({{ $t->id }})" aria-label="Let moderators in too: {{ $t->name }}">Let moderators in too</x-filament::button>@else<small>{{ ['staff' => 'Admins and moderators', 'members' => 'Members', 'everyone' => 'Everyone'][$sees] }}</small>@endif
                                </li>
                            @endforeach
                            @if ($private->count() > 100)<li><a href="{{ \Forumwright\Admin\Resources\Tags\TagsResource::getUrl('index') }}">And {{ $private->count() - 100 }} more</a></li>@endif
                        </ul>
                    </div>
                @endif
                @if ($partStaff->isNotEmpty())
                    <div class="fwa-areas">
                        <h3>{{ $partStaff->count() === 1 ? '1 person looked after a part of it' : number_format($partStaff->count()).' people looked after a part of it' }}</h3>
                        <p class="fwa-note">A role here is for the whole site, so they didn’t get one. Give them a role if you want.</p>
                        <ul class="fwa-closed">
                            @foreach ($partStaff->take(100) as $p)
                                <li><a href="{{ \Forumwright\Admin\Resources\Members\MembersResource::getUrl('view', ['record' => $p['user']]) }}">{{ $p['user']->display_name }}</a>
                                    <small>{{ $p['admin'] ? 'Was an admin there, but not allowed everything' : ($p['areas'] ? 'Moderated '.implode(', ', $p['areas']).' there' : 'Was a moderator there, not of everything') }}{{ $p['roles'] !== '' ? '. Role here now: '.$p['roles'] : '' }}</small></li>
                            @endforeach
                            @if ($partStaff->count() > 100)<li><small>And {{ $partStaff->count() - 100 }} more</small></li>@endif
                        </ul>
                    </div>
                @endif
                <div class="fwa-actions" style="margin-top:14px">
                    @if ($stalled)<x-filament::button type="button" wire:click="carryOn">Carry on</x-filament::button>@else
                    @if ($survey === null && $configured && ! $running)<x-filament::button type="button" wire:click="look">See what will come over</x-filament::button>@else
                    <x-filament::button type="button" wire:click="start" :disabled="$running || ! $configured" data-fw-confirm="{{ $done ? 'Run the import again? Only what’s new comes over; nothing is doubled.' : 'Start importing now? It runs in the background.' }}" data-fw-confirm-ok="{{ $done ? 'Catch up' : 'Start' }}">{{ $done ? 'Run again (catch up)' : ($running ? 'Running…' : 'Start the import') }}</x-filament::button>@endif
                    @endif
                </div>
                @if ($done && $invitable > 0)
                    <div class="fwa-alert" style="margin-top:14px">
                        <b>Next: invite them</b>
                        <p style="margin:4px 0 12px">{{ number_format($invitable) }} imported {{ $invitable === 1 ? 'member hasn’t' : 'members haven’t' }} signed in here yet. Passwords from {{ $ran === 'circle' ? 'Circle' : ($ran === 'skool' ? 'Skool' : 'some forums') }} can’t move over, so each gets an email with a link to set one.</p>
                        <div class="fwa-actions"><x-filament::button type="button" wire:click="invite" data-fw-confirm="Email {{ number_format($invitable) }} imported {{ $invitable === 1 ? 'member' : 'members' }} a link to set their password and sign in here?" data-fw-confirm-ok="Send the invites">Email them an invite</x-filament::button></div>
                    </div>
                @endif
                <p class="fwa-note" style="margin-top:10px">Moving for real? Import now, check everything, then close the old one and run it once more to bring the last posts over. Big communities can run it from the command line instead, with the details saved here: <code>php artisan forumwright:import {{ $command }}</code></p>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
