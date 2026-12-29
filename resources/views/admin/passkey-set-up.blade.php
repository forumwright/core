<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.75rem 1rem">
    <div style="flex:1 1 14rem;min-inline-size:0;font-size:.875rem">
        <p style="font-weight:600">{{ __('forumwright::passkeys.admin_title') }}</p>
        <p style="opacity:.75">{{ __('forumwright::passkeys.admin_help') }}</p>
    </div>
    <x-filament::button tag="a" color="gray" :href="route('forumwright.settings.two-factor')">{{ __('forumwright::passkeys.admin_button') }}</x-filament::button>
</div>
