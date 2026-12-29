<?php

namespace Forumwright\Http\Controllers;

use Closure;
use Forumwright\Access\TwoFactor;
use Forumwright\Models\Passkey;
use Forumwright\Models\User;
use Forumwright\Passkeys\Passkeys;
use Forumwright\Passkeys\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Settings → Two-factor sign-in. */
final class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactor $two, private readonly Passkeys $passkeys) {}

    public function show(Request $request): Response
    {
        $me = $this->me($request);
        $on = $this->two->on($me);
        abort_unless($on || $this->two->mayTurnOn(), 404);
        $readable = $this->two->readable($me);
        $passkeys = $this->passkeys->of($me);

        return $this->page('two-factor', ['me' => $me, 'on' => $on, 'hasApp' => $this->two->hasApp($me), 'passkeys' => $passkeys, 'site' => Site::id(), 'offered' => Site::offered(), 'wide' => Site::wide(),
            'removable' => $passkeys->filter(fn (Passkey $p) => $this->two->mayRemove($me, $p, $passkeys))->pluck('id')->all(), 'appMayGo' => $this->two->mayRemoveApp($me), 'unsaved' => $this->two->toSave($me) !== [],
            'readable' => $readable, 'hasPassword' => $this->two->hasPassword($me), 'needed' => $this->two->needed($me),
            'left' => $readable ? count($me->getAppAuthenticationRecoveryCodes() ?? []) : 0, 'last' => $on ? $this->two->lastCodeMinutes($me) : 0,
            'open' => old('do') ?? ($on || Site::offered() ? null : 'turn_on')]);
    }

    public function move(Request $request): RedirectResponse
    {
        return $this->start($request, 'move', TwoFactor::MOVE);
    }

    public function turnOn(Request $request): RedirectResponse
    {
        return $this->start($request, 'turn_on', TwoFactor::ON);
    }

    public function newCodes(Request $request): RedirectResponse
    {
        return $this->asked($request, 'new_codes', fn (User $me, string $password, ?string $code, ?string $passkey) => $this->two->newCodes($me, $password, $code, $passkey)
            ? redirect()->route('forumwright.settings.two-factor.saving') : $this->again());
    }

    public function turnOff(Request $request): RedirectResponse
    {
        return $this->asked($request, 'turn_off', fn (User $me, string $password, ?string $code, ?string $passkey) => $this->two->turnOff($me, $password, $code, $passkey)
            ? redirect()->route('forumwright.settings.two-factor')->with('status', __('forumwright::two_factor.done_off')) : $this->again());
    }

    public function removeApp(Request $request): RedirectResponse
    {
        return $this->asked($request, 'app_off', fn (User $me, string $password) => $this->two->removeApp($me, $password)
            ? redirect()->route('forumwright.settings.two-factor')->with('status', __('forumwright::two_factor.done_app_off')) : $this->again());
    }

    /** What the browser asks one of their passkeys, to prove a change. */
    public function askPasskey(Request $request): JsonResponse
    {
        abort_if(Site::id() === null, 404);

        return PasskeyController::answer($this->passkeys->ask(Passkeys::PROVE, $this->me($request)));
    }

    public function addPasskey(Request $request): RedirectResponse
    {
        return $this->asked($request, 'passkey', function (User $me, string $password, ?string $code, ?string $passkey) {
            $this->two->startPasskey($me, $password, $code, $passkey);

            return redirect()->route('forumwright.settings.two-factor.passkey-new');
        });
    }

    /** Now their device is asked. */
    public function newPasskey(Request $request): Response|RedirectResponse
    {
        $me = $this->me($request);
        $adding = $this->two->adding($me);

        return $adding === null ? $this->nothingWaits($me) : $this->page('two-factor-passkey', ['setup' => $adding['id'], 'ask' => $this->passkeys->askNew($me)]);
    }

    public function savePasskey(Request $request): RedirectResponse
    {
        try {
            $data = Validator::make($request->all(), ['setup' => ['required', 'string', 'max:40'], 'answer' => ['required', 'string', 'max:20000']])->validate();
            $me = $this->me($request);
            if (! $this->two->addPasskey($me, $data['setup'], $data['answer'], $request->userAgent())) {
                return $this->again();
            }

            return redirect()->route($this->two->toSave($me) === [] ? 'forumwright.settings.two-factor' : 'forumwright.settings.two-factor.saving')
                ->with('status', __($this->two->firstCodes() ? 'forumwright::passkeys.done_first' : 'forumwright::passkeys.done'));
        } catch (ValidationException $e) {
            return redirect()->route('forumwright.settings.two-factor.passkey-new')->withErrors($e->errors());
        }
    }

    public function renamePasskey(Request $request, int $passkey): RedirectResponse
    {
        $me = $this->me($request);
        $name = trim((string) $request->string('name'));
        $mine = $this->passkeys->of($me)->firstWhere('id', $passkey) ?? abort(404);
        if ($name !== '') {
            $mine->forceFill(['name' => mb_substr($name, 0, 60)])->save();
        }

        return redirect()->route('forumwright.settings.two-factor');
    }

    public function removePasskey(Request $request, int $passkey): RedirectResponse
    {
        return $this->asked($request, 'remove_'.$passkey, function (User $me, string $password) use ($passkey) {
            $mine = $this->passkeys->of($me)->firstWhere('id', $passkey) ?? abort(404);

            return $this->two->removePasskey($me, $mine, $password)
                ? redirect()->route('forumwright.settings.two-factor')->with('status', __('forumwright::passkeys.removed', ['name' => $mine->name])) : $this->again();
        }, unreadable: true);
    }

    public function phone(Request $request): Response|RedirectResponse
    {
        $me = $this->me($request);
        $setup = $this->two->setup($me);
        if ($setup === null) {
            return $this->nothingWaits($me);
        }

        return $this->page('two-factor-scan', ['first' => $setup['action'] !== TwoFactor::MOVE, 'setup' => $setup['id'], 'secret' => $setup['secret'],
            'qr' => $this->two->picture($setup['secret']), 'uri' => $this->two->link($me, $setup['secret'])]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        try {
            $data = Validator::make($request->all(), ['setup' => ['required', 'string', 'max:40'], 'code' => ['required', 'string', 'max:20']])->validate();

            if (! $this->two->confirm($me = $this->me($request), $data['setup'], $data['code'])) {
                return $this->again();
            }

            return $this->two->toSave($me) !== [] ? redirect()->route('forumwright.settings.two-factor.saving')
                : redirect()->route('forumwright.settings.two-factor')->with('status', __('forumwright::two_factor.done_app'));
        } catch (ValidationException $e) {
            return redirect()->route('forumwright.settings.two-factor.phone')->withErrors($e->errors());
        }
    }

    public function cancel(): RedirectResponse
    {
        $this->two->cancel();

        return redirect()->route('forumwright.settings.two-factor')->with('status', __('forumwright::two_factor.canceled'));
    }

    public function saving(Request $request): Response|RedirectResponse
    {
        $codes = $this->two->toSave($this->me($request));

        return $codes === [] ? redirect()->route('forumwright.settings.two-factor') : $this->page('two-factor-codes', ['codes' => $codes, 'first' => $this->two->firstCodes(), 'file' => 'recovery-codes-'.Str::slug($request->getHost()).'.txt']);
    }

    public function saved(): RedirectResponse
    {
        $this->two->saved();

        return redirect()->route('forumwright.settings.two-factor')->with('status', __('forumwright::two_factor.done_saved'));
    }

    private function start(Request $request, string $do, string $action): RedirectResponse
    {
        return $this->asked($request, $do, function (User $me, string $password, ?string $code, ?string $passkey) use ($action) {
            $this->two->start($me, $action, $password, $code, $passkey);

            return redirect()->route('forumwright.settings.two-factor.phone');
        });
    }

    /**
     * The password and the code, by hand: what was typed must not be kept in the session for the next page, as validate() does.
     *
     * @param  Closure(User, string, ?string, ?string): RedirectResponse  $then
     */
    private function asked(Request $request, string $do, Closure $then, bool $unreadable = false): RedirectResponse
    {
        try {
            $me = $this->me($request);
            abort_unless($unreadable || $this->two->readable($me), 403);
            $data = Validator::make($request->all(), ['password' => ['required', 'string', 'max:1000'], 'code' => ['nullable', 'string', 'max:60'], 'passkey' => ['nullable', 'string', 'max:20000']])->validate();

            return $then($me, $data['password'], $data['code'] ?? null, $data['passkey'] ?? null);
        } catch (ValidationException $e) {
            return redirect()->route('forumwright.settings.two-factor')->withErrors($e->errors())->withInput(['do' => $do, 'kind' => $request->input('kind') === 'recovery' ? 'recovery' : 'app']);
        }
    }

    /** Nothing started here, or it's done: after Back, the codes that aren't saved yet come first. */
    private function nothingWaits(User $me): RedirectResponse
    {
        if ($this->two->toSave($me) !== []) {
            return redirect()->route('forumwright.settings.two-factor.saving');
        }

        return $this->two->ranOut() ? $this->again() : redirect()->route('forumwright.settings.two-factor');
    }

    private function again(): RedirectResponse
    {
        return redirect()->route('forumwright.settings.two-factor')->with('status', __('forumwright::two_factor.again'));
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data): Response
    {
        return response()->view('forumwright::settings.'.$view, $data + ['title' => $this->two->title($this->me(request()))], 200, ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }

    private function me(Request $request): User
    {
        /** @var User $me */
        $me = $request->user();

        return $me;
    }
}
