{{-- The admin's second step with a passkey: the answer goes into the form, and the form goes off. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="fw-admin-passkey" x-data x-on:passkey-ask="$wire.askPasskey().then($event.detail.done)" x-on:passkey-ready="$wire.set(@js($getStatePath()), $event.detail, false); $wire.authenticate()">
        @include('forumwright::admin.passkey-styles')
        @include('forumwright::partials.passkey', ['label' => __('forumwright::passkeys.use'), 'class' => 'fw-admin-passkey-btn is-first', 'data' => []])
    </div>
</x-dynamic-component>
