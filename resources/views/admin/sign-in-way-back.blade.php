{{-- Below the admin's sign-in form: the ways back in are on the community's own pages. --}}
@if ($own)
    <div style="font-size:.875rem;line-height:1.5;padding:.875rem 1rem;border-radius:.5rem;border:1px solid color-mix(in srgb, currentColor 18%, transparent);overflow-wrap:anywhere">
        <p>{{ __('forumwright::auth.no_codes_owner', ['file' => \Forumwright\Access\ResetSecondStep::FILE]) }}</p>
        <p style="margin-block-start:.5rem">{{ __('forumwright::auth.file_only_there') }}</p>
        <p style="margin-block-end:-.6rem"><x-filament::link :href="$signIn" style="min-block-size:44px">{{ __('forumwright::auth.to_own_sign_in') }}</x-filament::link></p>
    </div>
@else
    <p style="text-align:center;margin-block:-.6rem"><x-filament::link :href="$forgot" color="gray" style="min-block-size:44px">{{ __('forumwright::auth.forgot') }}</x-filament::link></p>
@endif
