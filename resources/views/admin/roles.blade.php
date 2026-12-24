<x-filament-panels::page>
    <div class="fwa">
        <x-forumwright::admin.hero :hero="new \Forumwright\Admin\Hero('people', 'key', 'Who can do what', 'A member gets every Allow from all their roles. A Never always wins.', rings: [['v' => count($list), 't' => count($list) === 1 ? 'role' : 'roles']])">
            <button type="button" class="fh-do" wire:click="startCreate">New role</button>
        </x-forumwright::admin.hero>

        <div class="fwa-cols">
            <aside class="fwa-side fwa-card" style="padding: 8px" aria-label="Roles">
                @foreach ($list as $i => $row)
                    @php $r = $row['role']; @endphp
                    <div style="display: flex; align-items: center; gap: 4px">
                        <button type="button" class="fwa-role" wire:click="select({{ $r->id }})" aria-current="{{ ! $creating && $role?->id === $r->id ? 'true' : 'false' }}">
                            <span style="display: flex; align-items: center; gap: 10px; min-width: 0">
                                <span class="fwa-dot" style="background: {{ $r->color }}"></span>
                                <span style="min-width: 0"><span class="fwa-name">{{ $r->name }}</span><span class="fwa-muted">{{ $r->howGiven() }}</span></span>
                            </span>
                            <span class="fwa-muted" style="font-weight: 700">{{ $row['count'] }}</span>
                        </button>
                        <span class="fwa-move">
                            <button type="button" class="fwa-icon" wire:click="move({{ $r->id }}, -1)" aria-label="Move {{ $r->name }} up" @disabled(! $row['editable'] || $i === 0 || $r->grants_all)><x-filament::icon icon="heroicon-m-chevron-up" class="h-4 w-4" style="width: 16px; height: 16px" /></button>
                            <button type="button" class="fwa-icon" wire:click="move({{ $r->id }}, 1)" aria-label="Move {{ $r->name }} down" @disabled(! $row['editable'] || $loop->last || $r->grants_all)><x-filament::icon icon="heroicon-m-chevron-down" class="h-4 w-4" style="width: 16px; height: 16px" /></button>
                        </span>
                    </div>
                @endforeach
            </aside>

            <section class="fwa-main">
                <form wire:submit="save" class="fwa-card fwa-pad">
                    <div class="fwa-head">
                        <span class="fwa-swatch" style="background: {{ $form['color'] }}"></span>
                        <div style="flex: 1 1 240px; min-width: 0">
                            <h2 style="margin: 0; font-size: 22px; font-weight: 800">{{ $creating ? 'New role' : ($role?->name ?? '') }}</h2>
                            <p class="fwa-muted" style="margin: 2px 0 0">{{ $creating ? 'It starts with nothing allowed, just above the automatic roles.' : $role?->howGiven() }}</p>
                        </div>
                        @if (! $creating && $role && ! $role->isCore() && $deletable)
                            <x-filament::button color="danger" outlined wire:click="delete" data-fw-confirm-danger data-fw-confirm="Delete the {{ $role->name }} role? Members keep their other roles." data-fw-confirm-ok="Delete role">Delete role</x-filament::button>
                        @endif
                    </div>
                    <div class="fwa-grid" style="margin-top: 14px">
                        <div class="fwa-field"><label for="role-name">Name</label><input id="role-name" type="text" wire:model="form.name" maxlength="60" @disabled(! $creating && ! $editable && ! $role?->grants_all)>@error('form.name')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                        <div class="fwa-field"><label for="role-color">Color</label><input id="role-color" type="color" wire:model.live="form.color">@error('form.color')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                        <div class="fwa-field" style="grid-column: 1 / -1"><label for="role-desc">What it's for</label><input id="role-desc" type="text" wire:model="form.description" maxlength="255"></div>
                        @if (! $creating && $role?->auto === \Forumwright\Models\Role::AUTO_TRUST)
                            <div class="fwa-field"><label for="tmin">From trust level</label><select id="tmin" wire:model="form.trust_min" @disabled(! $rangeable)>@for ($l = 0; $l <= 4; $l++)<option value="{{ $l }}">{{ $l }}</option>@endfor</select></div>
                            <div class="fwa-field"><label for="tmax">Up to trust level</label><select id="tmax" wire:model="form.trust_max" @disabled(! $rangeable)><option value="">No limit</option>@for ($l = 0; $l <= 4; $l++)<option value="{{ $l }}">{{ $l }}</option>@endfor</select>@error('form.trust_max')<p class="fwa-error">{{ $message }}</p>@enderror</div>
                        @endif
                        <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 14px"><input type="checkbox" wire:model="form.show_on_profile" style="width: 18px; height: 18px"> Show on members' profiles</label>
                    </div>
                    <div style="margin-top: 14px; display: flex; gap: 8px">
                        <x-filament::button type="submit">{{ $creating ? 'Create role' : 'Save' }}</x-filament::button>
                        @if ($creating)<x-filament::button color="gray" wire:click="select({{ (int) $list->first()['role']->id }})">Cancel</x-filament::button>@endif
                    </div>
                </form>

                @if (! $creating && $role)
                    <div class="fwa-plain" aria-live="polite">
                        <p class="fwa-k">In plain words</p>
                        <p>{{ $summary }}</p>
                    </div>

                    @foreach ($sections as $section => $permissions)
                        <div class="fwa-card">
                            <h3 class="fwa-sec">{{ $section }}</h3>
                            @foreach ($permissions as $p)
                                <div class="fwa-row">
                                    <div class="fwa-row-text">
                                        <p class="fwa-label">{{ $p['label'] }}</p>
                                        <p class="fwa-muted">{{ $p['help'] }}@if ($p['owner'] !== 'core') · from {{ $p['owner'] }}@endif</p>
                                        @if ($editable && ! $p['mine'])<p class="fwa-muted">{{ __('forumwright::access.ask_someone') }}</p>@endif
                                    </div>
                                    <div class="fwa-seg" role="group" aria-label="{{ $p['label'] }}">
                                        <button type="button" class="is-allow" aria-pressed="{{ $p['state'] === 'allow' ? 'true' : 'false' }}" wire:click="setPermission('{{ $p['key'] }}', 'allow')" @disabled(! $editable || ! $p['mine'])>Allow</button>
                                        <button type="button" class="is-unset" aria-pressed="{{ $p['state'] === 'unset' ? 'true' : 'false' }}" wire:click="setPermission('{{ $p['key'] }}', 'unset')" @if ($p['key'] === 'forum.view' && $elsewhere > 0) data-fw-confirm-danger data-fw-confirm="{{ trans_choice('forumwright::members.fed_takeback_place', $elsewhere, ['count' => number_format($elsewhere)]) }}" data-fw-confirm-ok="Stop guests seeing the forum" @endif @disabled(! $editable || (! $p['mine'] && $p['state'] === 'never'))>Not set</button>
                                        <button type="button" class="is-never" aria-pressed="{{ $p['state'] === 'never' ? 'true' : 'false' }}" wire:click="setPermission('{{ $p['key'] }}', 'never')" @if ($p['key'] === 'forum.view' && $elsewhere > 0) data-fw-confirm-danger data-fw-confirm="{{ trans_choice('forumwright::members.fed_takeback_place', $elsewhere, ['count' => number_format($elsewhere)]) }}" data-fw-confirm-ok="Stop guests seeing the forum" @endif @disabled(! $editable)>Never</button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach

                    <div class="fwa-card fwa-pad">
                        <h3 class="fwa-h">Only in some places</h3>
                        <p class="fwa-muted" style="margin: 4px 0 0">Change what this role can do inside one group (Allow here or Block here) without touching the rest of the site. This appears here as soon as groups exist.</p>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
