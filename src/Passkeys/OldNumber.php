<?php

namespace Forumwright\Passkeys;

use RuntimeException;
use Webauthn\Counter\CounterChecker;
use Webauthn\CredentialRecord;

/**
 * Some devices count how often a passkey was used. A number that doesn't go up can mean a copy exists. Passkeys that are kept
 * in sync between devices (iCloud, Google, a password manager) are copies by design, and most say 0 every time: not checked.
 */
final class OldNumber extends RuntimeException implements CounterChecker
{
    public function check(CredentialRecord $credentialRecord, int $currentCounter): void
    {
        if ($credentialRecord->backupEligible !== true && $currentCounter <= $credentialRecord->counter) {
            throw $this;
        }
    }
}
