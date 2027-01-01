<?php

namespace Forumwright\Livewire\Auth;

use Forumwright\Access\Approvals;
use Forumwright\Groups\Invites;
use Forumwright\Http\Controllers\InviteController;
use Forumwright\Joining\Answers;
use Forumwright\Joining\Questions;
use Forumwright\Members\Handle;
use Forumwright\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('forumwright::layouts.app', ['door' => true])]
#[Title('Create your account')]
final class Register extends Component
{
    public string $display_name = '';

    public string $handle = '';

    public string $email = '';

    public string $password = '';

    /** Left empty by people; bots fill every field. */
    public string $website = '';

    /** @var list<string> two that nobody has, when the one they picked is taken */
    #[Locked]
    public array $free = [];

    #[Locked]
    public int $startedAt = 0;

    /** With two questions of the owner's or more they have a step of their own, after the account. */
    #[Locked]
    public int $step = 1;

    /** @var array<mixed> question id => what they wrote, picked or ticked: checked in Joining\Questions when it's sent */
    public array $answers = [];

    public function mount(): void
    {
        app(Questions::class)->spareBuyer();
        $this->startedAt = now()->getTimestamp();
    }

    public function register(): mixed
    {
        abort_unless(app(Approvals::class)->signUpsOpen(), 403, __('forumwright::auth.registration_closed'));
        $this->handle = Handle::normalize($this->handle);
        $this->email = strtolower(trim($this->email));

        $key = 'register:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => __('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        // A filled trap field or a form sent in under 3 s: refuse quietly, the way a real mistake looks.
        if ($this->website !== '' || now()->getTimestamp() - $this->startedAt < 3) {
            RateLimiter::hit($key, 3600);
            throw ValidationException::withMessages(['email' => __('forumwright::auth.try_again')]);
        }

        $questions = app(Questions::class);
        $asked = count($questions->onForm());
        $this->free = [];
        try {
            $data = $this->fields();
        } catch (ValidationException $e) {
            // "This email has an account already" is for somebody who forgot they have one. Counted like an account made, so
            // nobody asks it of one address after another.
            if (isset($e->validator->failed()['email']['Unique'])) {
                RateLimiter::hit($key, 3600);
            }
            if (isset($e->errors()['handle']) && preg_match(Handle::PATTERN, $this->handle)) {
                $this->free = Handle::free($this->handle, $this->display_name);
            }
            $this->go(1); // the handle may have gone while they answered. What they wrote stays
            throw $asked === 1 ? $this->withAnswers($questions, $e) : $e;
        }
        if ($asked > 1 && $this->step === 1) {
            $this->go(2);

            return null;
        }
        $answers = $this->checked($questions);
        $spared = $questions->spared();
        // Counted before the account is made, and the count decides: many at the same moment all passed the question above.
        if (RateLimiter::hit($key, 3600) > 5) {
            throw ValidationException::withMessages(['email' => __('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $user = DB::transaction(function () use ($data, $answers, $spared): User {
            $user = User::create($data);
            app(Answers::class)->keep($user, $answers, $spared);

            return $user;
        });
        $code = session()->pull(InviteController::CAME);
        if (is_string($code) && ($link = app(Invites::class)->byCode($code)) !== null) {
            app(Invites::class)->keep($user, $link);
        }
        event(new Registered($user));
        Auth::login($user); // not through WayIn: made a moment ago, so nobody can be barred or have a second step yet
        session()->regenerate();

        return $this->redirectRoute('verification.notice', navigate: false);
    }

    public function back(): void
    {
        $this->resetErrorBag();
        $this->go(1);
    }

    private function go(int $step): void
    {
        if ($this->step !== $step) {
            $this->step = $step;
            $this->dispatch('fw-join-step', step: $step);
        }
    }

    /**
     * @return list<array{kind: string, q: string, a: string|list<string>|bool|null}>
     *
     * @throws ValidationException
     */
    private function checked(Questions $questions): array
    {
        try {
            return $questions->check($this->answers);
        } catch (ValidationException $e) {
            $this->dispatch('fw-join-wrong');
            throw $e;
        }
    }

    /** One question stands on the same page: what's wrong there is said at the same time. */
    private function withAnswers(Questions $questions, ValidationException $e): ValidationException
    {
        try {
            $questions->check($this->answers);
        } catch (ValidationException $more) {
            return ValidationException::withMessages($e->errors() + $more->errors());
        }

        return $e;
    }

    /** @return array<string, mixed> */
    private function fields(): array
    {
        return $this->validate([
            'display_name' => ['required', 'string', 'min:1', 'max:80'],
            'handle' => Handle::rules(),
            'email' => ['required', 'string', 'email:strict', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::min(10), 'max:1000'],
        ], [
            'required' => __('forumwright::auth.fill_in'),
            'handle.regex' => __('forumwright::members.handle_help'),
            'email.email' => __('forumwright::auth.email_wrong'),
            'email.unique' => __('forumwright::auth.email_taken'),
            'password.min' => __('forumwright::auth.password_short'),
        ], [
            'display_name' => __('forumwright::members.display_name'),
            'handle' => __('forumwright::members.handle'),
        ]);
    }

    public function render(): View
    {
        $asks = app(Questions::class)->onForm();
        $asked = [];
        foreach ($asks as $q) { // a list to tick has to begin as a list
            $asked[$q['id']] = $this->answers[$q['id']] ?? match ($q['kind']) {
                'many' => [], 'tick' => false, default => ''
            };
        }
        $this->answers = $asked;
        $this->step = count($asks) > 1 ? $this->step : 1;

        return view('forumwright::auth.register', ['asks' => $asks, 'open' => app(Approvals::class)->signUpsOpen(), 'approval' => app(Approvals::class)->requiredForNewMembers()]);
    }
}
