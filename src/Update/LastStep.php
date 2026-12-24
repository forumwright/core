<?php

namespace Forumwright\Update;

use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;

/**
 * An update's last step, FinishController: it runs while the site is in maintenance (it ends that), and it has to be answered
 * by the new version. Its one-time token is the proof.
 */
final class LastStep
{
    public const PATH = '/forumwright/update/finish';

    public static function letThrough(): void
    {
        PreventRequestsDuringMaintenance::except(self::PATH);
    }

    /**
     * Right after the files are swapped, PHP can still run the previous version from memory (opcache). Forget it, and send
     * the browser to the same step once more, so all of it runs in the new version. Called from config/update.php.
     */
    public static function inTheNewVersion(string $down): void
    {
        self::letThrough();
        $to = self::again($_SERVER, $down);
        if ($to !== null && function_exists('opcache_reset') && @opcache_reset()) {
            header('Location: '.$to, true, 307); // 307: the same POST, token and all
            exit;
        }
    }

    /**
     * Where to send the browser once more, or null when this isn't an update's last step: only its own POST, only while
     * an update waits for it, and only ever to this site (a browser reads "//name" as another one).
     *
     * @param  array<string, mixed>  $server
     */
    public static function again(array $server, string $down): ?string
    {
        $uri = is_string($server['REQUEST_URI'] ?? null) ? $server['REQUEST_URI'] : '';
        if (($server['REQUEST_METHOD'] ?? null) !== 'POST' || ! str_ends_with($uri, self::PATH) || ! is_file($down)) {
            return null;
        }
        $state = @json_decode((string) @file_get_contents(dirname($down, 2).'/app/private/updates/state.json'), true);

        return is_array($state) && ($state['status'] ?? null) === 'swapped' ? '/'.ltrim($uri, '/\\').'?again=1' : null;
    }
}
