<?php

namespace Forumwright\Support;

use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Whether the site's own files can be opened from outside, which happens when the domain points at the main folder instead of
 * "public" on a server that ignores .htaccess. The site asks itself: soon after the setup, then once a week from the scheduler,
 * and every hour while it's wrong, so the warning goes away soon after it's put right.
 */
final class OpenFiles
{
    public const KEY = 'site.open_files';

    /** A file's address => text that only the real file has. */
    public const FILES = ['.env' => 'APP_KEY=', 'composer.json' => '"forumwright/'];

    public function __construct(private readonly Settings $settings) {}

    /** Which file was open the last time, or null. */
    public function open(): ?string
    {
        $last = $this->settings->get(self::KEY);

        return is_array($last) && is_string($last['file'] ?? null) ? $last['file'] : null;
    }

    public function due(): bool
    {
        $last = $this->settings->get(self::KEY);

        return ! is_array($last) || $this->open() !== null || time() - (int) ($last['at'] ?? 0) >= 7 * 86400;
    }

    public function checkWhenDue(): void
    {
        if ($this->due()) {
            $this->check();
        }
    }

    public function check(): void
    {
        $known = $this->open();
        $open = null;
        foreach (self::FILES as $file => $text) {
            try {
                $answer = Http::withoutRedirecting()->withoutVerifying()->connectTimeout(3)->timeout(5)->get(rtrim((string) config('app.url'), '/').'/'.$file);
                if ($answer->ok() && str_contains($answer->body(), $text)) {
                    $open = $file;
                    break;
                }
                $said = ! $answer->serverError() && $answer->status() !== 429;
            } catch (Throwable) {
                $said = false; // some hosts can't reach their own address: the setup's check runs in the browser instead
            }
            if (! $said && $file === $known) {
                $open = $file; // no answer proves nothing: what was open stays open until an answer says otherwise
                break;
            }
        }
        $this->settings->set(self::KEY, ['file' => $open, 'at' => time()]);
    }
}
