<?php

namespace Forumwright\Admin;

use Closure;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Forumwright\Access\TwoFactor;
use Forumwright\Models\User;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Refused;
use Forumwright\Passkeys\Site;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Passkeys as the admin's second step, beside Filament's own for authenticator apps. Without it Filament would find nothing to
 * ask an admin who only has passkeys, and let them in with the password alone.
 */
final class PasskeyStep implements MultiFactorAuthenticationProvider
{
    public function getId(): string
    {
        return 'passkey';
    }

    public function isEnabled(Authenticatable $user): bool
    {
        return $user instanceof User && app(Passkeys::class)->has($user);
    }

    public function getLoginFormLabel(): string
    {
        return __('forumwright::passkeys.use');
    }

    /** On Filament's "set up two-factor" page: the way to ours, where passkeys are made. */
    public function getManagementSchemaComponents(): array
    {
        return Site::offered() ? [View::make('forumwright::admin.passkey-set-up')] : [];
    }

    /** The recovery codes are Filament's app provider's; whoever has no app gets the field here. */
    public function getChallengeFormComponents(Authenticatable $user): array
    {
        $codesToo = $user instanceof User && ! app(TwoFactor::class)->hasApp($user);

        return [
            ViewField::make('answer')->hiddenLabel()->view('forumwright::admin.passkey-step')->viewData(['codesToo' => $codesToo])
                ->validationAttribute(__('forumwright::passkeys.one'))
                ->required(fn (Get $get): bool => ! $codesToo || blank($get('recoveryCode')))
                ->rule(fn (): Closure => function (string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail) use ($user): void {
                    if (blank($value)) {
                        return;
                    }
                    try {
                        app(Passkeys::class)->check(is_string($value) && $user instanceof User ? $value : '', Passkeys::STEP, $user instanceof User ? $user : null);
                    } catch (Refused $e) {
                        $fail($e->getMessage());
                    }
                }),
            TextInput::make('recoveryCode')->label(__('forumwright::auth.recovery'))->autocomplete('off')->visible($codesToo)
                ->rule(fn (Get $get): Closure => function (string $attribute, #[\SensitiveParameter] mixed $value, Closure $fail) use ($user, $get): void {
                    if (filled($value) && blank($get('answer')) && ! (is_string($value) && $user instanceof User && AppAuthentication::make()->recoverable()->verifyRecoveryCode($value, $user))) {
                        $fail(__('forumwright::auth.recovery_wrong'));
                    }
                }),
        ];
    }
}
