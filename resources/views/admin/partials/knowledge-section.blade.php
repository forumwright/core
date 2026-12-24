@php $s ??= null; @endphp
<form wire:submit="saveSection" class="fwa-kb-edit">
    <div class="fwa-grid">
        <div class="fwa-field"><label for="kbs-name">Name</label><input id="kbs-name" type="text" wire:model="form.name" maxlength="80">@error('form.name')<p class="fwa-error">{{ $message }}</p>@enderror</div>
        <div class="fwa-field"><label for="kbs-level">Who can read it</label><select id="kbs-level" wire:model="form.level">@foreach ($levels as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><p class="fwa-muted" style="margin:4px 0 0;font-size:13px">Staff can moderate posts, admins can manage roles. People who can manage the knowledge base see every section here.</p></div>
        <div class="fwa-field"><label for="kbs-parent">Inside</label><select id="kbs-parent" wire:model="form.parent_id"><option value="">Nothing: on the home page</option>@foreach ($sections->whereNull('parent_id') as $p)@if ($p->id !== $s?->id)<option value="{{ $p->id }}">{{ $p->name }}</option>@endif @endforeach</select>@error('form.parent_id')<p class="fwa-error">{{ $message }}</p>@enderror</div>
        <div class="fwa-field" style="grid-column:1/-1"><label for="kbs-desc">What’s in it</label><input id="kbs-desc" type="text" wire:model="form.description" maxlength="200"></div>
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
