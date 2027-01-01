<?php

namespace Forumwright\Install;

use Forumwright\Mail\MailSetup;
use Forumwright\Mail\MailTest;
use Forumwright\Members\Handle;
use Forumwright\Members\Zones;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

/** The web installer: requirements, database, the site and its owner, email. Gone once Forumwright is installed. */
final class InstallController
{
    public function show(Request $request): View|RedirectResponse
    {
        $step = in_array($request->query('step'), ['database', 'site', 'email'], true) ? (string) $request->query('step') : 'check';
        $req = Installer::requirements();
        if ($step !== 'check' && collect($req)->contains('ok', false)) {
            return redirect()->route('forumwright.install');
        }
        $preset = $step === 'database' ? Installer::presetDatabase() : null;
        $problem = $preset === null ? null : Installer::testDatabase($preset);
        if ($preset !== null && $problem === null) {
            $request->session()->put('install.db', Installer::rightKind($preset));
        }
        if (in_array($step, ['site', 'email'], true) && ! $request->session()->has('install.db')) {
            return redirect()->route('forumwright.install', ['step' => 'database']);
        }
        if ($step === 'email' && ! $request->session()->has('install.site')) {
            return redirect()->route('forumwright.install', ['step' => 'site']);
        }
        $site = (array) $request->session()->get('install.site', []);

        return view('forumwright::install.wizard', [
            'step' => $step, 'requirements' => $req, 'preset' => $preset !== null && $problem === null, 'problem' => $problem, 'ready' => ! collect($req)->contains('ok', false),
            'db' => (array) $request->session()->get('install.db', ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => '', 'username' => '', 'prefix' => 'fw_']), // a prefix says whose a table is, when another program comes into the database later
            'drivers' => array_filter(Installer::DRIVERS, fn ($d) => extension_loaded($d[1])),
            'site' => $site, 'mail' => (array) $request->session()->get('install.mail', []), 'steps' => (array) $request->session()->get('install.mail_steps', []), 'mailWorks' => (bool) $request->session()->get('install.mail_works', false),
            'services' => MailSetup::SERVICES, 'regions' => MailSetup::SES_REGIONS,
            'url' => rtrim($request->getSchemeAndHttpHost().$request->getBasePath(), '/'),
        ]);
    }

    public function database(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'driver' => ['required', 'in:'.implode(',', array_keys(Installer::DRIVERS))],
            'host' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:255'], 'port' => ['nullable', 'integer'],
            'database' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:120'], 'username' => ['required_unless:driver,sqlite', 'nullable', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'max:255'], 'prefix' => ['nullable', 'string', 'max:20', 'regex:/^[a-z0-9_]*$/i'],
        ]);
        if ($error = Installer::testDatabase($d)) {
            return back()->withInput($request->except('password'))->withErrors(['database' => $error]);
        }
        $request->session()->put('install.db', Installer::rightKind($d));

        return redirect()->route('forumwright.install', ['step' => 'site']);
    }

    public function site(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'url' => ['required', 'url', 'max:255'],
            'handle' => ['required', 'string', 'regex:'.Handle::PATTERN], 'display_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'min:10', 'max:200', 'confirmed'],
        ], ['handle.regex' => '3 to 30 lowercase letters, numbers or underscores, starting with a letter or number.', 'password.confirmed' => 'The two passwords aren’t the same.']);
        $db = (array) $request->session()->get('install.db');
        if ($db === []) {
            return redirect()->route('forumwright.install', ['step' => 'database']);
        }
        // Nothing is installed until the last step. Only the password's hash waits for it.
        $request->session()->put('install.site', ['password_hash' => Hash::make($d['password'])] + Arr::only($d, ['name', 'url', 'handle', 'display_name', 'email']) + ['time_zone' => Zones::fromBrowser($request->input('time_zone'))]);

        return redirect()->route('forumwright.install', ['step' => 'email']);
    }

    /** "Send me a test": tries what was entered, and keeps it (its password encrypted) to show how it went. */
    public function mail(Request $request, MailSetup $mail, MailTest $test): RedirectResponse
    {
        $site = (array) $request->session()->get('install.site');
        $back = redirect()->route('forumwright.install', ['step' => 'email'])->withFragment('result'); // the answer is below the form
        if ($site === []) {
            return $back;
        }
        $d = $request->validate(['service' => ['required', 'in:'.implode(',', array_keys(MailSetup::SERVICES))], 'port' => ['nullable', 'integer']]
            + array_fill_keys(['host', 'username', 'from_address', 'from_name', 'region'], ['nullable', 'string', 'max:255']) + ['secret' => ['nullable', 'string', 'max:1000']]);
        $setup = $mail->shape($d);
        $had = (array) $request->session()->get('install.mail', []);
        // An empty password keeps the one already entered, for the same server and username only.
        if ($setup['secret'] === '' && ($had['secret'] ?? '') !== '' && [$had['service'], $had['host'], $had['username']] === [$setup['service'], $setup['host'], $setup['username']]) {
            $setup['secret'] = Crypt::decryptString($had['secret']);
        }
        $steps = $setup['service'] === 'log' ? [] : $test->run($mail, $setup, (string) $site['email'], (string) $site['name']);
        $request->session()->put(['install.mail' => ['secret' => $setup['secret'] === '' ? '' : Crypt::encryptString($setup['secret'])] + $setup, 'install.mail_steps' => $steps, 'install.mail_works' => MailTest::passed($steps)]);

        return $back;
    }

    /** The last step: install. Email that passed its test is kept; anything else is skipped, and Admin → Email asks again. */
    public function finish(Request $request): RedirectResponse
    {
        $session = $request->session();
        [$db, $site] = [(array) $session->get('install.db'), (array) $session->get('install.site')];
        if ($db === [] || $site === []) {
            return redirect()->route('forumwright.install', ['step' => $db === [] ? 'database' : 'site']);
        }
        $mail = $session->get('install.mail_works') && ! $request->boolean('skip') ? (array) $session->get('install.mail') : null;
        /** @var array{name: string, url: string, handle: string, display_name: string, email: string, password_hash: string, time_zone?: string|null} $site */
        if ($error = Installer::install($db, $site, $mail)) {
            return redirect()->route('forumwright.install', ['step' => 'email'])->withErrors(['install' => 'The install stopped: '.$error]);
        }
        $session->forget(['install.db', 'install.site', 'install.mail', 'install.mail_steps', 'install.mail_works']);

        return redirect()->to(rtrim($site['url'], '/').'/login?installed=1')->withoutCookie(SetupCode::COOKIE);
    }
}
