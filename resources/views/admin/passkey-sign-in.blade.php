{{-- On the admin's sign-in page, below the password. --}}
<div class="fw-admin-passkey">
    @include('forumwright::admin.passkey-styles')
    @include('forumwright::partials.passkey', ['label' => __('forumwright::passkeys.sign_in'), 'class' => 'fw-admin-passkey-btn', 'data' => ['ask' => route('forumwright.passkey.ask'), 'send' => route('forumwright.passkey.sign-in'), 'remember' => '[wire\\:model="data.remember"]', 'with' => ['admin' => true]]])
</div>
