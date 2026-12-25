{{-- A password with an eye to look at it. $id and $model are the same word; $label, $complete ("current-password" or "new-password"); $least: how
     many characters, ticked off while typing. The eye is Alpine's, which comes with Livewire on these pages. Sending the form
     closes it first: a browser may keep what's sent from an open field like any other word, and it would stay on the screen after a mistake.
     Touching the eye leaves the cursor in the field, so a phone's keyboard stays up. --}}
<div x-data="{ seen: false, n: 0 }" x-init="$root.closest('form').addEventListener('submit', () => { seen = false; document.getElementById('{{ $id }}').type = 'password' })">
    <label for="{{ $id }}" class="fw-label">{{ $label }}</label>
    <span class="fw-eye">
        <input id="{{ $id }}" type="password" x-bind:type="seen ? 'text' : 'password'" x-on:input="n = [...$el.value].length" wire:model="{{ $id }}" class="fw-input" autocomplete="{{ $complete }}" autocapitalize="none" spellcheck="false" maxlength="1000" required @if (! empty($focus)) autofocus @endif
            @error($id) aria-invalid="true" @enderror aria-describedby="{{ $id }}-help">
        <button type="button" x-cloak x-on:mousedown.prevent x-on:click="seen = ! seen" x-bind:aria-pressed="seen" aria-label="{{ __('forumwright::auth.show_password') }}" aria-controls="{{ $id }}"><x-fw::icon name="eye" :size="21" /></button>
    </span>
    <div id="{{ $id }}-help">
        @error($id)<p class="fw-error" role="alert"><x-fw::icon name="warning" :size="17" /><span>{{ $message }}</span></p>@enderror
        @isset($least)<p class="fw-help fw-way-tick" x-bind:class="n >= {{ (int) $least }} && 'is-ok'"><x-fw::icon name="check" :size="15" />{{ __('forumwright::auth.password_help') }}</p>@endisset
    </div>
</div>
