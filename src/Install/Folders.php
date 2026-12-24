<?php

namespace Forumwright\Install;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until the setup is done, this comes before every route there is: only the setup's own addresses answer (and /up, for a
 * container's health check). And the first thing a new copy needs is folders it can write to: without them neither the setup's
 * pages nor a message in the log can be made, so that check and its page are plain PHP.
 */
final class Folders
{
    private const NEEDED = ['storage', 'storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'bootstrap/cache'];

    public function handle(Request $request, Closure $next): Response
    {
        if (($page = self::page(self::closed(base_path()))) !== null) {
            return new Response($page, 503, ['Cache-Control' => 'no-store']);
        }

        return $request->is('install', 'install/*', 'up') ? $next($request) : redirect('/install');
    }

    /**
     * public/index.php asks this when Laravel has yet to write its first file. A new copy needs all of it to start. An installed
     * site gets here too, right after an update: that one needs only the folder for that file, and its settings file may well be
     * locked on purpose.
     */
    public static function beforeLaravel(string $base): ?string
    {
        // Without a settings file, the server itself may give the settings (a container).
        $new = is_file($base.'/.env') ? preg_match('/^\s*FW_INSTALLING\s*=\s*"?(true|1)\b/mi', (string) @file_get_contents($base.'/.env')) === 1 : ! getenv('APP_KEY');

        return self::page($new ? self::closed($base) : (is_writable($base.'/bootstrap/cache') ? [] : ['bootstrap/cache']));
    }

    /** @return list<string> what can't be written, as someone sees it in a file manager */
    public static function closed(string $base): array
    {
        $out = [];
        foreach (self::NEEDED as $folder) {
            if (! is_dir($base.'/'.$folder)) {
                @mkdir($base.'/'.$folder, 0775, true); // some file managers leave out empty folders when they extract
            }
            if (! is_dir($base.'/'.$folder) || ! is_writable($base.'/'.$folder)) {
                $out[] = explode('/', $folder)[0] === 'storage' ? 'storage' : $folder;
            }
        }
        $env = $base.'/.env';
        if (is_file($env) ? ! is_writable($env) : ! is_writable($base)) {
            $out[] = is_file($env) ? '.env' : 'the main folder, where Forumwright’s files are';
        }

        return array_values(array_unique($out));
    }

    /**
     * The page that says so, or null when everything can be written.
     *
     * @param  list<string>  $closed
     */
    private static function page(array $closed): ?string
    {
        if ($closed === []) {
            return null;
        }
        $list = implode('', array_map(static fn (string $f): string => '<li><b>'.htmlspecialchars($f).'</b></li>', $closed));

        return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Forumwright can’t write its files yet</title><style>:root{color-scheme:light dark}body{margin:0 auto;max-width:34rem;padding:2rem;font:16px/1.6 system-ui,sans-serif}h1{font-size:1.5rem;line-height:1.25}</style></head><body>'
            .'<h1>Forumwright can’t write its files yet</h1><p>The web server isn’t allowed to write to:</p><ul>'.$list.'</ul>'
            .'<p>If this is your site: in your host’s file manager, set the permissions to 775 (755 is enough on many hosts). For a folder, include everything inside it. Then reload this page. If it stays like this, ask your host to let PHP write there.</p></body></html>';
    }
}
