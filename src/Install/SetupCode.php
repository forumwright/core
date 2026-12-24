<?php

namespace Forumwright\Install;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until the setup is done, whoever opens the site could finish it and own it. So it first asks for a code that only someone with
 * the site's files can see: the name of an empty file in storage/. It's the name and not what's inside, so it can't be read from
 * outside either on a server that hands out files. Nothing else of the setup answers without it.
 */
final class SetupCode
{
    public const COOKIE = 'forumwright_setup';

    private const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I/L

    private const TRIES = 5; // a minute, for each address

    public function __construct(private readonly RateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (self::fits((string) $request->cookie(self::COOKIE))) {
            // The code came by address or was just typed: go on without it, so it isn't in the history or a referrer.
            $came = $request->isMethod('GET') && ($request->query->has('code') || $request->query->has('kept'));

            return $came ? $this->quiet(redirect('/install')) : $next($request);
        }
        $given = $request->isMethod('POST') && $request->is('install/code') ? $request->input('code') : ($request->is('install') ? $request->query('code') : null);
        if (is_string($given) && trim($given) !== '') {
            return $this->ask($request, $given);
        }
        if (! $request->is('install')) {
            return redirect('/install');
        }

        return $this->page($request->query->has('kept') ? 'That code is right, but your browser didn’t keep the cookie that says so. Allow cookies for this site, or use another browser, then type it again.' : null);
    }

    private function ask(Request $request, string $given): Response
    {
        $who = 'install-code|'.$request->ip();
        if ($this->limiter->tooManyAttempts($who, self::TRIES)) {
            return $this->page('That’s too many tries. Wait a minute, then try again.', 429);
        }
        if (! self::fits($given)) {
            $this->limiter->hit($who, 60);

            return $this->page('That isn’t the code. Look at the file’s name again: the code is the part after “setup-code-”.', 422, mb_substr(trim($given), 0, 40));
        }
        $this->limiter->clear($who);

        return $this->quiet(redirect('/install?kept=1')->withCookie(cookie(self::COOKIE, self::plain($given), 60 * 24, '/', null, $request->isSecure(), true, false, 'lax')));
    }

    private function page(?string $error, int $status = 200, string $typed = ''): Response
    {
        self::ready();

        return $this->quiet(response()->view('forumwright::install.code', ['error' => $error, 'typed' => $typed], $status));
    }

    private function quiet(Response $response): Response
    {
        $response->headers->add(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);

        return $response;
    }

    /** One code, made by the first visit. Two first visits at the same moment: the second one finds the first one's file. */
    public static function ready(): void
    {
        // Without locks on this disk there may be two codes: either one works.
        EnvFile::locked(function (): void {
            if (self::codes() !== []) {
                return;
            }
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
            }
            $file = storage_path('setup-code-'.substr($code, 0, 4).'-'.substr($code, 4).'.txt');
            if (@file_put_contents($file, "The setup of your community asks for a code: the part of this file's name after \"setup-code-\".\nThis file goes away when the setup is done.\n") === false) {
                throw new RuntimeException('The setup code couldn’t be written to the storage folder. Is the disk full?'); // never say the name
            }
        });
    }

    /** The setup is done: the codes go, and what a write of the settings that was cut off left behind (it can hold passwords). */
    public static function forget(): void
    {
        foreach ([...(glob(storage_path('setup-code-*.txt')) ?: []), ...(glob(dirname(EnvFile::path()).'/.env.*.tmp') ?: []), storage_path('framework/setup.lock')] as $file) {
            @unlink($file);
        }
    }

    /** @return list<string> */
    private static function codes(): array
    {
        $out = [];
        foreach (glob(storage_path('setup-code-*.txt')) ?: [] as $file) {
            if (preg_match('/^setup-code-([A-Z0-9]{4})-([A-Z0-9]{4})\.txt$/', basename($file), $m)) {
                $out[] = $m[1].$m[2];
            }
        }

        return $out;
    }

    private static function fits(string $given): bool
    {
        $given = self::plain($given);
        $fits = false;
        foreach (self::codes() as $code) {
            $fits = hash_equals($code, $given) || $fits;
        }

        return $fits;
    }

    /** What people type or paste: small letters, spaces, no dash, or the whole file name. */
    private static function plain(string $given): string
    {
        $given = (string) preg_replace('/^SETUP-CODE-|\.TXT$/', '', strtoupper(trim(substr($given, 0, 100))));

        return (string) preg_replace('/[^A-Z0-9]/', '', $given);
    }
}
