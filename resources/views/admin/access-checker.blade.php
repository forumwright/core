<x-filament-panels::page>
    <div class="fwa" style="display: flex; flex-direction: column; gap: 16px; max-width: 1100px">
        <x-forumwright::admin.hero :hero="new \Forumwright\Admin\Hero('people', 'magnifying-glass', 'Find the rule that says no', 'Pick a member and an action. You get the answer, and every rule behind it.')" />

        <div class="fwa-card fwa-pad fwa-grid">
            <div class="fwa-field" style="position: relative">
                <label for="who">Member</label>
                @if ($member)
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 40px">
                        <span style="min-width: 0"><strong style="display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap">{{ $member->display_name }}</strong><span class="fwa-muted"><bdi dir="ltr">{{ '@'.$member->handle }}</bdi></span></span>
                        <x-filament::link tag="button" wire:click="clearMember" size="sm">Change</x-filament::link>
                    </div>
                @else
                    <input id="who" type="search" wire:model.live.debounce.250ms="search" placeholder="Start typing a name, @handle or email" autocomplete="off">
                    @if (count($results))
                        <ul class="fwa-card fwa-list" style="position: absolute; inset-inline: 0; z-index: 20; margin-top: 4px; box-shadow: 0 12px 30px rgba(15,26,46,.18)">
                            @foreach ($results as $r)
                                <li><button type="button" class="fwa-role" style="min-height: 44px" wire:click="pick({{ $r->id }})"><span><strong>{{ $r->display_name }}</strong> <span class="fwa-muted"><bdi dir="ltr">{{ '@'.$r->handle }}</bdi></span></span></button></li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($search)) >= 2)
                        <p class="fwa-muted" style="margin: 6px 0 0">No member starts with that.</p>
                    @endif
                @endif
            </div>
            <div class="fwa-field">
                <label for="what">Can they…</label>
                <select id="what" wire:model.live="permission">
                    @foreach ($options as $section => $perms)
                        <optgroup label="{{ $section }}">
                            @foreach ($perms as $key => $text)<option value="{{ $key }}">{{ $text }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="fwa-field">
                <label for="where">Where</label>
                <select id="where" wire:model.live="where">
                    <option value="">Everywhere</option>
                    @if ($groups->isNotEmpty())<optgroup label="Groups">@foreach ($groups as $id => $name)<option value="group:{{ $id }}">{{ $name }}</option>@endforeach</optgroup>@endif
                    @if ($tagList->isNotEmpty())<optgroup label="Tags">@foreach ($tagList as $id => $name)<option value="tag:{{ $id }}">{{ $name }}</option>@endforeach</optgroup>@endif
                </select>
            </div>
        </div>

        @if ($member && $decision)
            <section class="fwa-card {{ $decision->allowed ? 'fwa-yes' : 'fwa-no' }}" style="overflow: hidden">
                <div class="fwa-verdict" style="background: {{ $decision->allowed ? 'color-mix(in oklab, #16a34a 9%, transparent)' : 'color-mix(in oklab, #b42318 8%, transparent)' }}">
                    <span class="fwa-mark" aria-hidden="true">
                        @if ($decision->allowed)
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                        @else
                            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                        @endif
                    </span>
                    <div style="flex: 1 1 320px; min-width: 0">
                        <h2>{{ $decision->allowed ? 'Yes' : 'No' }}, {{ $member->display_name }} {{ $decision->allowed ? 'can' : 'can’t' }} {{ mb_strtolower($label) }}</h2>
                        <p style="margin: 4px 0 0">{{ $decision->reason }}</p>
                    </div>
                </div>
                <ol class="fwa-list">
                    @forelse ($decision->steps as $step)
                        <li class="fwa-step {{ $step['decides'] ? 'is-decider'.($decision->allowed ? ' is-yes' : '') : '' }}">
                            <span class="fwa-dot" style="background: {{ $step['color'] }}"></span>
                            <span style="flex: 1 1 280px; min-width: 0"><strong>{{ $step['role'] }}</strong> <span class="fwa-muted">· {{ $step['where'] }}</span></span>
                            <span class="fwa-out {{ $step['decides'] ? 'is-decides' : 'is-'.$step['effect'] }}">{{ $step['outcome'] }}{{ $step['decides'] ? ' · decides it' : '' }}</span>
                        </li>
                    @empty
                        <li class="fwa-step"><span class="fwa-muted">They have no roles that say anything about this.</span></li>
                    @endforelse
                </ol>
            </section>
            <p class="fwa-muted">Their roles right now: {{ $roles->pluck('name')->join(', ') ?: 'none' }} · trust level {{ $member->trust_level }}{{ $member->trust_locked ? ' (locked)' : '' }}.
                <a href="{{ \Forumwright\Admin\Pages\Roles::getUrl() }}" style="color: var(--primary-600); font-weight: 600">Open roles and permissions</a></p>
        @endif
    </div>
</x-filament-panels::page>
