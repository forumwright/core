{{-- Something to copy, with its button. --}}
@isset ($class)
<div class="{{ $class }}" x-data="{ done: false }"><span dir="ltr">{{ $value }}</span>
@else
<div x-data="{ done: false }"><code dir="ltr">{{ $value }}</code>
@endisset
<button type="button" class="fwa-mail-btn is-line is-small" x-on:click="navigator.clipboard?.writeText(@js($value)).then(() => { done = true; setTimeout(() => done = false, 1800) })"><span x-show="! done">Copy</span><span x-show="done" x-cloak role="status">Copied</span></button></div>
