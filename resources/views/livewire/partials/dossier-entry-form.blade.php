{{-- The add/edit form for one dossier entry ($formKind: work, education, certificate, language or link). --}}
@php
    $k = $formKind;
    $months = collect(range(1, 12))->mapWithKeys(fn (int $n) => [sprintf('%02d', $n) => now()->startOfYear()->addMonths($n - 1)->isoFormat('MMMM')]);
@endphp
<form wire:submit="saveEntry" class="mt-3 rounded-2xl bg-fw-bg p-4" novalidate>
    @if ($k === 'link')
        <label for="f-url" class="fw-label !mt-0">{{ __('forumwright::dossier.link_url') }}</label>
        <input id="f-url" type="url" wire:model="form.url" class="fw-input" maxlength="500" placeholder="https://" required>
        @error('form.url') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
        <div class="grid gap-x-4 sm:grid-cols-2">
            <div class="min-w-0">
                <label for="f-title" class="fw-label">{{ __('forumwright::dossier.link_label') }}</label>
                <input id="f-title" type="text" wire:model="form.title" class="fw-input" maxlength="60">
            </div>
            <div class="min-w-0">
                <label for="f-vis" class="fw-label">{{ __('forumwright::dossier.visibility') }}</label>
                <select id="f-vis" wire:model="form.visibility" class="fw-input">
                    @foreach (\Forumwright\Profiles\Dossiers::VISIBILITY as $v)<option value="{{ $v }}">{{ __('forumwright::dossier.vis_'.$v) }}</option>@endforeach
                </select>
            </div>
        </div>
    @elseif ($k === 'language')
        <div class="grid gap-x-4 sm:grid-cols-2">
            <div class="min-w-0">
                <label for="f-title" class="fw-label !mt-0">{{ __('forumwright::dossier.language') }}</label>
                <input id="f-title" type="text" wire:model="form.title" class="fw-input" maxlength="60" required>
                @error('form.title') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
            </div>
            <div class="min-w-0">
                <label for="f-cefr" class="fw-label sm:!mt-0">{{ __('forumwright::dossier.cefr_level') }}</label>
                <select id="f-cefr" wire:model="form.cefr" class="fw-input">
                    @foreach (\Forumwright\Profiles\Dossiers::CEFR as $c)<option value="{{ $c }}">{{ __('forumwright::dossier.cefr.'.$c) }}</option>@endforeach
                </select>
            </div>
        </div>
    @else
        <label for="f-title" class="fw-label !mt-0">{{ __($k === 'education' ? 'forumwright::dossier.school_title' : ($k === 'certificate' ? 'forumwright::dossier.cert_title' : 'forumwright::dossier.job_title')) }}</label>
        <input id="f-title" type="text" wire:model="form.title" class="fw-input" maxlength="120" required>
        @error('form.title') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
        <div class="grid gap-x-4 sm:grid-cols-2">
            <div class="min-w-0">
                <label for="f-org" class="fw-label">{{ __($k === 'education' ? 'forumwright::dossier.school_name' : ($k === 'certificate' ? 'forumwright::dossier.issuer' : 'forumwright::dossier.company')) }}</label>
                <input id="f-org" type="text" wire:model="form.org" class="fw-input" maxlength="120">
            </div>
            @if ($k !== 'certificate')
                <div class="min-w-0">
                    <label for="f-loc" class="fw-label">{{ __('forumwright::dossier.location') }}</label>
                    <input id="f-loc" type="text" wire:model="form.location" class="fw-input" maxlength="80">
                </div>
            @endif
            <div class="min-w-0">
                <fieldset class="mt-4">
                    <legend class="fw-label !mt-0">{{ __($k === 'certificate' ? 'forumwright::dossier.issued' : 'forumwright::dossier.started') }}</legend>
                    <div class="flex gap-2">
                        <select wire:model="form.starts_month" class="fw-input min-w-0 flex-[3]" aria-label="{{ __('forumwright::dossier.month') }}">
                            <option value="">{{ __('forumwright::dossier.year_only') }}</option>
                            @foreach ($months as $n => $month)<option value="{{ $n }}">{{ $month }}</option>@endforeach
                        </select>
                        <input type="text" inputmode="numeric" maxlength="4" placeholder="{{ __('forumwright::dossier.year') }}" wire:model="form.starts_year" class="fw-input min-w-0 flex-[2]" aria-label="{{ __('forumwright::dossier.year') }}">
                    </div>
                </fieldset>
                @error('form.starts_year') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
            </div>
            @if ($k !== 'certificate')
                <div class="min-w-0">
                <fieldset class="mt-4">
                    <legend class="fw-label !mt-0">{{ __('forumwright::dossier.ended') }}</legend>
                    <div class="flex gap-2">
                        <select wire:model="form.ends_month" class="fw-input min-w-0 flex-[3]" aria-label="{{ __('forumwright::dossier.month') }}" @disabled(! empty($form['current']))>
                            <option value="">{{ __('forumwright::dossier.year_only') }}</option>
                            @foreach ($months as $n => $month)<option value="{{ $n }}">{{ $month }}</option>@endforeach
                        </select>
                        <input type="text" inputmode="numeric" maxlength="4" placeholder="{{ __('forumwright::dossier.year') }}" wire:model="form.ends_year" class="fw-input min-w-0 flex-[2]" aria-label="{{ __('forumwright::dossier.year') }}" @disabled(! empty($form['current']))>
                    </div>
                </fieldset>
                    <label class="mt-2 inline-flex items-center gap-2 text-sm text-fw-text"><input type="checkbox" wire:model.live="form.current"> {{ __('forumwright::dossier.current') }}</label>
                    @error('form.ends_year') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>
        @if ($k === 'certificate')
            <label for="f-url" class="fw-label">{{ __('forumwright::dossier.verify_url') }}</label>
            <input id="f-url" type="url" wire:model="form.url" class="fw-input" maxlength="500" placeholder="https://">
            @error('form.url') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
            <label for="f-pic" class="fw-label">{{ __('forumwright::dossier.picture') }}</label>
            <input id="f-pic" type="file" wire:model="picture" data-fw-smaller="4096" accept="image/jpeg,image/png,image/gif,image/webp" class="block text-sm">
            @error('picture') <p class="fw-error" role="alert">{{ $message }}</p> @enderror
        @else
            <label for="f-desc" class="fw-label">{{ __('forumwright::dossier.description') }}</label>
            <textarea id="f-desc" wire:model="form.description" class="fw-input" rows="4" maxlength="{{ \Forumwright\Profiles\EntryRules::DESCRIPTION }}"></textarea>
        @endif
    @endif
    <div class="mt-4 flex items-center gap-2">
        <button type="submit" class="fw-btn fw-btn-primary">{{ __('forumwright::dossier.save') }}</button>
        <button type="button" wire:click="cancel" class="fw-btn fw-btn-quiet">{{ __('forumwright::dossier.cancel') }}</button>
    </div>
</form>
