{{-- Maintenance (php artisan down, during a deploy with database changes): calm, branded, reloads by itself. The page around
     these words is Errors\ErrorPage's; when that can't be had either, a plain one. --}}
{{-- In the second an update swaps the files, this page can meet the code from before it, still in memory: then it asks nothing. --}}
@php
    try {
        $update = \Forumwright\Update\Updater::waitsForItsPage();
        $waiting = $update ? null : \Forumwright\Backup\Backups::unfinished();
        $made = $waiting ? \Forumwright\Backup\Backups::madeAt($waiting['backup']) : null;
        $held = $waiting && \Forumwright\Backup\Backups::held();
        $again = $waiting && ! $held && \Forumwright\Backup\Backups::canTryAgain() ? url(\Forumwright\Backup\TryAgainController::PATH) : null;
    } catch (\Throwable) {
        [$update, $waiting, $made, $held, $again] = [false, null, null, false, null];
    }
    $open = $update || $waiting !== null;
@endphp
@php ob_start(); @endphp
<div class="dots" aria-hidden="true"><i></i><i></i><i></i></div>
@if ($open)
        <details class="more">
            <summary>{{ __('Is this your site?') }}</summary>
            @if ($update)
                <p>{{ __('An update stopped halfway. The site stays closed until you go back to the update’s page and press “Try again”. Only that page can put the previous version’s files back and open the site. Closed that page? It’s in your browser’s history, and its address has “fw-update” in it.') }}</p>
            @else
                <p>{{ $made ? __('Everything is in the backup from :date (UTC), and nothing in it gets lost.', ['date' => $made->isoFormat('LLL')]) : __('Everything is in the backup, and nothing in it gets lost.') }}</p>
                @if ($held)
                    <p>{{ __('It’s being put back right now. The site opens by itself when everything is in.') }}</p>
                @else
                    <p>{{ __('Putting it back stopped before everything was in.') }}@if ($waiting['tries'] < 10) {{ __('It tries again by itself every few minutes, from the beginning.') }}@else {{ __('It tried ten times and doesn’t try by itself anymore. Look at your hosting panel: if the disk or the database is full, make some room. Then press the button here, or run') }} <code>php artisan forumwright:restore --unfinished</code>@endif</p>
                    @if ($again)
                        <form method="post" action="{{ $again }}"><button class="btn main">{{ __('Try again now') }}</button></form>
                    @endif
                @endif
            @endif
            <p>{{ __('Still closed? The disk or the database may be full: make some room first.') }}</p>
        </details>
@elseif (isset($afterUpdate))
        <details class="more">
            <summary>{{ __('Is this your site?') }}</summary>
            <p>{{ __('The new version’s files are here, but its database step hasn’t run. Your cron job does it within a minute. Or run this in your site’s folder:') }} <code>php artisan forumwright:after-update</code></p>
        </details>
@endif
@php
    $more = (string) ob_get_clean();
    [$title, $help] = $open ? [__('Putting everything back'), __('This site is being put back from its backup. This page reloads by itself.')]
        : [__('Updating, back in a moment'), __('We’re putting a new version in place. This page reloads by itself.')];
    try {
        $page = \Forumwright\Errors\ErrorPage::closed($title, $open ? $title : \Forumwright\Errors\ErrorPage::t('503_title'), $help, $more, $open ? 60 : 5);
    } catch (\Throwable) {
        $page = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="'.($open ? 60 : 5).'"><title>'.e($title).'</title><style>:root{color-scheme:light dark}body{max-width:30rem;margin:18vh auto;padding:0 24px;font:17px/1.55 system-ui,sans-serif}</style></head><body><h1>'.e($title).'</h1><p>'.e($help).'</p>'.$more.'</body></html>';
    }
@endphp
{!! $page !!}
