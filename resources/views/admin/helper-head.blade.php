<header class="fwh-head">
    <h1 class="fi-header-heading">AI helper</h1>
    <span class="fwh-onoff"><b id="fwh-on" aria-hidden="true">{{ $on ? 'On' : 'Off' }}</b><button type="button" class="fwh-sw" role="switch" aria-label="AI helper on" aria-checked="{{ $on ? 'true' : 'false' }}" wire:click="turn({{ $on ? 'false' : 'true' }})"></button></span>
</header>
