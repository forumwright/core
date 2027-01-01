<x-filament-panels::page>
    <style>
        .fwp{color:var(--gray-950);font-size:15px}.dark .fwp{color:#fff}.fwp p{margin:0}.fwp-bad{color:var(--danger-700);font-weight:600}.dark .fwp-bad{color:var(--danger-400)}.fwp-m{color:var(--gray-600)}.dark .fwp-m{color:var(--gray-400)}
        .fwp-card{background:#fff;border-radius:22px;box-shadow:0 26px 60px -26px rgba(20,35,70,.35),0 0 0 1px var(--gray-200);overflow:hidden}.dark .fwp-card{background:var(--gray-900);box-shadow:0 0 0 1px color-mix(in oklab,#fff 12%,transparent)}
        .fwp-row{display:grid;grid-template-columns:112px minmax(0,1fr) 210px 110px 112px;gap:18px;align-items:center;padding:16px 22px;border-top:1px solid var(--gray-200)}.dark .fwp-row{border-color:color-mix(in oklab,#fff 10%,transparent)}.fwp-row:first-child{border-top:0}
        .fwp-row.is-head{padding-block:14px;font-weight:600;font-size:14px}.fwp-pic{display:grid;place-items:center;height:70px;border-radius:12px;overflow:hidden;background:var(--b,var(--gray-100));font-weight:800;font-size:24px;color:var(--gray-600)}.fwp-pic img{width:100%;height:100%;object-fit:cover}
        .fwp-name{display:flex;flex-wrap:wrap;align-items:center;gap:4px 9px;font-size:17px;font-weight:700;overflow-wrap:anywhere}.fwp-chip{background:color-mix(in oklab,var(--primary-500) 14%,transparent);color:var(--primary-700);font-size:13px;font-weight:700;border-radius:8px;padding:3px 9px}.dark .fwp-chip{color:var(--primary-300)}
        .fwp-st{display:inline-flex;align-items:center;gap:8px;font-weight:600}.fwp-st i{width:9px;height:9px;border-radius:50%;flex:none}
        .fwp-sw{width:52px;height:44px;border:0;background:none;padding:0;cursor:pointer;display:grid;place-items:center}.fwp-sw i{display:block;width:46px;height:27px;border-radius:99px;background:#7d889c;position:relative}.fwp-sw i::after{content:"";position:absolute;top:3px;inset-inline-start:3px;width:21px;height:21px;border-radius:50%;background:#fff;transition:inset-inline-start .15s}.fwp-sw[aria-checked=true] i{background:var(--primary-600)}.fwp-sw[aria-checked=true] i::after{inset-inline-start:22px}
        .fwp-do{display:flex;gap:8px;align-items:center;justify-content:flex-end}
        .fwp-own{grid-column:1/-1!important;display:grid;gap:8px;padding:14px 16px;border-radius:14px;background:var(--gray-100)}.dark .fwp-own{background:color-mix(in oklab,#fff 6%,transparent)}.fwp-own>div{display:flex;flex-wrap:wrap;gap:10px;align-items:center}.fwp-own>div>:first-child{flex:1 1 240px}
        .fwp-picks{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:26px}.fwp-pick{padding:0;border:0;text-align:start;color:inherit;cursor:pointer}.fwp-pick[aria-pressed=true]{box-shadow:0 0 0 4px var(--primary-600)}.dark .fwp-pick[aria-pressed=true]{box-shadow:0 0 0 4px var(--primary-400)}.fwp-pick>img{display:block;width:100%;height:272px;object-fit:cover;object-position:0 0}.fwp-pick span{display:block;padding:16px 22px 18px}.fwp-pick b{display:block;font-size:19px}
        .fwp-foot{position:sticky;bottom:0;display:flex;flex-wrap:wrap;align-items:center;gap:12px 14px;padding:14px 22px;z-index:2}.fwp-foot p{flex:1 1 220px}
        .fwp :is(button,a):focus-visible{outline:3px solid var(--primary-500);outline-offset:2px}
        @media (max-width:900px){.fwp-row{grid-template-columns:84px minmax(0,1fr);gap:10px 14px;padding:16px}.fwp-row.is-head{display:none}.fwp-pic{height:60px}.fwp-row>:nth-child(n+3){grid-column:1/-1}.fwp-in::before{content:attr(data-l);font-weight:600}.fwp-in{display:flex;align-items:center;justify-content:space-between}.fwp-do{justify-content:flex-start}.fwp-picks{grid-template-columns:minmax(0,1fr);gap:16px}.fwp-pick>img{height:200px}}
    </style>
    <x-forumwright::admin.hero :hero="$hero">
        @if ($picking)<button type="button" class="fh-do" wire:click="pick(false)">Back</button>
        @elseif ($pro)<button type="button" class="fh-do" wire:click="pick(true)">New page</button>@endif
    </x-forumwright::admin.hero>
    <div class="fwp" style="display:grid;gap:22px">
        @if ($picking)
            <div style="display:flex;justify-content:flex-end"><x-filament::button color="gray" icon="heroicon-m-plus" wire:click="begin(true)">Start empty</x-filament::button></div>
            <div class="fwp-picks">
                @foreach ($finished as $key => $row)
                    <button type="button" class="fwp-card fwp-pick" aria-pressed="{{ $from === $key ? 'true' : 'false' }}" wire:click="$set('from', '{{ $key }}')"><img src="{{ $row['picture'] }}" alt="" width="1100" height="640"><span><b>{{ $row['name'] }}</b><span class="fwp-m" style="padding:0">{{ $row['line'] }}</span></span></button>
                @endforeach
            </div>
            <div class="fwp-card fwp-foot"><p>It opens as a draft. Nobody sees it until you publish.</p><x-filament::button size="xl" wire:click="begin">{{ 'Use the '.str_replace([' page', ' us'], '', \Illuminate\Support\Str::lower($finished[$from]['name'] ?? 'finished')).' page' }}</x-filament::button></div>
        @else
            <div class="fwp-card">
                <div class="fwp-row is-head fwp-m" aria-hidden="true"><span></span><span>Page</span><span>Status</span><span>In the menu</span><span></span></div>
                @foreach ($rows as ['page' => $row, 'picture' => $picture, 'address' => $address, 'broken' => $broken, 'has' => $has, 'menu' => $menu, 'title' => $title, 'own' => $own])
                    <div class="fwp-row" wire:key="page-{{ $row->id }}">
                        <span class="fwp-pic" @isset($row->look['bg']) style="--b:{{ $row->look['bg'] }}" @endisset aria-hidden="true">@if ($picture)<img src="{{ $picture }}" alt="" loading="lazy">@else{{ mb_strtoupper(mb_substr($title, 0, 1)) }}@endif</span>
                        <div style="min-width:0"><p class="fwp-name">{{ $title }}@if ($row->isHome())<span class="fwp-chip">Front page</span>@endif</p>@if ($broken !== '')<p class="fwp-bad">Can’t be drawn right now: {{ $broken }}. Visitors see how it looked before, or the page without it.</p>@endif
@if ($has !== null)<p class="fwp-bad">{{ $has === 'Forumwright' ? 'Forumwright itself uses this address now' : 'The extension “'.$has.'” has this address now' }}, so nobody sees this page.@if ($row->isLive() && $menu !== null) Its link in the menu leads there, too.@endif <a href="{{ route('forumwright.pages.edit', $row) }}#publish" style="text-decoration:underline">Give it another address</a></p>@endif<p class="fwp-m" style="overflow-wrap:anywhere">@if ($row->isLive())<a href="{{ $row->url() }}" target="_blank" rel="noopener" style="text-decoration:underline">{{ $own !== null ? preg_replace('~^https?://~', '', $own) : $address }}</a>@else{{ $address }}@endif</p></div>
                        @php [$dot, $words] = match (true) {
                            $row->publish_at !== null => ['#2b59c3', $row->isLive() ? 'Published. New version ' : 'Goes live '], $row->isLive() => ['#22a35a', $row->audience === 'everyone' ? 'Published' : ($row->audience === 'members' ? 'Published for members' : 'Published for a group')], default => ['#d9902b', 'Draft'],
                        }; @endphp
                        <span class="fwp-st"><i style="background:{{ $dot }}"></i><span>{{ $words }}@if ($row->publish_at){{-- in the viewer's own time, like the editor --}}<time wire:ignore wire:key="when-{{ $row->id }}-{{ $row->publish_at->getTimestamp() }}" datetime="{{ $row->publish_at->toIso8601String() }}" x-data x-init="$el.textContent = new Date($el.dateTime).toLocaleString(document.documentElement.lang || undefined, { month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' })">{{ $row->publish_at->timezone(config('app.timezone'))->format('F j, g:i A T') }}</time>@endif</span></span>
                        <span class="fwp-in" data-l="In the menu">@if ($row->isHome())<span class="fwp-m">Your logo</span>@else<button type="button" class="fwp-sw" role="switch" aria-label="Show {{ $row->title }} in the menu" aria-checked="{{ $menu !== null ? 'true' : 'false' }}" wire:click="showInMenu({{ $row->id }}, {{ $menu !== null ? 'false' : 'true' }})"><i></i></button>@if ((string) $menu !== '')<a class="fwp-m" href="{{ \Forumwright\Admin\Pages\MenuAdmin::getUrl() }}">Under {{ $menu }}</a>@endif
@endif</span>
                        <div class="fwp-do">
                            <x-filament::button tag="a" color="gray" :href="route('forumwright.pages.edit', $row)">Edit</x-filament::button>
                            @if ($owner && ! $row->isHome() && ($own !== null || ($pro && $row->isLive() && $row->audience === 'everyone')))<x-filament::icon-button icon="heroicon-m-globe-alt" :color="$own !== null ? 'primary' : 'gray'" size="lg" label="An address of its own for {{ $title }}" aria-expanded="{{ $this->addressing === $row->id ? 'true' : 'false' }}" wire:click="openAddress({{ $this->addressing === $row->id ? 'null' : $row->id }})" />@endif
                            @if ($row->isLive())<x-filament::icon-button icon="heroicon-m-eye-slash" color="gray" size="lg" label="Take {{ $row->title }} down" wire:click="takeDown({{ $row->id }})" wire:confirm="Take this page down? Visitors stop seeing it at once. It stays here as a draft." />
                            @elseif (! $row->isHome())<x-filament::icon-button icon="heroicon-m-trash" color="gray" size="lg" label="Delete {{ $row->title }}" wire:click="remove({{ $row->id }})" wire:confirm="Delete this page and all its versions? This can’t be undone." />@endif
                        </div>
                        @if ($owner && $this->addressing === $row->id)
                            <form class="fwp-own" wire:submit="saveAddress">
                                <label for="fwp-own-{{ $row->id }}"><b>An address of its own</b></label>
                                <p class="fwp-m">The front page of a site, like example.com, or a page behind it, like example.com/about. People who open the address see this page, with your community’s menu and footer. Members who are signed in at {{ parse_url(url('/'), PHP_URL_HOST) }} see their own menu there, if both addresses end the same. Let the address lead to this server first, and only use one that’s yours.</p>
                                <div><x-filament::input.wrapper :valid="! $errors->has('address')"><x-filament::input id="fwp-own-{{ $row->id }}" type="text" inputmode="url" autocapitalize="none" spellcheck="false" placeholder="example.com" wire:model="address" /></x-filament::input.wrapper></div>
                                @error('address')<p class="fwp-bad" role="alert">{{ $message }}</p>@enderror
                                @if ($own !== null)<p class="fwp-m">Leave it empty to take the address away.</p>@endif
                                <label for="fwp-privacy-{{ $row->id }}" style="margin-top:14px"><b>Its privacy page</b></label>
                                <p class="fwp-m">Does that site have a privacy page of its own? Then “Privacy” in the footer of all its pages leads there. Leave it empty, and it leads to your community’s.</p>
                                <div><x-filament::input.wrapper :valid="! $errors->has('privacy')"><x-filament::input id="fwp-privacy-{{ $row->id }}" type="text" inputmode="url" autocapitalize="none" spellcheck="false" placeholder="/privacy" wire:model="privacy" /></x-filament::input.wrapper></div>
                                @error('privacy')<p class="fwp-bad" role="alert">{{ $message }}</p>@enderror
                                <div style="margin-top:14px"><x-filament::button type="submit" style="flex:none">Save</x-filament::button></div>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
