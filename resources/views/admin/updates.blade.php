<x-filament-panels::page>
    @php
        $last = $state['status'] ?? null;
        $when = fn ($t) => $t ? \Illuminate\Support\Carbon::createFromTimestamp((int) $t)->diffForHumans() : '';
    @endphp
    <x-forumwright::admin.hero :hero="$hero">
        @if ($available && ! $blocker)
            <button type="button" class="fh-do" wire:click="update" wire:loading.attr="disabled" wire:target="update" data-fw-confirm="Update to {{ $available['version'] }}? The site shows a short ‘back in a moment’ page while it updates, and the old version is kept so you can undo.{{ $extensions && $extensions['stop'] !== [] ? ' '.implode(', ', array_column($extensions['stop'], 'name')).' will be turned off.' : '' }}" data-fw-confirm-ok="Update now"><span wire:loading.remove wire:target="update">Update now</span><span wire:loading wire:target="update">Downloading…</span></button>
        @else
            <button type="button" class="fh-do" wire:click="check" wire:loading.attr="disabled" wire:target="check"><span wire:loading.remove wire:target="check">Check now</span><span wire:loading wire:target="check">Checking…</span></button>
        @endif
    </x-forumwright::admin.hero>
    @if ($blocker)<p class="fwa-alert" role="status">{{ $blocker }}</p>@endif
    @if ($newImage)<p class="fwa-alert" role="status">{{ __('forumwright::updates.new_image') }} <code>docker compose pull &amp;&amp; docker compose up -d</code></p>@endif
    @if ($extensions)
        @php $icon = fn (string $n) => \Forumwright\View\Icons::svg($n, 16); $n = count($extensions['stop']); @endphp
        <style>@include('forumwright::admin.extension-styles')</style>
        <div class="fwa fwx"><div class="fwa-card fwx-list">
            <h3 class="fwa-h fwx-top">Your extensions on {{ $available['version'] }}</h3>
            <ul class="fwx-steps">
                @if ($extensions['keep'] !== [])<li class="is-done"><span class="fwx-dot">{{ $icon('check') }}</span><div><b>{{ count($extensions['keep']) === 1 ? '1 keeps working as it is' : count($extensions['keep']).' keep working as they are' }}</b><small>{{ implode(', ', $extensions['keep']) }}</small></div></li>@endif
                @foreach ($extensions['stop'] as $e)<li class="is-wait"><span class="fwx-dot">{{ $icon('warning') }}</span><div><b>{{ $e['name'] }} will be turned off</b><small>{{ $e['version'] ? 'Version '.$e['version'].' works with it: update it after this, then turn it on again.' : 'No version of it that we know of works with '.$available['version'].' yet.' }} Its data stays.</small></div></li>@endforeach
                @foreach ($extensions['start'] as $name)<li class="is-done"><span class="fwx-dot">{{ $icon('arrow-up') }}</span><div><b>{{ $name }} can be used then</b><small>It was waiting for a newer Forumwright. Turn it on when you like.</small></div></li>@endforeach
                @if ($extensions['off'] !== [])<li><span class="fwx-dot" style="color:var(--fwa-muted)">{{ $icon('close') }}</span><div><b>{{ count($extensions['off']) === 1 ? '1 stays off' : count($extensions['off']).' stay off' }}</b><small>{{ implode(', ', $extensions['off']) }}</small></div></li>@endif
            </ul>
        </div></div>
    @endif
    <div @class(['fwa-cols' => $available && $available['notes'] !== '', 'fwa-stack'])>
        @if ($available && $available['notes'] !== '')
            <div class="fwa-stack">
                <x-filament::section>
                    <x-slot name="heading">What’s new in {{ $available['version'] }}</x-slot>
                    <div class="fwa-prose">{!! \Illuminate\Support\Str::markdown($available['notes'], ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                </x-filament::section>
            </div>
        @endif
        <div class="fwa-stack">
            <x-filament::section>
                <x-slot name="heading">How updates work</x-slot>
                @if ($kind === 'docker')
                <p class="fwa-note">This copy runs in Docker. Its updates come with a new image: <code>docker compose pull &amp;&amp; docker compose up -d</code></p>
                @if (getenv('FW_CODE') === 'image')<p class="fwa-note" style="margin-top:12px">{{ __('forumwright::updates.switched_off') }}</p>
                @elseif (is_dir('/usr/src/forumwright'))<p class="fwa-note" style="margin-top:12px">{{ __('forumwright::updates.no_room') }} <code>docker compose exec -u root app chown www-data /var/www/app/storage &amp;&amp; docker compose restart</code></p>@endif
                <ul class="fwa-checks" style="margin-top:12px">
                    <li><span class="fwa-check is-ok">✓</span><span>Your uploads and settings are never touched. An extension that doesn’t fit the new version is turned off; its data stays.</span></li>
                    <li><span class="fwa-check">!</span><span>Nothing is backed up by itself here, and there’s no undo button. <a href="{{ \Forumwright\Admin\Pages\BackupsAdmin::getUrl() }}">Back up</a> first; to go back, start the image you had and restore that backup.</span></li>
                </ul>
                @elseif ($kind === 'composer')
                <p class="fwa-note">This site was installed with Composer. In its folder, run: <code>composer update forumwright/core -W</code></p>
                <ul class="fwa-checks" style="margin-top:12px">
                    @if (config('forumwright.backup_before_update'))
                        <li><span class="fwa-check is-ok">✓</span><span>The database is backed up first (see <a href="{{ \Forumwright\Admin\Pages\BackupsAdmin::getUrl() }}">Backups</a>), and visitors see “back in a moment” until it’s done.</span></li>
                    @else
                        <li><span class="fwa-check">!</span><span>Nothing is backed up first: your .env file has FW_BACKUP_BEFORE_UPDATE=false.</span></li>
                    @endif
                    <li><span class="fwa-check is-ok">✓</span><span>Your uploads and settings are never touched. An extension that doesn’t fit the new version is turned off; its data stays.</span></li>
                    <li><span class="fwa-check">!</span><span>Keep a copy of <code>composer.lock</code> before you update. To go back, put it back, run <code>composer install</code>, then restore that backup.</span></li>
                    <li><span class="fwa-check">!</span><span>Composer refuses because of a “security advisory”? A library has a known problem and no fixed version yet. Read it first: its number and the address to look it up are in Composer’s message. When it doesn’t concern your site, run <code>composer self-update</code>, then let this one notice past and update again: <code style="overflow-wrap:anywhere">composer config --json --merge policy.advisories.ignore-id '{"PKSA-xxxx": "why"}'</code> Composer still stops at every other one.</span></li>
                </ul>
                @else
                <ul class="fwa-checks">
                    <li><span class="fwa-check is-ok">✓</span><span>Every release is signed: this site only installs one that checks out with Forumwright’s key.</span></li>
                    <li><span class="fwa-check is-ok">✓</span><span>Your uploads and settings are never touched. An extension that doesn’t fit the new version is turned off; its data stays.</span></li>
                    <li><span class="fwa-check is-ok">✓</span><span>The database is backed up first, and put back if the update’s changes fail (see <a href="{{ \Forumwright\Admin\Pages\BackupsAdmin::getUrl() }}">Backups</a>).</span></li>
                    <li><span class="fwa-check is-ok">✓</span><span>If the new version doesn’t start, the previous one is put back by itself.</span></li>
                    <li><span class="fwa-check is-ok">✓</span><span>The previous version is kept, so you can undo an update.</span></li>
                </ul>
                @endif
            </x-filament::section>
            @if (in_array($last, ['done', 'rolled_back', 'failed', 'undone'], true))
                <x-filament::section>
                    <x-slot name="heading">Last update</x-slot>
                    @if ($last === 'done')
                        <p class="fwa-note">{{ $state['from'] }} → {{ $state['to'] }}, {{ $when($state['finished_at'] ?? null) }}.</p>
                        @if (! empty($state['undo_failed']))<p class="fwa-note fwa-bad">The undo didn’t work: {{ $state['undo_failed'] }} Nothing was changed.</p>@endif
                        @if (\Forumwright\Update\Updater::canUndo())
                            <div class="fwa-actions" style="margin-top:10px"><x-filament::button color="gray" outlined wire:click="undo" data-fw-confirm="Put {{ $state['from'] }} back? Database changes the update made stay (they’re made to work with older versions)." data-fw-confirm-ok="Undo the update">Undo this update</x-filament::button></div>
                        @endif
                    @elseif ($last === 'undone')
                        <p class="fwa-note">Undone: {{ $state['from'] }} is running again.</p>
                    @else
                        <p class="fwa-note fwa-bad">{{ $state['to'] ?? 'The update' }} didn’t go in: {{ $state['error'] ?? 'It stopped.' }} {{ $last === 'rolled_back' ? (empty($state['db_restored']) ? 'The previous version was put back.' : 'The previous version was put back, with the database from before the update ('.$state['db_restored'].').') : 'Nothing was changed.' }}</p>
                    @endif
                    @if (! empty($state['pages_left']))<p class="fwa-note">Some prepared pages of the other version couldn’t be removed. If a page shows an error, delete everything inside <code>storage/framework/views</code> (not the folder itself).</p>@endif
                </x-filament::section>
            @endif
        </div>
    </div>
</x-filament-panels::page>
