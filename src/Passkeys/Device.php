<?php

namespace Forumwright\Passkeys;

/** What to call a new passkey until its owner renames it, and which picture it gets. A guess, used for nothing else. */
final class Device
{
    /**
     * @param  array<string>  $transports  how the browser reached the device
     * @return array{string, string} kind, name
     */
    public static function guess(?string $browser, array $transports, ?string $attachment): array
    {
        if ($attachment === 'cross-platform') { // not the device this browser runs on
            return in_array('hybrid', $transports, true) ? ['phone', __('forumwright::passkeys.device_phone')] : ['key', __('forumwright::passkeys.device_key')];
        }
        $b = (string) $browser;

        return match (true) {
            str_contains($b, 'iPhone') => ['phone', 'iPhone'],
            str_contains($b, 'iPad') => ['tablet', 'iPad'],
            str_contains($b, 'Android') => str_contains($b, 'Mobile') ? ['phone', __('forumwright::passkeys.device_android')] : ['tablet', __('forumwright::passkeys.device_tablet')],
            str_contains($b, 'Macintosh') => ['computer', 'Mac'],
            str_contains($b, 'Windows') => ['computer', __('forumwright::passkeys.device_windows')],
            str_contains($b, 'CrOS') => ['computer', 'Chromebook'],
            str_contains($b, 'Linux') => ['computer', __('forumwright::passkeys.device_linux')],
            default => ['computer', __('forumwright::passkeys.device_computer')],
        };
    }
}
