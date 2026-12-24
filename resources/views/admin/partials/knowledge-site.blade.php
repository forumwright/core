<form wire:submit="saveSite" style="display:grid;gap:16px">
    <section class="fwa-card fwa-kb-card fwa-pad">
        <h2 class="fwa-h" style="font-size:18px">For readers</h2>
        <div class="fwa-field" style="margin-top:12px"><label for="kb-name">Name in the menu</label><input id="kb-name" type="text" wire:model="site.name" maxlength="40" placeholder="Knowledge base">@error('site.name')<p class="fwa-error">{{ $message }}</p>@enderror</div>
        <label style="display:flex;align-items:center;gap:12px;min-height:56px;margin-top:8px;cursor:pointer"><span style="flex:1"><b>Was this helpful?</b><br><span class="fwa-muted">Under every article</span></span><input type="checkbox" role="switch" wire:model="site.helpful" class="fwa-kb-switch"></label>
    </section>
    <section class="fwa-card fwa-pad">
        <h2 class="fwa-h" style="font-size:18px">On the home page</h2>
        <div class="fwa-field" style="margin-top:12px"><label for="kb-words">Often looked for</label><textarea id="kb-words" rows="2" wire:model="site.words"></textarea><p class="fwa-muted" style="margin:4px 0 0">You pick these, up to five. Put commas between them.</p></div>
        <details class="fwa-kb-path" wire:ignore.self style="margin-top:12px" @if ($path === []) open @endif>
        <summary><span style="flex:1;min-width:0"><b>{{ $site['path_title'] ?: 'Up and running' }}</b><br><span class="fwa-muted">Your starting path, {{ trans_choice(':count article|:count articles', count($path), ['count' => count($path)]) }}</span></span><span class="fwa-kb-round" aria-hidden="true">{{ $icon('edit') }}</span></summary>
        <div class="fwa-field" style="margin-top:8px"><label for="kb-path">Its title</label><input id="kb-path" type="text" wire:model="site.path_title" maxlength="80" placeholder="Up and running"></div>
        @foreach ($path as $at => $id)
            <div class="fwa-kb-line" wire:key="path-{{ $id }}"><span>{{ $at + 1 }}. {{ $published[$id] ?? 'An article that isn’t published' }}</span>
                <button type="button" class="fwa-kb-round" wire:click="movePath({{ $at }}, -1)" aria-label="Move step {{ $at + 1 }} up" @disabled($loop->first)><x-filament::icon icon="heroicon-m-chevron-up" style="width:18px;height:18px" /></button>
                <button type="button" class="fwa-kb-round" wire:click="dropFromPath({{ $at }})" aria-label="Take step {{ $at + 1 }} off the path">{{ $icon('x', 16) }}</button></div>
        @endforeach
        @if (count($path) < 7)
            <div class="fwa-field" style="margin-top:8px"><label for="kb-add">Add an article to it</label><select id="kb-add" wire:model.live="addToPath"><option value="">Pick an article</option>@foreach ($published as $id => $title)@if (! in_array($id, $path, true))<option value="{{ $id }}">{{ $title }}</option>@endif @endforeach</select><p class="fwa-muted" style="margin:4px 0 0">Two to seven articles for someone new, in order. It shows once there are two.</p></div>
        @endif
        </details>
        <div class="fwa-field" style="margin-top:14px"><label for="kb-check">Articles are checked on</label><select id="kb-check" wire:model.live="site.check"><option value="off">Nothing: don’t show it</option><option value="site">This site’s version ({{ $siteVersion }})</option><option value="own">A version I type</option></select>@if ($site['check'] === 'site')<p class="fwa-muted" style="margin:4px 0 0">Readers can see which version you run.</p>@endif</div>
        @if ($site['check'] === 'own')<div class="fwa-field" style="margin-top:8px"><label for="kb-version">The version now</label><input id="kb-version" type="text" wire:model="site.check_version" maxlength="40">@error('site.check_version')<p class="fwa-error">{{ $message }}</p>@enderror</div>@endif
    </section>
    <div><x-filament::button type="submit" size="lg">Save</x-filament::button></div>
</form>
