@php
    $waiting = $kind === 'waiting';
    $same = $closed && $shut && $state === $kind;
    $faces = fn ($u) => $u->avatarUrl();
@endphp
<x-filament-panels::page>
    @include('forumwright::admin.who-gets-in-styles')
    <div class="fwg" x-data x-on:door-done.window="$refs.sure.close()">
        @unless ($opening)@include('forumwright::joining.tabs', ['at' => 'door'])@endunless
        <x-forumwright::admin.hero :hero="$hero">
            @if ($state === 'waiting' && ! $opening)<button type="button" class="fh-do" wire:click="$set('opening', true)">Open the community</button>@elseif ($closed && ! $opening)<button type="button" class="fh-do" x-on:click="$refs.open.showModal()">Open it again</button>@endif
        </x-forumwright::admin.hero>
        @if ($minutes !== null)
            <div class="fwg-note" role="status"><span>Nothing elsewhere is deleted yet. {{ $minutes }} {{ $minutes === 1 ? 'minute' : 'minutes' }} left to change your mind.</span><button type="button" class="fwg-btn" wire:click="leaveThem">Leave them there</button></div>
        @endif

        @if ($opening || $opened !== null)@include('forumwright::admin.opening')@endif
        @unless ($opening)
        <div class="fwg-two">
            <section class="fwg-card">
                <div class="fwg-big">
                    <div><b id="fwg-sw">Close the community</b><p>Visitors see a door instead of your pages.</p></div>
                    <button type="button" class="fwg-sw" role="switch" aria-checked="{{ $shut ? 'true' : 'false' }}" aria-labelledby="fwg-sw" wire:click="$toggle('shut')"><i></i></button>
                </div>

                @if ($shut)
                    <fieldset class="fwg-kinds">
                        <legend class="sr-only">Close the community</legend>
                        @foreach (['members' => ['shut', 'Only for members', 'For good. Members notice nothing. Everybody else meets the door.'], 'waiting' => ['soon', 'Until I open it', 'Nobody gets in but you and the people you name. Members you brought over wait too.']] as $k => [$art, $h, $p])
                            <label class="fwg-kind {{ $kind === $k ? 'is-on' : '' }}"><input type="radio" name="kind" value="{{ $k }}" wire:model.live="kind">@include('forumwright::door.art', ['kind' => $art])<span class="fwg-kind-t"><i></i><span><b>{{ $h }}</b><small>{{ $p }}</small></span></span></label>
                        @endforeach
                    </fieldset>

                    @if ($waiting)
                        <div class="fwg-row is-col">
                            <div><b>Who may come in already</b><p>You always can.</p></div>
                            <div class="fwg-lets">
                                @foreach ($early as $u)
                                    <span class="fwg-let" wire:key="early-{{ $u->id }}">@if ($face = $faces($u))<img src="{{ $face }}" alt="" width="28" height="28">@else<i>{{ $u->initials() }}</i>@endif<bdi>{{ $u->display_name }}</bdi><button type="button" wire:click="takeOff({{ $u->id }})" aria-label="Take {{ $u->display_name }} off">{{ \Forumwright\Admin\Hero::icon('x-mark', 16) }}</button></span>
                                @endforeach
                            </div>
                            <label class="fwg-find"><span class="sr-only">Add somebody by name</span><input type="search" class="fwg-in" placeholder="Add somebody by name" autocomplete="off" wire:model.live.debounce.300ms="find"></label>
                            @if ($found->isNotEmpty())
                                <ul class="fwg-found">@foreach ($found as $u)<li wire:key="found-{{ $u->id }}"><button type="button" x-on:click="$el.closest('.is-col').querySelector('input').value = ''; $wire.find = ''; $wire.letIn({{ $u->id }})">@if ($face = $faces($u))<img src="{{ $face }}" alt="" width="32" height="32">@else<i>{{ $u->initials() }}</i>@endif<span><bdi>{{ $u->display_name }}</bdi> <small dir="ltr">{{ '@'.$u->handle }}</small></span><em>Let in</em></button></li>@endforeach</ul>
                            @elseif (mb_strlen(trim($find)) > 1)
                                <p>Nobody by that name.</p>
                            @endif
                        </div>
                        <div class="fwg-row is-col"><label for="fwg-line"><b>A line on the door</b></label><input class="fwg-in" id="fwg-line" maxlength="80" placeholder="We open on January 12." wire:model.live.debounce.600ms="line"></div>
                    @elseif ($signUps)
                        <div class="fwg-row"><div><b id="fwg-ask">I say yes to each new member</b><p>Otherwise anyone with an email address can make an account and walk in.</p></div><button type="button" class="fwg-sw" role="switch" aria-checked="{{ $ask ? 'true' : 'false' }}" aria-labelledby="fwg-ask" wire:click="$toggle('ask')"><i></i></button></div>
                        @if ($ask)<div class="fwg-row"><div><b>{{ $asks > 0 ? 'You ask '.\Illuminate\Support\Str::lcfirst(trans_choice('forumwright::joining.questions', $asks)).' first' : 'Ask them something first?' }}</b><p>{{ $asks > 0 ? 'You read the answers before you say yes.' : 'Up to five questions on the sign-up form. You read the answers before you say yes.' }}</p></div><a class="fwg-btn" href="{{ \Forumwright\Admin\Pages\JoiningQuestions::getUrl() }}">{{ $asks > 0 ? 'Change' : 'Write one' }}</a></div>@endif
                    @endif
                    @if ($hasHome)
                        <div class="fwg-row"><div><b>Visitors see</b><p>{{ $front === 'home' ? 'The home page you built, without anything from inside.' : 'Your name, your line and the way in.' }}</p></div>
                            <div class="fwg-seg" role="group" aria-label="Visitors see">@foreach (['door' => 'The door', 'home' => 'My home page'] as $k => $h)<button type="button" aria-pressed="{{ $front === $k ? 'true' : 'false' }}" wire:click="$set('front', '{{ $k }}')">{{ $h }}</button>@endforeach</div></div>
                    @endif

                    <details class="fwg-also" wire:ignore.self>
                        @php $also = [...$built->where('open_when_closed', true)->pluck('title')->all(), ...($waiting ? [] : $sold->where('open_when_closed', true)->pluck('title')->all())]; @endphp
                        <summary><span>Also open to strangers: {{ implode(', ', ['signing in', 'privacy', ...$also]) }}</span><b>Change</b></summary>
                        <div class="fwg-ticks">
                            @if ($built->isNotEmpty())
                                <h3>Pages</h3><p>Your terms, for example. One that also stands in the line at the bottom of your <a href="{{ \Forumwright\Admin\Pages\MenuAdmin::getUrl() }}#footer">footer</a> is linked at the door, too.</p>
                                @foreach ($built as $p)<label wire:key="page-{{ $p->id }}"><input type="checkbox" @checked($p->open_when_closed) wire:click="tick('page', {{ $p->id }}, $event.target.checked)"><span>{{ $p->title }}</span></label>@endforeach
                            @endif
                            @if ($sold->isNotEmpty())
                                <h3>Courses</h3><p>Strangers see what it’s about, what it costs and the lessons that are free to watch. Not who takes it, and no questions.{{ $waiting ? ' Closed until you open.' : '' }}</p>
                                @foreach ($sold as $c)<label wire:key="course-{{ $c->id }}"><input type="checkbox" @checked($c->open_when_closed) wire:click="tick('course', {{ $c->id }}, $event.target.checked)"><span>{{ $c->title }}</span></label>@endforeach
                            @endif
                            @if ($built->isEmpty() && $sold->isEmpty())<p>Pages you build and courses you publish can be opened here, one by one.</p>@endif
                            @if ($fromExtensions !== [])<h3>Extensions keep these open</h3><ul>@foreach ($fromExtensions as $why)<li>{{ $why }}</li>@endforeach</ul>@endif
                        </div>
                    </details>
                @endif

                @if ($shut || $closed)
                    <div class="fwg-save">
                        @if ($same)<span class="fwg-ok">{{ \Forumwright\Admin\Hero::icon('check', 18) }}It’s closed</span>
                        @elseif ($shut)<button type="button" class="fwg-btn is-main" x-on:click="$refs.sure.showModal()">Close it…</button><small>Nothing changes until you press this.</small>
                        @elseif ($state === 'waiting')<button type="button" class="fwg-btn is-main" wire:click="$set('opening', true)">Open it…</button><small>Nothing changes until you press this.</small>
                        @else<button type="button" class="fwg-btn is-main" x-on:click="$refs.open.showModal()">Open it to everybody…</button><small>Nothing changes until you press this.</small>@endif
                    </div>
                @endif
            </section>

            <section class="fwg-see">
                <h3>What a visitor sees</h3>
                <div class="fwg-brw"><div class="fwg-brw-b"><i></i><i></i><i></i><span dir="ltr">{{ $address }}</span></div><div class="fwg-win" inert aria-hidden="true"><iframe src="{{ $preview }}" title="What a visitor sees" tabindex="-1" loading="lazy" wire:key="see-{{ md5($preview.$state) }}"></iframe></div></div>
                @if ($closed)<a class="fwg-btn" href="{{ route('forumwright.door.preview', ['bar' => 1, 'from' => 'admin']) }}">{{ \Forumwright\Admin\Hero::icon('eye', 18) }}See it full size</a>@endif
            </section>
        </div>

        <section class="fwg-card fwg-pk" aria-labelledby="fwg-pk">
            <div class="fwg-big">
                <div><b id="fwg-pk">Offer passkeys</b><p>Members can sign in with their fingerprint, face or screen lock. Everybody keeps their password, and nobody has to make one.</p></div>
                <button type="button" class="fwg-sw" role="switch" aria-checked="{{ $passkeys['on'] ? 'true' : 'false' }}" aria-labelledby="fwg-pk" wire:click="offerPasskeys({{ $passkeys['on'] ? 'false' : 'true' }})" @disabled(! $passkeys['can'])><i></i></button>
            </div>
            @if ($passkeys['note'] !== '')<p class="fwg-note">{{ $passkeys['note'] }}</p>@endif
            @if ($passkeys['about'] !== '')<p>{{ $passkeys['about'] }}</p>@endif
        </section>
        @endunless

        <dialog class="fwg-dlg" x-ref="sure" aria-labelledby="fwg-sure" wire:ignore.self>
            @include('forumwright::door.art', ['kind' => $waiting ? 'soon' : 'shut'])
            <div class="fwg-dlg-t">
                <h2 id="fwg-sure">{{ $waiting ? 'Close it until you open?' : 'Close it to visitors?' }}</h2>
                <ul class="fwg-says">
                    @if ($waiting && $waits > 0)<li>{{ \Forumwright\Admin\Hero::icon('users', 20) }}<div><b>{{ number_format($waits) }} {{ $waits === 1 ? 'member waits' : 'members wait' }} outside</b><p>They can sign in, set a password and download their data. They get no emails about what you try out.</p></div></li>@endif
                    @if (! $waiting && ! $ask && $signUps)<li class="is-warn">{{ \Forumwright\Admin\Hero::icon('users', 20) }}<div><b>Anyone can still make an account</b><p>And then they’re in. <button type="button" wire:click="$set('ask', true)">I’ll say yes to each one</button></p></div></li>@endif
                    <li>{{ \Forumwright\Admin\Hero::icon('magnifying-glass', 20) }}<div><b>Search engines forget slowly</b><p>Pages can show up in results for weeks. The door tells them they’re gone.</p></div></li>
                    @if ($copies > 0 || $followers > 0 || $rests !== '')
                        <li>{{ \Forumwright\Admin\Hero::icon('globe-alt', 20) }}<div><b>{{ $waiting && $copies > 0 ? number_format($copies).' '.($copies === 1 ? 'post stays' : 'posts stay').' on '.$where : 'Nothing new goes out' }}</b><p>{{ $waiting ? 'Nothing new goes there until you open.' : ($followers > 0 ? number_format($followers).' '.($followers === 1 ? 'person follows' : 'people follow').' your members from other servers. They get nothing more.' : '') }}{{ $rests === '' ? '' : ' '.$rests.(str_contains($rests, ' and ') ? ' rest too.' : ' rests too.') }}</p></div></li>
                    @endif
                </ul>
                @if (! $waiting && $copies > 0)
                    <fieldset class="fwg-gone">
                        <legend>{{ $copies === 1 ? 'One of your posts is' : number_format($copies).' copies of your posts are' }} on {{ $where }}. What about {{ $copies === 1 ? 'it' : 'them' }}?</legend>
                        <label class="{{ $elsewhere === 'delete' ? 'is-on' : '' }}"><input type="radio" name="gone" value="delete" wire:model.live="elsewhere"><i></i><span><b>Ask for {{ $copies === 1 ? 'it' : 'them' }} to be deleted</b><small>Most servers do it, nobody can make them. They won’t come back if you open again.</small></span></label>
                        <label class="{{ $elsewhere === 'stay' ? 'is-on' : '' }}"><input type="radio" name="gone" value="stay" wire:model.live="elsewhere"><i></i><span><b>Leave {{ $copies === 1 ? 'it' : 'them' }} there</b><small>Anybody can go on reading them, even while you’re closed. What people change while it’s closed stays as it was in the copies. Deleting still reaches them.</small></span></label>
                    </fieldset>
                    @error('elsewhere')<p class="fwg-err" role="alert">{{ $message }}</p>@enderror
                @endif
                <div class="fwg-dlg-b"><button type="button" class="fwg-btn is-main" wire:click="close" wire:loading.attr="disabled" @disabled(! $waiting && $copies > 0 && $elsewhere === null)>{{ $waiting ? 'Close it until I open' : 'Close it to visitors' }}</button><button type="button" class="fwg-btn is-quiet" x-on:click="$refs.sure.close()">Not now</button></div>
                <p class="fwg-tiny">{{ match (true) { $waiting => 'Nothing is deleted anywhere. You can open it at any moment.', $copies > 0 && $elsewhere === null => 'Pick one of the two, then you can close it.', $copies > 0 && $elsewhere === 'delete' => 'You have 10 minutes to change your mind. Until then, nothing is deleted.', default => 'Nothing is deleted. You can open it again at any moment.' } }}</p>
            </div>
        </dialog>

        <dialog class="fwg-dlg" x-ref="open" aria-labelledby="fwg-open" x-on:door-done.window="$el.close()" wire:ignore.self>
            @include('forumwright::door.art', ['kind' => 'open'])
            <div class="fwg-dlg-t">
                <h2 id="fwg-open">Open it to everybody?</h2>
                <ul class="fwg-says">
                    <li>{{ \Forumwright\Admin\Hero::icon('eye', 20) }}<div><b>Visitors look around</b><p>They see everything your groups and tags allow, also what was written while it was closed. Search engines may come too.</p></div></li>
                    @if ($rests !== '' || $followers > 0)<li>{{ \Forumwright\Admin\Hero::icon('globe-alt', 20) }}<div><b>New posts go out again</b><p>What was written while it was closed isn’t sent to other networks.</p></div></li>@endif
                </ul>
                <div class="fwg-dlg-b"><button type="button" class="fwg-btn is-main" wire:click="open" wire:loading.attr="disabled">Open it now</button><button type="button" class="fwg-btn is-quiet" x-on:click="$refs.open.close()">Not now</button></div>
            </div>
        </dialog>
    </div>
</x-filament-panels::page>
