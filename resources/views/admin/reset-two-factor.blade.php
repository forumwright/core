{{-- In the window that asks before a member's two-factor sign-in is reset. --}}
<div style="display: grid; gap: 12px; font-size: 14.5px; line-height: 1.55">
    <p style="margin: 0"><b>Make sure it’s really them who asked.</b> Someone who stole their password would write the same: “I lost my phone.” Ask them something only they know, or call them.</p>
    @if ($since)<p class="fwa-warn" style="margin: 0">Their email address was changed or confirmed on {{ $since->isoFormat('LL') }}. If they didn’t do that themselves, don’t go on.</p>@endif
    <ul style="margin: 0; padding-inline-start: 20px; list-style: disc; display: grid; gap: 4px">
        <li>Their app, passkeys and recovery codes stop working.</li>
        <li>Their password stops working too, and every device is signed out.</li>
        <li>We email a link for a new password to <bdi dir="ltr" style="overflow-wrap: anywhere"><b>{{ $email }}</b></bdi>.</li>
    </ul>
</div>
