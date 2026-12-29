@once
    <style>
        fw-passkey { display: block } fw-passkey[hidden], .fw-admin-passkey:has(fw-passkey[hidden]) { display: none }
        .fw-admin-passkey-btn { display: flex; align-items: center; justify-content: center; gap: .6rem; inline-size: 100%; min-block-size: 44px; border-radius: .5rem; font-size: .875rem; font-weight: 600; cursor: pointer; border: 1px solid color-mix(in srgb, currentColor 25%, transparent) }
        .fw-admin-passkey-btn:hover { background: color-mix(in srgb, currentColor 6%, transparent) } .fw-admin-passkey-btn:disabled { opacity: .6 }
        .fw-admin-passkey-btn:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px }
        .fw-admin-passkey-btn.is-first { background: var(--primary-600); color: #fff; border-color: transparent }
        .fw-admin-passkey .fw-error { margin-block-start: .6rem; font-size: .875rem; color: var(--danger-600) } .dark .fw-admin-passkey .fw-error { color: var(--danger-400) }
    </style>
@endonce
