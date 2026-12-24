{{-- An APP_KEY that this site's data wasn't saved with: what helps, and the way on without it. $restored: it came with a backup. --}}
@php $docker = (bool) config('forumwright.db_preset'); @endphp
@if ($restored)
<p class="fwa-note" style="margin-top:8px"><b>Still to do:</b> this backup was made with another <code>APP_KEY</code>, so what was saved with it can’t be read here. Don’t put the old key in place of the new one: whoever set up a new authenticator app since would be locked out.</p>
@else
<p class="fwa-note" style="margin-top:8px"><b>Still to do:</b> passwords, keys and authenticator apps were saved with another <code>APP_KEY</code> than the one in this site’s <code>.env</code> file, so they can’t be read. That happens when the file was lost and made again. Don’t put the old key in place of the new one: whoever set up a new authenticator app since would be locked out.</p>
@endif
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
    <li>Posts don’t reach the fediverse{{ $pro ? ', and push notifications aren’t sent' : '' }}, until the site makes new keys. The button does that.{{ $pro ? ' After it, members turn push notifications on again on each of their devices.' : '' }}</li>
</ul>
@if (\Forumwright\Admin\Pages\BackupsAdmin::canAccess())
<div class="fwa-actions" style="margin-top:16px"><x-filament::button size="sm" color="gray" wire:click="oldKeyGone" data-fw-confirm-danger data-fw-confirm="Is the old key gone for good? The fediverse keys that can’t be read are deleted, and new ones are made. Other servers fetch those by themselves, most of them at once.{{ $pro ? ' The push keys go too, with every device signed up for push notifications: members turn them on again in their settings.' : '' }} This can’t be undone, not even with the old key." data-fw-confirm-ok="Make new keys">The old key is gone</x-filament::button></div>
@else
<p class="fwa-note" style="margin-top:12px">Only the site’s owner can press it: it’s in Admin → Backups and here.</p>
@endif
