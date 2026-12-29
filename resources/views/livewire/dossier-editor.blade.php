@php
    $vis = fn (string $section) => '<label class="inline-flex items-center gap-2 text-sm text-fw-muted"><span>'.e(__('forumwright::dossier.visibility')).'</span><select wire:model="visibility.'.$section.'" wire:change="saveAbout" class="fw-input !w-auto !py-1.5 text-sm">'
        .collect(\Forumwright\Profiles\Dossiers::VISIBILITY)->map(fn ($v) => '<option value="'.$v.'">'.e(__('forumwright::dossier.vis_'.$v)).'</option>')->join('')
        .'</select></label>';
    $dates = \Forumwright\Profiles\Dossiers::dates(...);
    $card = 'fw-card p-5 sm:p-6';
    $row = 'flex min-w-0 flex-wrap items-center gap-3 border-t border-fw-line py-3 first:border-t-0';
    $tools = fn (int $id, string $move = 'move') => '<span class="ms-auto flex shrink-0 gap-1">'
        .'<button type="button" wire:click="'.$move.'('.$id.', -1)" class="fw-btn fw-btn-quiet !px-2" aria-label="'.e(__('forumwright::dossier.move_up')).'">↑</button>'
        .'<button type="button" wire:click="'.$move.'('.$id.', 1)" class="fw-btn fw-btn-quiet !px-2" aria-label="'.e(__('forumwright::dossier.move_down')).'">↓</button></span>';
@endphp
<div class="mx-auto max-w-3xl">
    @include('forumwright::settings.nav')
<div class="grid gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-fw-text">{{ $isSelf ? __('forumwright::dossier.editor_title') : $owner->display_name.' · '.__('forumwright::dossier.title') }}</h1>
            <p class="mt-1 text-fw-muted">{{ __('forumwright::dossier.editor_help') }}</p>
        </div>
        <a href="{{ route('forumwright.profile', $owner->handle) }}" class="fw-btn fw-btn-ghost">{{ __('forumwright::dossier.back_to_profile') }}</a>
    </div>

    @if ($readsResumes || $makesResumes)
        @assets @vite('resources/css/resume.css') @endassets
        <div class="fw-rs-doors">
            @if ($readsResumes)
                <section class="fw-rs-door" aria-labelledby="d-resume">
                    <span class="fw-rs-kinds" aria-hidden="true"><i>PDF</i><i>Word</i><i>in</i></span>
                    <h2 id="d-resume">{{ __('forumwright::resume.door') }}</h2>
                    <p>{{ __('forumwright::resume.door_help') }}</p>
                    <a href="{{ route('forumwright.settings.resume') }}" class="fw-btn">@include('forumwright::partials.resume-icon', ['name' => 'up', 'size' => 20]){{ __('forumwright::resume.read_mine') }}</a>
                    <small>@include('forumwright::partials.resume-icon', ['name' => 'lock', 'size' => 17]){{ __('forumwright::resume.stays') }}</small>
                </section>
            @endif
            @if ($makesResumes)
                <section class="fw-rs-door is-make" aria-labelledby="d-make">
                    <span class="fw-rs-sheets" aria-hidden="true"><i></i><i><b></b><s></s><u></u><s></s><s></s><u></u><s></s><s></s></i></span>
                    <h2 id="d-make">{{ __('forumwright::resume.door_make') }}</h2>
                    <p>{{ __('forumwright::resume.door_make_help') }}</p>
                    <a href="{{ route('forumwright.settings.resume.make') }}" class="fw-btn">@include('forumwright::partials.resume-icon', ['name' => 'file', 'size' => 20]){{ __('forumwright::resume.make_mine') }}</a>
                    <small>@include('forumwright::partials.resume-icon', ['name' => $earned ? 'certificate' : 'lock', 'size' => 17]){{ __($earned ? 'forumwright::resume.door_make_earned' : 'forumwright::resume.door_make_safe') }}</small>
                </section>
            @endif
        </div>
    @endif

    {{-- About: headline, current role, open to. --}}
    <section class="{{ $card }}" aria-labelledby="d-about">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="d-about" class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.about') }}</h2>{!! $vis('about') !!}</div>
        <form wire:submit="saveAbout" novalidate>
            <label for="d-headline" class="fw-label">{{ __('forumwright::dossier.headline') }}</label>
            <input id="d-headline" type="text" wire:model="headline" class="fw-input" maxlength="120">
            <p class="fw-help">{{ __('forumwright::dossier.headline_help') }}</p>
            @error('headline') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
            <label for="d-role" class="fw-label">{{ __('forumwright::dossier.current_role') }}</label>
            <input id="d-role" type="text" wire:model="current_role" class="fw-input" maxlength="120">
            <p class="fw-help">{{ __('forumwright::dossier.current_role_help') }}</p>
            <fieldset class="mt-4">
                <div class="flex flex-wrap items-center justify-between gap-2"><legend class="font-semibold text-fw-text">{{ __('forumwright::dossier.open_to') }}</legend>{!! $vis('open_to') !!}</div>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($openOptions as $key => $label)
                        <label class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-fw-line px-3 py-1.5 text-sm font-semibold text-fw-text has-[:checked]:border-[#16a34a] has-[:checked]:bg-[color-mix(in_srgb,#16a34a_12%,transparent)]">
                            <input type="checkbox" wire:model="open_to" value="{{ $key }}" class="accent-[#16a34a]"> {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <div class="mt-5 flex items-center gap-3">
                <button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::dossier.save') }}</button>
                @if ($saved === 'about')<span class="text-sm font-semibold text-fw-ok" role="status">{{ __('forumwright::dossier.saved') }}</span>@endif
            </div>
        </form>
    </section>

    {{-- Experience and education. --}}
    @foreach (['work' => $work, 'education' => $education] as $kind => $items)
        <section class="{{ $card }}" aria-labelledby="d-{{ $kind }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="d-{{ $kind }}" class="text-lg font-bold text-fw-text">{{ __($kind === 'work' ? 'forumwright::dossier.experience' : 'forumwright::dossier.education') }}</h2>
                @if ($kind === 'work'){!! $vis('timeline') !!}@endif
            </div>
            <ul class="mt-2">
                @foreach ($items as $e)
                    <li class="{{ $row }}">
                        <div class="min-w-0">
                            <p class="font-bold text-fw-text">{{ $e->title }}@if ($e->org) <span class="font-normal text-fw-muted">· {{ $e->org }}</span>@endif</p>
                            @if ($dates($e) !== '')<p class="text-sm text-fw-muted">{{ $dates($e) }}</p>@endif
                        </div>
                        <span class="ms-auto flex shrink-0 gap-1">
                            <button type="button" wire:click="edit({{ $e->id }})" class="fw-btn fw-btn-quiet">{{ __('forumwright::dossier.edit_item') }}</button>
                            <button type="button" wire:click="removeEntry({{ $e->id }})" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::dossier.remove_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::dossier.remove') }}" class="fw-btn fw-btn-quiet">{{ __('forumwright::dossier.remove') }}</button>
                        </span>
                    </li>
                @endforeach
            </ul>
            @if ($formKind === $kind)
                @include('forumwright::livewire.partials.dossier-entry-form')
            @else
                <button type="button" wire:click="startAdd('{{ $kind }}')" class="fw-btn fw-btn-ghost mt-3">+ {{ __('forumwright::dossier.add') }}</button>
            @endif
            @if ($saved === $kind)<p class="mt-2 text-sm font-semibold text-fw-ok" role="status">{{ __('forumwright::dossier.saved') }}</p>@endif
        </section>
    @endforeach

    {{-- Skills. --}}
    <section class="{{ $card }}" aria-labelledby="d-skills">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="d-skills" class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.skills') }}</h2>{!! $vis('skills') !!}</div>
        @php $long = count($skills) > 13; @endphp
        <div @if ($long) x-data="{ all: false }" x-effect="if ($wire.saved === 'skills') all = true" @endif wire:key="skills-{{ $long ? 'long' : 'short' }}">
        <ul class="mt-2">
            @foreach ($skills as $s)
                <li class="{{ $row }}" wire:key="skill-{{ $s->id }}" @if ($long && $loop->index >= 10) x-show="all" x-cloak @endif>
                    <div class="min-w-0 flex-[1_1_12rem]">
                        <p class="font-bold text-fw-text">{{ $s->name }}@if ($s->category) <span class="font-normal text-fw-muted">· {{ $s->category }}</span>@endif</p>
                        @if ($s->level !== null)
                            <input type="range" min="0" max="100" step="5" value="{{ $s->level }}" wire:change="setLevel({{ $s->id }}, $event.target.value)" aria-label="{{ __('forumwright::dossier.level') }}: {{ $s->name }}" class="mt-1 w-full max-w-xs accent-[var(--fw-accent)]">
                            <button type="button" wire:click="setLevel({{ $s->id }}, null)" class="flex min-h-11 items-center text-sm font-semibold text-fw-accent">{{ __('forumwright::dossier.level_remove') }}</button>
                        @else
                            <button type="button" wire:click="setLevel({{ $s->id }}, 50)" class="flex min-h-11 items-center text-sm font-semibold text-fw-accent">+ {{ __('forumwright::dossier.level_add') }}</button>
                        @endif
                    </div>
                    <span class="w-10 text-end text-sm font-semibold text-fw-muted">{{ $s->level }}</span>
                    {!! $tools($s->id, 'moveSkill') !!}
                    <button type="button" wire:click="removeSkill({{ $s->id }})" class="fw-btn fw-btn-quiet">{{ __('forumwright::dossier.remove') }}</button>
                </li>
            @endforeach
        </ul>
        @if ($long)<button type="button" x-on:click="all = ! all" x-bind:aria-expanded="all" class="flex min-h-11 items-center text-sm font-semibold text-fw-accent"><span x-show="! all">{{ __('forumwright::dossier.skills_all', ['count' => count($skills)]) }}</span><span x-show="all" x-cloak>{{ __('forumwright::dossier.skills_fewer') }}</span></button>@endif
        </div>
        <form wire:submit="addSkill" class="mt-3 grid gap-x-4 rounded-2xl bg-fw-bg p-4 sm:grid-cols-2" novalidate>
            <div class="min-w-0">
                <label for="d-skill" class="fw-label !mt-0">{{ __('forumwright::dossier.skill_pick') }}</label>
                <select id="d-skill" wire:model="skillPick" class="fw-input">
                    <option value="">—</option>
                    @foreach ($catalogue as $grp)
                        <optgroup label="{{ $grp['category'] }}">@foreach ($grp['skills'] as $sk)<option value="{{ $grp['category'].'|'.$sk }}">{{ $sk }}</option>@endforeach</optgroup>
                    @endforeach
                </select>
                @error('skillPick') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
            </div>
            @if ($customSkills)
                <div class="min-w-0">
                    <label for="d-skill-own" class="fw-label sm:!mt-0">{{ __('forumwright::dossier.skill_custom') }}</label>
                    <input id="d-skill-own" type="text" wire:model="skillCustom" class="fw-input" maxlength="60">
                </div>
                <div class="min-w-0">
                    <label for="d-skill-cat" class="fw-label">{{ __('forumwright::dossier.category') }}</label>
                    <input id="d-skill-cat" type="text" wire:model="skillCategory" class="fw-input" maxlength="60" list="d-cats">
                    <datalist id="d-cats">@foreach ($catalogue as $grp)<option value="{{ $grp['category'] }}">@endforeach</datalist>
                </div>
            @endif
            <div class="min-w-0">
                <label class="fw-label flex items-center gap-2"><input type="checkbox" wire:model.live="skillSays" class="accent-[var(--fw-accent)]"> {{ __('forumwright::dossier.level_say') }}</label>
                @if ($skillSays)<label for="d-level" class="text-sm text-fw-muted">{{ __('forumwright::dossier.level') }}: <span x-data x-text="$wire.skillLevel">{{ $skillLevel }}</span></label>
                <input id="d-level" type="range" min="0" max="100" step="5" wire:model.live="skillLevel" class="mt-1 w-full accent-[var(--fw-accent)]">@endif
            </div>
            <div class="mt-4 flex items-center gap-3 sm:col-span-2">
                <button type="submit" class="fw-btn fw-btn-primary">+ {{ __('forumwright::dossier.add') }}</button>
                @if ($saved === 'skills')<span class="text-sm font-semibold text-fw-ok" role="status">{{ __('forumwright::dossier.saved') }}</span>@endif
            </div>
        </form>
    </section>

    {{-- Languages, certificates, links. --}}
    @foreach (['language' => [$languages, 'languages', 'languages'], 'certificate' => [$certificates, 'certificates', 'certificates'], 'link' => [$links, 'links', 'links']] as $kind => [$items, $section, $titleKey])
        <section class="{{ $card }}" aria-labelledby="d-{{ $kind }}">
            <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="d-{{ $kind }}" class="text-lg font-bold text-fw-text">{{ __('forumwright::dossier.'.$titleKey) }}</h2>{!! $vis($section) !!}</div>
            <ul class="mt-2">
                @foreach ($items as $e)
                    <li class="{{ $row }}" wire:key="e-{{ $e->id }}">
                        <div class="min-w-0">
                            <p class="break-words font-bold text-fw-text">{{ $kind === 'link' ? ($e->title !== '' ? $e->title : preg_replace('~^https?://(www\.)?~', '', rtrim((string) $e->url, '/'))) : $e->title }}</p>
                            <p class="break-all text-sm text-fw-muted">
                                @if ($kind === 'language'){{ __('forumwright::dossier.cefr.'.$e->cefr) }}
                                @elseif ($kind === 'certificate'){{ $e->org }}@if ($e->org && $e->starts_on) · @endif{{ $dates($e) }}
                                @else{{ $e->url }} · {{ __('forumwright::dossier.vis_'.($e->visibility ?: 'everyone')) }}@endif
                            </p>
                        </div>
                        {!! $tools($e->id) !!}
                        <button type="button" wire:click="edit({{ $e->id }})" class="fw-btn fw-btn-quiet">{{ __('forumwright::dossier.edit_item') }}</button>
                        <button type="button" wire:click="removeEntry({{ $e->id }})" data-fw-confirm-danger data-fw-confirm="{{ __('forumwright::dossier.remove_confirm') }}" data-fw-confirm-ok="{{ __('forumwright::dossier.remove') }}" class="fw-btn fw-btn-quiet">{{ __('forumwright::dossier.remove') }}</button>
                    </li>
                @endforeach
            </ul>
            @if ($formKind === $kind)
                @include('forumwright::livewire.partials.dossier-entry-form')
            @else
                <button type="button" wire:click="startAdd('{{ $kind }}')" class="fw-btn fw-btn-ghost mt-3">+ {{ __('forumwright::dossier.add') }}</button>
            @endif
            @if ($saved === $kind)<p class="mt-2 text-sm font-semibold text-fw-ok" role="status">{{ __('forumwright::dossier.saved') }}</p>@endif
        </section>
    @endforeach
</div>
</div>
