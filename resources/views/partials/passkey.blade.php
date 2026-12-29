{{-- The button that asks for a passkey (resources/js/passkeys.js). Hidden until the script knows that this browser can.
     $label, $class, and any of ask, send, into, options, suggest, remember, with in $data. --}}
@once @vite('resources/js/passkeys.js') @endonce
@php $words = collect(['wrong', 'late', 'stopped', 'exists', 'many', 'reload', 'no_answer'])->mapWithKeys(fn ($w) => [$w => __('forumwright::passkeys.'.$w)])->all(); @endphp
<fw-passkey hidden wire:ignore data-token="{{ csrf_token() }}" data-words="{{ json_encode($words) }}" @foreach ($data as $key => $value) data-{{ $key }}="{{ is_array($value) ? json_encode($value) : $value }}" @endforeach>
    <button type="button" class="{{ $class }}"><svg width="{{ $size ?? 20 }}" height="{{ $size ?? 20 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8.5" cy="8.5" r="4.5"/><path d="M12 12l8 8M16.5 16.5l2.5-2.5M19 19l1.8-1.8"/></svg><span>{{ $label }}</span></button>
    <p role="alert" class="fw-error" hidden></p>
</fw-passkey>
