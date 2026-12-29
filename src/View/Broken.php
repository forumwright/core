<?php

namespace Forumwright\View;

use Illuminate\Support\Str;
use Throwable;

/**
 * What stands where an extension's part of a page failed and was left out. On a live site nothing: the log has it. With
 * APP_DEBUG on, whoever builds the extension reads right there what's missing and why.
 */
final class Broken
{
    public static function note(string $place, string $owner, Throwable $e): string
    {
        if (! config('app.debug')) {
            return '';
        }
        $says = e("{$owner} in \"{$place}\" failed: ".Str::limit($e->getMessage(), 300).' ('.Str::after($e->getFile(), base_path().'/').':'.$e->getLine().')');

        return $place === 'layout.head' // nothing can be seen up there
            ? '<!-- '.str_replace('--', '- -', $says).' -->'
            : '<span role="note" style="display:inline-block;max-inline-size:100%;margin:4px;padding:7px 11px;border-radius:9px;background:#7f1d1d;color:#fff;font:600 13px/1.45 system-ui,sans-serif;letter-spacing:0;text-align:start;text-transform:none;white-space:normal;overflow-wrap:anywhere">'.$says.'</span>';
    }
}
