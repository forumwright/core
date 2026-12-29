@php $s ??= null; @endphp
<form wire:submit="saveSection" class="fwa-kb-edit">
    <div class="fwa-grid">
        <div class="fwa-field"><label for="kbs-name">Name</label><input id="kbs-name" type="text" wire:model="form.name" maxlength="80">@error('form.name')<p class="fwa-error">{{ $message }}</p>@enderror</div>
        <div class="fwa-field"><label for="kbs-level">Who can read it</label><select id="kbs-level" wire:model="form.level">@foreach ($levels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><p class="fwa-muted" style="margin:4px 0 0;font-size:13px">Staff can moderate posts, admins can manage roles. People who can manage the knowledge base see every section here.</p></div>
        <div class="fwa-field"><label for="kbs-parent">Inside</label><select id="kbs-parent" wire:model="form.parent_id"><option value="">Nothing: on the home page</option>@foreach ($sections->whereNull('parent_id') as $p)@if ($p->id !== $s?->id)<option value="{{ $p->id }}">{{ $p->name }}</option>@endif @endforeach</select>@error('form.parent_id')<p class="fwa-error">{{ $message }}</p>@enderror</div>
        <div class="fwa-field" style="grid-column:1/-1"><label for="kbs-desc">What’s in it</label><input id="kbs-desc" type="text" wire:model="form.description" maxlength="200"></div>
    </div>
    @php $above = ($form['parent_id'] ?? '') === '' ? null : $sections->get((int) $form['parent_id']); @endphp
    <div style="margin-top:16px">
        <label style="display:flex;align-items:center;gap:12px;min-height:44px;cursor:pointer;font-weight:600"><input type="checkbox" role="switch" class="fwa-kb-switch" wire:model.live="form.comes_last" aria-describedby="kbs-last-help">Comes last in search</label>
        <p id="kbs-last-help" class="fwa-muted" style="margin:2px 0 0;font-size:13px">For articles most people don’t need, such as guides for developers. People still find them, below the others. The AI helper leaves them out.@if ($above?->comes_last && ! $form['comes_last']) <b>It already comes last, because {{ $above->name }} does.</b>@endif</p>
        @if ($form['comes_last'])
            <div class="fwa-field" style="margin-top:12px"><label for="kbs-words">Unless someone uses one of these words</label><textarea id="kbs-words" rows="3" wire:model="form.lift_words" aria-describedby="kbs-words-help" placeholder="extend.php, build an extension"></textarea>
                <p id="kbs-words-help" class="fwa-muted" style="margin:4px 0 0;font-size:13px">Separate words and phrases with commas. Use the ones your readers use, in every language they write in. The start of a word is enough, but it has to be spelled right.</p>@error('form.lift_words')<p class="fwa-error" role="alert">{{ $message }}</p>@enderror</div>
            @if ($tags !== [])
                @php $silent = array_filter($tags, fn (array $t): bool => ! $t['helper'] && in_array((string) $t['id'], array_map(strval(...), $form['counts_in']), true)); @endphp
                <fieldset style="margin:14px 0 0;padding:0;border:0;min-width:0" aria-describedby="kbs-tags-help">
                    <legend style="font-weight:600;font-size:13px;padding:0">Also counts in these tags</legend>
                    <p id="kbs-tags-help" class="fwa-muted" style="margin:2px 0 6px;font-size:13px">In a discussion with one of these tags, or a tag inside it, the AI helper uses these articles like any other, commands too. Pick the place where your developers ask. Everywhere else it needs one of the words.</p>
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(200px,100%),1fr));gap:0 14px;max-height:242px;overflow-y:auto">
                        @foreach ($tags as $t)<label wire:key="kbs-tag-{{ $t['id'] }}" style="display:flex;align-items:center;gap:10px;min-height:44px;min-width:0;cursor:pointer"><input type="checkbox" value="{{ $t['id'] }}" wire:model.live="form.counts_in" style="width:18px;height:18px;min-height:0;flex:none"><span style="min-width:0;overflow-wrap:anywhere">{{ $t['name'] }}</span></label>@endforeach
                    </div>
                    @if ($helps && $silent !== [])<p class="fwa-muted" role="status" style="margin:6px 0 0;font-size:13px"><b>The AI helper doesn’t answer in {{ \Illuminate\Support\Arr::join(array_column($silent, 'name'), ', ', ' and ') }}.</b> Switch it on there in <a href="{{ \Forumwright\Admin\Pages\HelperAdmin::getUrl(['tab' => 'places']) }}" style="font-weight:600;text-decoration:underline">AI helper → Where it answers</a>. It only answers in tags that everyone can read.</p>@endif
                </fieldset>
            @endif
        @endif
    </div>
    <p style="margin:14px 0 6px;font-weight:600;font-size:13px">Color</p>
    <div class="fwa-kb-pick">@foreach (\Forumwright\Knowledge\Sections::COLORS as $i => $c)<button type="button" wire:click="$set('form.color', '{{ $c }}')" aria-pressed="{{ $form['color'] === $c ? 'true' : 'false' }}" aria-label="Color {{ $i + 1 }}" style="background:{{ $c }}"></button>@endforeach</div>
    <p style="margin:14px 0 6px;font-weight:600;font-size:13px">Picture</p>
    <div class="fwa-kb-pick">@foreach (\Forumwright\Knowledge\Sections::ICONS as $i)<button type="button" wire:click="$set('form.icon', '{{ $i }}')" aria-pressed="{{ $form['icon'] === $i ? 'true' : 'false' }}" aria-label="{{ ucfirst($i) }}">{{ $icon($i, 21) }}</button>@endforeach</div>
    @if ($s && $inSection->isNotEmpty())
        <p style="margin:16px 0 2px;font-weight:600;font-size:13px">Articles, in the order readers see them</p>
        @foreach ($inSection as $a)
            <div class="fwa-kb-line" wire:key="in-{{ $a->id }}"><span><a href="{{ route('forumwright.kb.edit', $a->id) }}" style="font-weight:600">{{ $a->title ?: 'No title yet' }}</a>@if (! $a->published_at) <span class="fwa-muted">Draft</span>@endif</span>
                <button type="button" class="fwa-kb-round" wire:click="moveArticle({{ $a->id }}, -1)" aria-label="Move {{ $a->title }} up" @disabled($loop->first)><x-filament::icon icon="heroicon-m-chevron-up" style="width:18px;height:18px" /></button>
                <button type="button" class="fwa-kb-round" wire:click="moveArticle({{ $a->id }}, 1)" aria-label="Move {{ $a->title }} down" @disabled($loop->last)><x-filament::icon icon="heroicon-m-chevron-down" style="width:18px;height:18px" /></button></div>
        @endforeach
    @endif
    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:16px">
        <x-filament::button type="submit" size="lg">{{ $s ? 'Save section' : 'Add section' }}</x-filament::button>
        <x-filament::button color="gray" size="lg" wire:click="edit({{ (int) $editing }})">Cancel</x-filament::button>
        @if ($s)<x-filament::button color="danger" outlined size="lg" wire:click="deleteSection" data-fw-confirm-danger data-fw-confirm="Delete the {{ $s->name }} section?" data-fw-confirm-ok="Delete section">Delete</x-filament::button>@endif
    </div>
</form>
