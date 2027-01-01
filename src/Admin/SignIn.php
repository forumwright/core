<?php

namespace Forumwright\Admin;

use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\View\PanelsRenderHook;
use Forumwright\Access\PasswordGuesses;
use Forumwright\Access\SecondStepTries;
use Forumwright\Access\TwoFactor;
use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Models\User;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Site;
use Forumwright\Support\SiteAddress;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** The admin's own sign-in page, with the same limit on guessing one account's password as the site's. */
class SignIn extends Login
{
    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $email = $this->data['email'] ?? null;
        if (! is_string($email) || trim($email) === '') {
            return parent::authenticate(); // it says what's missing
        }
        [$back, $wait] = app(PasswordGuesses::class)->take('email', $email);
        if ($wait > 0) {
            Notification::make()->danger()->persistent()->title(PasswordGuesses::wait($wait))
                ->actions([Action::make('forgot')->label(__('forumwright::auth.forgot'))->url(self::onTheSite('password.request'))])->send();

            return null;
        }
        // The second step has one count for an account, whichever page asks for it: the same five tries as on the site (Login).
        $step = $this->isSubmittingMultiFactorChallenge() ? $this->getUserUndertakingMultiFactorAuthentication() : null;
        $tries = $step instanceof User ? 'login-code:'.$step->id : null;
        if ($tries !== null && RateLimiter::tooManyAttempts($tries, 5)) {
            $back();
            $this->getRateLimitedNotification(new TooManyRequestsException(static::class, 'authenticate', request()->ip(), RateLimiter::availableIn($tries)))?->send();

            return null;
        }
        if ($step instanceof User && ($wait = app(SecondStepTries::class)->waits($step)) !== null) {
            $back();
            Notification::make()->danger()->persistent()->title($wait)->actions([Action::make('forgot')->label(__('forumwright::auth.forgot'))->url(self::onTheSite('password.request'))])->send();

            return null;
        }
        if ($tries !== null) {
            RateLimiter::hit($tries, 300);
        }
        try {
            $answer = parent::authenticate();
        } catch (ValidationException $e) {
            if (! isset($e->errors()['data.email'])) {
                $back(); // the authenticator's code was wrong, not the password
                if ($step instanceof User) {
                    app(SecondStepTries::class)->wrong($step);
                }
            }
            throw $e;
        } catch (DecryptException) {
            $back(); // the password was right; their authenticator's secret needs this site's old APP_KEY
            throw ValidationException::withMessages(['data.email' => __('forumwright::auth.code_unreadable')]);
        }
        $back();
        if ($step instanceof User && $answer !== null) {
            RateLimiter::clear((string) $tries);
            app(SecondStepTries::class)->clear($step);
        }
        $user = Filament::auth()->user();
        if ($answer !== null && $user instanceof User && (filled(data_get($this->data, 'multiFactor.app.recoveryCode')) || filled(data_get($this->data, 'multiFactor.passkey.recoveryCode')))) {
            $left = app(TwoFactor::class)->signedInWithRecoveryCode($user);
            Notification::make()->warning()->persistent()->title(trans_choice('forumwright::two_factor.codes_left', $left))
                ->body($left === 0 ? trans_choice('forumwright::two_factor.last_text', TwoFactor::LAST_MINUTES, ['minutes' => TwoFactor::LAST_MINUTES]) : null)
                ->actions([Action::make('two-factor')->label(app(TwoFactor::class)->title($user))->url(route('forumwright.settings.two-factor'))])->send();
        }

        return $answer;
    }

    /**
     * The password was right: what their browser asks for one of their passkeys. Null when it's too late.
     *
     * @return array<string, mixed>|null
     */
    #[Exposed]
    public function askPasskey(): ?array
    {
        $user = $this->getUserUndertakingMultiFactorAuthentication();

        return $user instanceof User && Site::id() !== null ? app(Passkeys::class)->ask(Passkeys::STEP, $user) : null;
    }

    /** What's in front of them now: "own" for an owner where a recovery code is typed, as on the community's own page; "forgot" before that. */
    private function wayBack(): ?string
    {
        if (blank($this->userUndertakingMultiFactorAuthentication)) {
            return 'forgot';
        }
        $user = $this->getUserUndertakingMultiFactorAuthentication(); // null unless the password was right
        if (! $user instanceof User || ! BackupsAdmin::isOwner($user)) {
            return null;
        }
        $asked = (array) data_get($this->data, 'multiFactor');
        $code = ! app(TwoFactor::class)->hasApp($user) || (($asked['provider'] ?? 'app') === 'app' && data_get($asked, 'app.useRecoveryCode'));

        return $code ? 'own' : null;
    }

    /** The admin may have another address than the community, and these pages are the community's. */
    private static function onTheSite(string $route): string
    {
        return SiteAddress::during(fn (): string => route($route));
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE),
            $this->getFormContentComponent(),
            View::make('forumwright::admin.passkey-sign-in')->visible(fn (): bool => app(Passkeys::class)->inUse() && blank($this->userUndertakingMultiFactorAuthentication)),
            $this->getMultiFactorChallengeFormContentComponent(),
            View::make('forumwright::admin.sign-in-way-back')->visible(fn (): bool => $this->wayBack() !== null)
                ->viewData(fn (): array => ['own' => $this->wayBack() === 'own', 'forgot' => self::onTheSite('password.request'), 'signIn' => self::onTheSite('login')]),
            RenderHook::make(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER),
        ]);
    }
}
