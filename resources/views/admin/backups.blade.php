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
                    <p class="fwa-note">{{ \Illuminate\Support\Carbon::createFromTimestamp($restored['finished_at'], config('app.timezone'))->isoFormat('LLL') }}: {{ number_format($restored['rows']) }} rows and {{ number_format($restored['files']) }} files are back, from the backup of {{ \Forumwright\Backup\Backups::madeAt($restored['backup'])?->timezone(config('app.timezone'))->isoFormat('LLL') }}.@if ($restored['safety'] ?? null) What was here before is in your list, as “Before a restore”.@endif</p>
                    @if ($keyMissing)
                        @php $docker = (bool) config('forumwright.db_preset'); @endphp
                        <p class="fwa-note" style="margin-top:8px"><b>Still to do:</b> this backup was made with another <code>APP_KEY</code>, so what was saved with it can’t be read here. Don’t put the old key in place of the new one: whoever set up a new authenticator app since would be locked out.</p>
                        <p class="fwa-note" style="margin-top:12px"><b>If you have the old site’s <code>.env</code> file,</b> put its key beside the new one. Then everything can be read again, and this note goes away.</p>
                        <ol class="fwa-note" style="margin:6px 0 0;padding-inline-start:20px;list-style:decimal">
                            @if ($docker)
                                <li>On the server, in the folder with <code>compose.yaml</code>, run this. Then paste the whole old key, <code>base64:</code> included, and press Enter: <code style="overflow-wrap:anywhere">docker compose exec app sh -c 'read -r K; printf "\nAPP_PREVIOUS_KEYS=%s\n" "$K" >> storage/.env'</code></li>
                                <li>Restart the site, so all of it knows the key: <code>docker compose restart app queue scheduler</code></li>
                            @else
                                <li>Open this site’s <code>.env</code> file.</li>
                                <li>Add a line of its own: <code>APP_PREVIOUS_KEYS=</code> and right after it the whole old key, with <code>base64:</code> at its start.</li>
                            @endif
                            @if (! $docker && app()->configurationIsCached())<li>Delete the file <code>bootstrap/cache/config.php</code>. It’s made again when it’s needed.</li>@endif
                        </ol>
                        <p class="fwa-note" style="margin-top:12px"><b>If the old key is gone,</b> this is what’s left:</p>
                        <ul class="fwa-note" style="margin:6px 0 0;padding-inline-start:20px;list-style:disc">
                            <li>Enter the email password again, and the one for the mailbox replies come in to, in Email.</li>
                            @if (app(\Forumwright\Helper\Setup::class)->hasKey())<li>Enter the AI company’s key again, in AI helper.</li>@endif
                            @if ($pro)<li>The same goes for the Stripe keys in Payments, the password in Search and the bots’ tokens in Networks.</li>@endif
                            <li>Other members with an authenticator app can’t sign in until you run <code>php artisan forumwright:reset-authenticator</code> with their email address.</li>
                            <li>Posts don’t reach the fediverse{{ $pro ? ', and push notifications aren’t sent' : '' }}, until the site makes new keys. The button does that.</li>
                        </ul>
                        <div class="fwa-actions" style="margin-top:16px"><x-filament::button size="sm" color="gray" wire:click="oldKeyGone" data-fw-confirm-danger data-fw-confirm="Is the old key gone for good? The fediverse keys that can’t be read are deleted, and new ones are made. Other servers fetch those by themselves, most of them at once.{{ $pro ? ' The push keys go too, with every device signed up for push notifications: members turn them on again in their settings.' : '' }} This can’t be undone, not even with the old key." data-fw-confirm-ok="Make new keys">The old key is gone</x-filament::button></div>
                    @endif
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
                                    <strong style="display:block">{{ $b['created_at']->timezone(config('app.timezone'))->isoFormat('LLL') }}</strong>
                                    <span class="fwa-note">{{ $why[$b['reason']] ?? ucfirst($b['reason']) }} · Forumwright {{ $b['version'] }} · {{ $mb($b['size']) }}{{ $b['files'] ? ' · '.number_format($b['files']).' files' : ' · database only' }}</span>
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
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
