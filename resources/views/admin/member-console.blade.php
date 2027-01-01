<x-filament-panels::page>
    <div class="fwa" style="display: flex; flex-direction: column; gap: 18px">
        <x-forumwright::admin.hero :hero="$hero">
            @if ($canAct && $u->isWaiting())
                <button type="button" class="fh-do" wire:click="approve" wire:loading.attr="disabled" wire:target="approve">Approve</button>
            @elseif ($canMessage)
                <a class="fh-do" href="{{ route('forumwright.messages.new', ['to' => $u->handle]) }}" target="_blank">Message</a>
            @endif
        </x-forumwright::admin.hero>

        @if (! $closed && ($u->email_problem || $canChangeEmail))
            <section class="fwa-card fwa-pad fwa-mail" x-data="{ open: {{ $errors->has('newEmail') ? 'true' : 'false' }} }" @unless ($u->email_problem) x-show="open" x-cloak x-on:fw-change-address.window="open = true; $nextTick(() => $el.scrollIntoView({ block: 'center' }))" @endunless>
                @if ($u->email_problem)
                    <div class="fwa-mail-record" style="margin-top: 0; font-size: 14.5px"><b>{{ $u->email_problem === 'gone' ? 'No email since' : 'No digests or notifications since' }} {{ \Forumwright\Members\Zones::atSite($u->email_problem_at)?->isoFormat('MMMM D') }}.</b>
                        @if ($u->email_problem === 'spam') They marked {{ $u->email_problem_kind === 'digest' ? 'a digest' : 'one of our emails' }} as spam. Emails about their password still go out.@elseif ($u->email_problem_said) Their mail server said: {{ $u->email_problem_said }}@else The mailbox doesn’t exist.@endif</div>
                @endif
                @if ($canAct)
                    @if ($u->email_problem)<div class="fwa-mail-row" style="margin-top: 14px" x-show="! open">
                        <button type="button" class="fwa-mail-btn is-line" wire:click="emailAgain" wire:loading.attr="disabled">Email them again</button>
                        @if ($canChangeEmail)<button type="button" class="fwa-mail-btn is-line" x-on:click="open = true; $nextTick(() => $refs.addr.focus())">Change their address</button>@endif
                    </div>@endif
                    @if ($canChangeEmail)
                        <form wire:submit="changeAddress" x-show="open" x-cloak class="fwa-field" style="margin-top: {{ $u->email_problem ? '14px' : '0' }}">
                            <label for="newemail">New email</label>
                            <input id="newemail" x-ref="addr" type="email" wire:model="newEmail" required maxlength="255" autocomplete="off" dir="ltr">
                            <p class="fwa-muted" style="margin: 6px 0 0">We send it a link to confirm. Only do this for someone you’re sure about: whoever reads that mailbox can get into the account.</p>
                            <div class="fwa-mail-row" style="margin-top: 12px"><button type="submit" class="fwa-mail-btn" wire:loading.attr="disabled">Change it</button><button type="button" class="fwa-mail-btn is-line" x-on:click="open = false">Cancel</button></div>
                        </form>
                    @endif
                @endif
            </section>
        @endif

        <div class="fwa-cols" style="margin-top: 0">
            <div class="fwa-main">
                <section class="fwa-card fwa-pad">
                    <h3 class="fwa-h">At a glance</h3>
                    <div class="fwa-grid" style="margin-top: 12px">
                        <div class="fwa-stat"><span class="fwa-muted">Followers</span><strong>{{ number_format($u->followers_count) }}</strong></div>
                        <div class="fwa-stat"><span class="fwa-muted">Following</span><strong>{{ number_format($u->following_count) }}</strong></div>
                        <div class="fwa-stat"><span class="fwa-muted">Messages sent</span><strong>{{ number_format($counts['messages']) }}</strong></div>
                        <div class="fwa-stat"><span class="fwa-muted">Blocked by</span><strong>{{ number_format($counts['blockedBy']) }}</strong></div>
                    </div>
                    <p class="fwa-muted" style="margin: 10px 0 0">Message counts only: staff never read private conversations, apart from a reported message and the few before it.</p>
                </section>

                @if ($joining !== null && $joining['answers'] === [] && $joining['spared'] !== null)
                    <p class="fwa-card fwa-pad" style="margin: 0">{{ __('forumwright::joining.not_asked_'.$joining['spared']) }}</p>
                @elseif ($joining !== null && $joining['answers'] !== [])
                    <section class="fwa-card fwa-pad">
                        <h3 class="fwa-h" style="margin-bottom: 12px">What they answered <span class="fwa-muted" style="font-weight: 500">· only the team sees this</span></h3>
                        @include('forumwright::joining.answers', ['answers' => $joining['answers']])
                        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; margin-top: 10px">
                            <span class="fwa-muted">{{ $u->awaiting_approval_at !== null && $u->suspended_at === null ? 'Kept until you decide, a year at most.' : 'Deletes itself on '.\Forumwright\Members\Zones::atSite($joining['until'])->isoFormat('LL').'.' }}</span>
                            @if ($canAct)<button type="button" wire:click="deleteAnswers" data-fw-confirm-danger data-fw-confirm="Delete what {{ $u->display_name }} answered? It can’t be brought back." data-fw-confirm-ok="Delete" class="fwa-error" style="margin: 0; min-height: 44px; padding: 0; border: 0; background: none; font-size: 14px; font-weight: 600; cursor: pointer">Delete the answers</button>@endif
                        </div>
                    </section>
                @endif

                <section class="fwa-card fwa-pad">
                    <h3 class="fwa-h">What happened</h3>
                    <ol class="fwa-list" style="margin-top: 8px">
                        @foreach ($timeline as $e)
                            <li class="fwa-tl" wire:key="tl-{{ $e['key'] }}">
                                <span class="fwa-dot" style="margin-top: 6px; background: {{ ['bad' => '#e5484d', 'good' => '#0e9f6e', 'staff' => '#2b59c3', 'plain' => '#8a96ab'][$e['tone']] }}"></span>
                                <div style="min-width: 0">
                                    <p class="fwa-said" dir="auto">@include('forumwright::admin.partials.said', ['say' => $e['say']])</p>
                                    @if ($e['more'] !== null)<p class="fwa-muted" style="margin: 2px 0 0; overflow-wrap: anywhere"><bdi>{{ $e['more'] }}</bdi></p>@endif
                                    <p class="fwa-muted" style="margin: 2px 0 0">{{ \Forumwright\Members\Zones::atSite($e['at'])?->isoFormat('lll') }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                    @if ($allOfIt !== null)<a href="{{ $allOfIt }}" class="fwd-link" style="display: inline-flex; align-items: center; min-height: 44px">Everything about this member</a>@endif
                </section>

                <section class="fwa-card fwa-pad">
                    <h3 class="fwa-h">Moderator notes <span class="fwa-muted" style="font-weight: 500">· only staff see these</span></h3>
                    @if ($closed)<p class="fwa-muted" style="margin: 8px 0 0">Notes about somebody at or above your own rank aren’t shown.</p>@else
                    @forelse ($notes as $n)
                        <div class="fwa-remark"><p style="margin: 0; white-space: pre-line">{{ $n->body }}</p><p class="fwa-muted" style="margin: 4px 0 0">{{ $n->author ?? 'Deleted member' }} · {{ \Illuminate\Support\Carbon::parse($n->created_at)->diffForHumans() }}</p></div>
                    @empty
                        <p class="fwa-muted" style="margin: 8px 0 0">No notes yet.</p>
                    @endforelse
                    @endif
                    @if ($canAct)
                    <form wire:submit="addNote" class="fwa-field" style="margin-top: 12px">
                        <label for="note">Add a note</label>
                        <textarea id="note" wire:model="note" rows="2" maxlength="2000" placeholder="What should the next moderator know?"></textarea>
                        <div style="margin-top: 8px"><x-filament::button type="submit" size="sm">Save note</x-filament::button></div>
                    </form>
                    @endif
                </section>
            </div>

            <aside class="fwa-side" style="display: flex; flex-direction: column; gap: 16px; max-width: 400px">
                <section class="fwa-card fwa-pad">
                    <h3 class="fwa-h">Roles</h3>
                    <ul class="fwa-list" style="margin-top: 10px; display: flex; flex-direction: column; gap: 8px">
                        @forelse ($roles as $r)
                            <li style="display: flex; align-items: center; justify-content: space-between; gap: 10px">
                                <span class="fwa-chip" style="flex: none"><span class="fwa-dot" style="width: 8px; height: 8px; background: {{ $r->color }}"></span>{{ $r->name }}</span>
                                <span class="fwa-muted" style="text-align: end; min-width: 0">
                                    @if ($r->isAutomatic()){{ $r->howGiven() }}@elseif ($assigned[$r->id] ?? null)until {{ \Forumwright\Members\Zones::atSite($assigned[$r->id])->isoFormat('LL') }}@else by hand @endif
                                    @if ($canAct && in_array($r->id, $removable, true))
                                        · <x-filament::link tag="button" wire:click="takeRole({{ $r->id }})" data-fw-confirm-danger data-fw-confirm="Take the {{ $r->name }} role away?" data-fw-confirm-ok="Take it away" size="sm" color="danger">Remove</x-filament::link>
                                    @endif
                                </span>
                            </li>
                        @empty
                            <li class="fwa-muted">No roles.</li>
                        @endforelse
                    </ul>
                    @if ($canAct && $grantable->isNotEmpty())
                        <form wire:submit="giveRole" class="fwa-grid" style="margin-top: 14px">
                            <div class="fwa-field"><label for="give">Give a role</label>
                                <select id="give" wire:model="giveRoleId"><option value="">Pick one</option>@foreach ($grantable as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select>
                                @error('giveRoleId')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                            <div class="fwa-field"><label for="until">Until (optional)</label><input id="until" type="date" wire:model="giveUntil" min="{{ \Forumwright\Members\Zones::atSite(now())->addDay()->toDateString() }}">@error('giveUntil')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                            <div><x-filament::button type="submit" size="sm">Give role</x-filament::button></div>
                        </form>
                    @endif
                </section>

                @if ($connectionsOn)
                    <section class="fwa-card fwa-pad">
                        <h3 class="fwa-h">Connections <span class="fwa-muted" style="font-weight: 500">· {{ number_format($linkTotal) }}</span></h3>
                        @if ($memberLabelChoices->isNotEmpty())
                            <p class="fwa-muted" style="margin: 8px 0 6px">Labels (shown on their profile)</p>
                            <ul style="display: flex; flex-wrap: wrap; gap: 6px; list-style: none; margin: 0; padding: 0">
                                @forelse ($memberLabels as $ml)
                                    <li class="fwa-chip"><span class="fwa-dot" style="width: 8px; height: 8px; background: {{ $ml->color }}"></span>{{ $ml->name }}@if ($canAct) <x-filament::link tag="button" wire:click="removeLabel({{ $ml->id }})" size="sm" color="danger" aria-label="Remove {{ $ml->name }}">×</x-filament::link>@endif</li>
                                @empty
                                    <li class="fwa-muted">None yet.</li>
                                @endforelse
                            </ul>
                            @if ($canAct)
                                <form wire:submit="addLabel" style="display: flex; gap: 8px; align-items: end; margin-top: 10px">
                                    <div class="fwa-field" style="flex: 1; min-width: 0"><label for="addlabel" class="sr-only">Add a label</label>
                                        <select id="addlabel" wire:model="addLabelId"><option value="">Add a label…</option>@foreach ($memberLabelChoices as $l)<option value="{{ $l->id }}">{{ $l->name }}</option>@endforeach</select>
                                        @error('addLabelId')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                                    <x-filament::button type="submit" size="sm" color="gray">Add</x-filament::button>
                                </form>
                            @endif
                        @endif
                        <ul style="margin: 12px 0 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 8px; font-size: 14px">
                            @forelse ($links as $p)
                                @php $l = $allLabels->get((int) $p->connection_label); @endphp
                                <li style="display: flex; align-items: center; justify-content: space-between; gap: 10px; min-width: 0">
                                    <span style="min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap"><a href="{{ route('forumwright.profile', $p->handle) }}" target="_blank">{{ $p->display_name }}</a> <span class="fwa-muted">· {{ $l?->nameFor($p->connection_subject === null ? null : (int) $p->connection_subject, (int) $p->id) }}</span></span>
                                    @if ($canAct)<x-filament::link tag="button" wire:click="removeLink({{ $p->id }})" data-fw-confirm-danger data-fw-confirm="Remove the connection between {{ $u->display_name }} and {{ $p->display_name }}? Neither is told." data-fw-confirm-ok="Remove" size="sm" color="danger">Remove</x-filament::link>@endif
                                </li>
                            @empty
                                <li class="fwa-muted">No connections.</li>
                            @endforelse
                        </ul>
                        @if ($canAct && $pairLabels->isNotEmpty())
                            <form wire:submit="setLink" class="fwa-grid" style="margin-top: 14px">
                                <div class="fwa-field"><label for="linkhandle">Connect with (username)</label><input id="linkhandle" type="text" wire:model="linkHandle" placeholder="@username" autocomplete="off">@error('linkHandle')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                                <div class="fwa-field"><label for="linklabel">As</label>
                                    <select id="linklabel" wire:model.live="linkLabelId"><option value="">Pick a label</option>@foreach ($pairLabels as $l)<option value="{{ $l->id }}">{{ $l->name }}{{ $l->reverse_name ? ' / '.$l->reverse_name : '' }}</option>@endforeach</select>
                                    @error('linkLabelId')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                                @php $picked = $pairLabels->get((int) $linkLabelId); @endphp
                                @if ($picked?->reverse_name)
                                    <fieldset class="fwa-field"><legend>Who is the {{ mb_strtolower($picked->name) }}?</legend>
                                        <label style="display: flex; gap: 6px; align-items: center"><input type="radio" wire:model="linkSubject" value="other"> The other member</label>
                                        <label style="display: flex; gap: 6px; align-items: center"><input type="radio" wire:model="linkSubject" value="me"> {{ $u->display_name }}</label>
                                    </fieldset>
                                @endif
                                <div><x-filament::button type="submit" size="sm">Set connection</x-filament::button></div>
                            </form>
                        @endif
                    </section>
                @endif

                <section class="fwa-card fwa-pad">
                    <h3 class="fwa-h">Trust level {{ $u->trust_level }}{{ $u->trust_locked ? ' (locked)' : '' }}</h3>
                    @if ($progress !== [])
                        <p class="fwa-muted" style="margin: 4px 0 12px">Reaches level 1 by itself, then can post links, pictures and messages.</p>
                        @foreach ($progress as $step)
                            @php $pct = $step['goal'] > 0 ? min(100, (int) round($step['done'] / $step['goal'] * 100)) : 0; @endphp
                            <div style="margin-bottom: 10px">
                                <div style="display: flex; justify-content: space-between; gap: 8px; font-size: 14px"><span>{{ $step['label'] }}</span><strong>{{ $step['unit'] === '' ? ($step['done'] ? 'Done' : 'Not yet') : $step['done'].' / '.$step['goal'].' '.$step['unit'] }}</strong></div>
                                <div style="height: 8px; border-radius: 99px; background: var(--fwa-line); margin-top: 4px"><div style="width: {{ $pct }}%; height: 8px; border-radius: 99px; background: var(--primary-500)"></div></div>
                            </div>
                        @endforeach
                    @endif
                    @if ($canAct)
                        <form wire:submit="saveTrust" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-top: 8px">
                            <div class="fwa-field" style="flex: 1 1 120px"><label for="tl">Set level</label><select id="tl" wire:model="trustLevel">@for ($l = 0; $l <= 4; $l++)<option value="{{ $l }}">{{ $l }}</option>@endfor</select></div>
                            <label style="display: flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 600; min-height: 40px"><input type="checkbox" wire:model="trustLock" style="width: 18px; height: 18px"> Lock it</label>
                            <x-filament::button type="submit" size="sm" color="gray">Save</x-filament::button>
                        </form>
                    @endif
                </section>

                <section class="fwa-card fwa-pad">
                    <h3 class="fwa-h">Account</h3>
                    @if ($closed)<p class="fwa-muted" style="margin: 10px 0 0">The email address, sign-ins, IP addresses and reports of somebody at or above your own rank aren’t shown.</p>@else
                    <dl style="margin: 10px 0 0; display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 8px 14px; font-size: 14px">
                        <dt class="fwa-muted">Last active</dt><dd style="margin: 0">{{ $sessions->isNotEmpty() ? \Illuminate\Support\Carbon::createFromTimestamp($sessions->first()->last_activity)->diffForHumans() : 'Not signed in recently' }}</dd>
                        <dt class="fwa-muted">Signed in on</dt><dd style="margin: 0">{{ trans_choice('{0} no devices|{1} 1 device|[2,*] :count devices', $sessions->count(), ['count' => $sessions->count()]) }}</dd>
                        <dt class="fwa-muted">Recent IP</dt><dd style="margin: 0; overflow-wrap: anywhere">{{ $sessions->first()?->ip_address ?? '—' }}@if ($sameIp > 0) · <strong>{{ $sameIp }} other {{ \Illuminate\Support\Str::plural('member', $sameIp) }}</strong>@endif</dd>
                        <dt class="fwa-muted">Email</dt><dd style="margin: 0">{{ $u->email_verified_at ? 'Confirmed '.\Forumwright\Members\Zones::atSite($u->email_verified_at)->isoFormat('LL') : 'Not confirmed' }}</dd>
                        @if ($twoFactor !== null)<dt class="fwa-muted">Two-factor</dt><dd style="margin: 0">{{ $twoFactor ? 'On' : 'Off' }}@if ($twoFactor && $u->email_problem === 'gone') · <span>to reset it, change their address first</span>@endif</dd>@endif
                        <dt class="fwa-muted">Reports</dt><dd style="margin: 0">{{ $reports->count() === 0 ? 'None' : $openReports.' open, '.($reports->count() - $openReports).' closed (recent)' }}</dd>
                    </dl>
                    @endif
                    @if ($canAct)
                        <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px">
                            @if (! $u->email_verified_at)<x-filament::button size="sm" color="gray" wire:click="confirmEmail">Mark email confirmed</x-filament::button>@endif
                            @if ($canChangeEmail && ! $u->email_problem)<x-filament::button size="sm" color="gray" x-on:click="$dispatch('fw-change-address')">Change their address</x-filament::button>@endif
                            <x-filament::button size="sm" color="gray" wire:click="signOutEverywhere" data-fw-confirm-danger data-fw-confirm="Sign {{ $u->display_name }} out on every device?" data-fw-confirm-ok="Sign out">Sign out everywhere</x-filament::button>
                            @if ($mayReset){{ $this->resetTwoFactorAction }}@endif
                        </div>
                    @endif
                </section>

                @if ($canAct)
                    <section class="fwa-card fwa-pad" style="border-color: color-mix(in oklab, var(--danger-500) 40%, transparent)">
                        <h3 class="fwa-h">{{ $u->suspended_at ? 'Suspended' : 'Suspend' }}</h3>
                        @php $pays = app(\Forumwright\Members\Payers::class)->of($u); @endphp
                        @if ($u->suspended_at)
                            <p style="margin: 6px 0 10px">Since {{ \Forumwright\Members\Zones::atSite($u->suspended_at)->isoFormat('LL') }}: {{ $u->suspended_reason }}</p>
                            <x-filament::button size="sm" color="gray" wire:click="unsuspend">Lift suspension</x-filament::button>
                            @if ($pays['count'] > 0)
                                <div style="margin-top: 14px; font-size: 14px">
                                    @include('forumwright::admin.pays-for', ['name' => $u->display_name, 'pays' => $pays])
                                    <p class="fwa-muted" style="margin: 6px 0 10px">They can’t open these groups while they’re suspended.</p>
                                    <x-filament::button size="sm" color="danger" outlined wire:click="endMemberships" data-fw-confirm-danger data-fw-confirm="End the memberships {{ $u->display_name }} pays for? {{ \Forumwright\Admin\Resources\Members\MembersResource::ENDING }}" data-fw-confirm-ok="End them" data-fw-confirm-no="Leave them">End their memberships</x-filament::button>
                                </div>
                            @endif
                        @else
                            <form wire:submit="suspend" class="fwa-field" style="margin-top: 8px">
                                <label for="why">Reason (the member sees this)</label>
                                <textarea id="why" wire:model="suspendReason" rows="2" maxlength="500"></textarea>
                                @if ($elsewhere > 0)<p class="fwa-warn">{{ trans_choice('forumwright::members.fed_takeback_suspend', $elsewhere, ['count' => number_format($elsewhere)]) }}</p>@endif
                                @error('suspendReason')<p class="fwa-error">{{ $message }}</p>@enderror
                                @if ($pays['count'] > 0)
                                    <div style="margin-top: 12px; font-size: 14px">
                                        @include('forumwright::admin.pays-for', ['name' => $u->display_name, 'pays' => $pays])
                                        <label style="display: flex; gap: 10px; align-items: flex-start; margin-top: 10px; font-weight: 400"><input type="checkbox" wire:model="endPayments" style="width: 18px; height: 18px; margin-top: 2px; flex: none"><span><b>End these memberships now</b><span class="fwa-muted" style="display: block">{{ \Forumwright\Admin\Resources\Members\MembersResource::ENDING }}</span></span></label>
                                        <p class="fwa-muted" style="margin-top: 10px">{{ \Forumwright\Admin\Resources\Members\MembersResource::NOT_ENDING }}</p>
                                    </div>
                                @endif
                                <div style="margin-top: 8px"><x-filament::button type="submit" size="sm" color="danger">Suspend</x-filament::button></div>
                            </form>
                        @endif
                        <div style="border-top: 1px solid var(--fwa-line); margin-top: 14px; padding-top: 12px">
                            <x-filament::button size="sm" color="danger" outlined wire:click="deleteMember" data-fw-confirm-danger data-fw-confirm="Delete {{ $u->display_name }}? {{ \Forumwright\Members\Anonymizer::STAFF_WARNING }}" data-fw-confirm-ok="Delete">Delete member</x-filament::button>
                        </div>
                    </section>
                @else
                    <p class="fwa-muted">You can see this member, but only act on members below your own role.</p>
                @endif
            </aside>
        </div>
    </div>
</x-filament-panels::page>
