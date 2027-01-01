<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Access\AuditLog;
use Forumwright\Models\User;
use Forumwright\Settings\Welcome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The words of the banner, changed right on it. The same three fields stand in Admin, Site. */
final class WelcomeController
{
    public function __invoke(Request $request, Welcome $welcome, AuditLog $log): RedirectResponse
    {
        $me = $request->user();
        abort_unless($me instanceof User && $me->can('settings.manage'), 403);
        $words = $request->validateWithBag('welcome', self::rules(), ['visitors.not_regex' => __('forumwright::welcome.no_name')]);
        $welcome->save($words);
        $log->record($me, 'site.settings');

        return back();
    }

    /** @return array<string, list<string>> */
    private static function rules(): array
    {
        $rules = array_map(fn (int $most): array => ['present', 'nullable', 'string', 'max:'.$most], Welcome::LONGEST);
        $rules['visitors'][] = 'not_regex:'.Welcome::NAME;

        return $rules;
    }
}
