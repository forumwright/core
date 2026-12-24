<?php

namespace Forumwright\Admin;

use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Forumwright\Access\PasswordGuesses;
use Illuminate\Contracts\Encryption\DecryptException;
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
                ->actions([Action::make('forgot')->label(__('forumwright::auth.forgot'))->url(route('password.request'))])->send();

            return null;
        }
        try {
            $answer = parent::authenticate();
        } catch (ValidationException $e) {
            if (! isset($e->errors()['data.email'])) {
                $back(); // the authenticator's code was wrong, not the password
            }
            throw $e;
        } catch (DecryptException) {
            $back(); // the password was right; their authenticator's secret needs this site's old APP_KEY
            throw ValidationException::withMessages(['data.email' => __('forumwright::auth.code_unreadable')]);
        }
        $back();

        return $answer;
    }
}
