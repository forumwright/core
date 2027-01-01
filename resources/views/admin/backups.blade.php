<x-filament-panels::page>
    @php
        $mb = \Forumwright\Admin\Pages\BackupsAdmin::size(...);
        $why = ['manual' => 'Made by hand', 'nightly' => 'Nightly', 'before-update' => 'Before an update', 'before-restore' => 'Before a restore'];
    @endphp
    <x-forumwright::admin.hero :hero="$hero">
        <button type="button" class="fh-do" wire:click="backUp(true)" wire:loading.attr="disabled" wire:target="backUp"><span wire:loading.remove wire:target="backUp">Back up now</span><span wire:loading wire:target="backUp">Backing up…</span></button>
    </x-forumwright::admin.hero>
    <div class="fwa-cols">
        <div class="fwa-stack">
            @if ($restored)
                {{-- Whoever restored was signed out by it, so this waits here for them. --}}
                <x-filament::section>
                    <x-slot name="heading">Restored</x-slot>
                    <p class="fwa-note">{{ \Forumwright\Members\Zones::atSite($restored['finished_at'])->isoFormat('LLL') }}: {{ number_format($restored['rows']) }} {{ Str::plural('row', $restored['rows']) }} and {{ number_format($restored['files']) }} {{ Str::plural('file', $restored['files']) }} are back, from the backup of {{ \Forumwright\Members\Zones::atSite(\Forumwright\Backup\Backups::madeAt($restored['backup']))?->isoFormat('LLL') }}.@if ($restored['safety'] ?? null) What was here before is in your list, as “Before a restore”.@endif</p>
                    @if ($keyMissing)@include('forumwright::admin.old-key', ['restored' => true])@endif
                </x-filament::section>
            @elseif ($keyMissing)
                <x-filament::section>
                    <x-slot name="heading">What was saved can’t be read</x-slot>
                    @include('forumwright::admin.old-key', ['restored' => false])
                </x-filament::section>
            @endif

            @if ($strangers !== [])
                <x-filament::section>
                    <x-slot name="heading">{{ trans_choice('{1} A table that isn’t Forumwright’s|[2,*] Tables that aren’t Forumwright’s', count($strangers)) }}</x-slot>
                    <p class="fwa-note">{{ trans_choice('forumwright::admin.backup_strangers', count($strangers), ['tables' => implode(', ', $strangers)]) }} {{ __('forumwright::admin.backup_strangers_do') }}</p>
                    <label style="display:flex;gap:10px;align-items:center;margin-top:12px"><input type="checkbox" wire:model="oursToo"> {{ __('forumwright::admin.backup_ours_too') }}</label>
                    <p class="fwa-note" style="margin-top:4px">{{ __('forumwright::admin.backup_ours_too_help') }}</p>
                </x-filament::section>
            @endif

            <x-filament::section>
                <x-slot name="heading">Your backups</x-slot>
                @if ($backups === [])
                    <p class="fwa-note">Nightly backups start tonight once the cron job runs. Or make one now.</p>
                @else
                    <ul class="fwa-checks" style="display:flex;flex-direction:column;gap:12px">
                        @foreach ($backups as $b)
                            <li wire:key="bk-{{ $b['name'] }}" style="display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;justify-content:space-between">
                                <span style="min-width:0">
                                    @if ($b['reason'] === 'renamed')
                                    <strong style="display:block;overflow-wrap:anywhere">{{ $b['name'] }}</strong>
                                    @php($was = \Forumwright\Backup\Backups::firstName($b['name']))
                                    <span class="fwa-note">This backup was renamed. Give it back its first name, {{ $was ? '' : 'like ' }}<code style="overflow-wrap:anywhere">{{ $was ?? 'forumwright-20261222-181500-manual.zip' }}</code>, and it can be restored.</span>
                                    @elseif ($b['reason'] === 'broken')
                                    <strong style="display:block;overflow-wrap:anywhere">{{ $b['name'] }}</strong>
                                    <span class="fwa-note">This file can’t be opened, so nothing can be restored from it ({{ $mb($b['size']) }}). If you copied it here, the copy may have been cut off: delete it and copy it again.</span>
                                    @else
                                    <strong style="display:block">{{ \Forumwright\Members\Zones::atSite($b['created_at'])->isoFormat('LLL') }}</strong>
                                    <span class="fwa-note">{{ $why[$b['reason']] ?? ucfirst($b['reason']) }} · Forumwright {{ $b['version'] }} · {{ $mb($b['size']) }}{{ $b['files'] ? ' · '.number_format($b['files']).' '.Str::plural('file', $b['files']) : ' · database only' }}</span>
                                    @endif
                                </span>
                                @if ($b['reason'] !== 'renamed')<span class="fwa-actions" style="margin:0">
                                    @if ($b['reason'] !== 'broken')
                                    <x-filament::button tag="a" size="sm" color="gray" :href="$b['download']">Download</x-filament::button>
                                    <x-filament::button size="sm" color="warning" wire:click="restore('{{ $b['name'] }}')" data-fw-confirm-danger data-fw-confirm="Restore this backup from {{ $b['created_at']->diffForHumans() }}? Everything posted since is replaced. The site shows a short ‘back in a moment’ page while it runs, and what’s here now is backed up first." data-fw-confirm-ok="Restore">Restore</x-filament::button>
                                    @endif
                                    <x-filament::button size="sm" color="danger" outlined wire:click="remove('{{ $b['name'] }}')" data-fw-confirm-danger data-fw-confirm="Delete this backup for good?" data-fw-confirm-ok="Delete">Delete</x-filament::button>
                                </span>@endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="fwa-note" style="margin-top:14px">{{ __('forumwright::admin.restore_own_only') }}</p>
                @endif
            </x-filament::section>
        </div>

        <div class="fwa-stack">
            <x-filament::section>
                <x-slot name="heading">Nightly backups</x-slot>
                <form wire:submit="saveSettings" class="fwa-stack" style="gap:12px">
                    <label style="display:flex;gap:10px;align-items:center"><input type="checkbox" wire:model="nightly"> Back up every night</label>
                    <label style="display:flex;gap:10px;align-items:center"><input type="checkbox" wire:model="nightlyFiles"> Include uploads (pictures, avatars, course files)</label>
                    <label style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">Keep the last <input type="number" min="1" max="60" wire:model="keep" aria-label="Nights to keep" class="fwa-num"> nights</label>
                    <div><x-filament::button type="submit" size="sm">Save</x-filament::button></div>
                </form>
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">Keeping them safe</x-slot>
                <ul class="fwa-checks">
                    <li><span class="fwa-check is-ok">✓</span><span>Backups are kept outside the website, in <code>{{ str_replace(base_path().'/', '', $path) }}</code>, and only owners can download them.</span></li>
                    <li><span class="fwa-check is-ok">✓</span><span>A backup holds everything, member emails and password hashes included. Store downloads somewhere private.</span></li>
                    <li><span class="fwa-check">!</span><span>Of your extensions it has the data, the list and the versions, not the code. After a restore on another server, Admin → Extensions offers to install them again. Keep a copy of any you put in the “extensions” folder yourself.</span></li>
                    <li><span class="fwa-check is-ok">✓</span><span>Keep a copy off this server too: download one now and then, or copy the folder with your host’s backup tool.</span></li>
                </ul>
                @if (! $keyMissing)<p class="fwa-note" style="margin-top:12px">Moving to a new server? Install Forumwright there, copy a backup across, and run <code>php artisan forumwright:restore /path/to/backup.zip</code>. <b>Then copy the <code>APP_KEY</code> line from the old site’s <code>.env</code> file into the new one</b>, over the line that’s there. It isn’t in the backup, and without it nobody can sign in with their authenticator app, and saved passwords for email and other services can’t be read.</p>@endif
                @if ($onlyPasskeys)<p class="fwa-note" style="margin-top:12px"><b>Moving to another domain?</b> Passkeys work only on the address they were made for{{ $passkeysOn === null ? '' : ': here that’s '.$passkeysOn.' and everything under it' }}. {{ $onlyPasskeys === 1 ? '1 member has' : number_format($onlyPasskeys).' members have' }} passkeys and no authenticator app: on the new address they sign in with their password and a recovery code. Tell them before you move, and make sure you have your own recovery codes or an authenticator app. Someone who has neither can’t get in afterward until you reset their two-factor sign-in, on their page under Members. A new server with the same domain changes nothing.</p>@endif
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
