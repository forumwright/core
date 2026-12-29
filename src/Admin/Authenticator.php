<?php

namespace Forumwright\Admin;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Forumwright\Access\AuditLog;
use Forumwright\Access\TwoFactor;
use Forumwright\Models\User;
use SensitiveParameter;

/** Two-factor sign-in as the admin sets it up on its own page. The log hears of it, as it does from a member's settings. */
final class Authenticator extends AppAuthentication
{
    private bool $new = false;

    public function saveSecret(HasAppAuthentication $user, #[SensitiveParameter] ?string $secret): void
    {
        parent::saveSecret($user, $secret);
        if ($user instanceof User) {
            $this->new = $secret !== null;
            app(AuditLog::class)->record($user, 'user.two_factor_'.($secret === null ? TwoFactor::OFF : TwoFactor::ON), 'user', $user->id, ['by' => 'admin']);
        }
    }

    /** The first ones come with turning it on. */
    public function saveRecoveryCodes(HasAppAuthenticationRecovery $user, #[SensitiveParameter] ?array $codes): void
    {
        parent::saveRecoveryCodes($user, $codes);
        if ($user instanceof User && $codes !== null && ! $this->new) {
            app(AuditLog::class)->record($user, 'user.two_factor_'.TwoFactor::CODES, 'user', $user->id, ['by' => 'admin']);
        }
        $this->new = false;
    }
}
