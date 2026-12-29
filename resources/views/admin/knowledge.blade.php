@php
    $icon = fn (string $name, int $size = 18) => view('forumwright::knowledge.partials.icon', compact('name', 'size'));
    $levels = ['everyone' => 'Everyone', 'members' => 'Members', 'staff' => 'Staff', 'admins' => 'Admins'];
@endphp
<x-filament-panels::page>
    <div class="fwa fwa-kb">
        <style>
            .fwa-kb>.fh{margin-bottom:20px}
            .fwa-kb-top{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between}
            .fwa-tabs{display:flex;flex-wrap:wrap;gap:8px}
            .fwa-tabs button{min-height:44px;padding:0 18px;border-radius:999px;border:1px solid var(--fwa-line);background:var(--fwa-card);color:var(--fwa-text);font-weight:700;cursor:pointer}
            .fwa-tabs button[aria-selected=true]{background:#1c2330;border-color:#1c2330;color:#fff}
            .dark .fwa-tabs button[aria-selected=true]{background:#fff;border-color:#fff;color:#1c2330}
            .fwa-kb-card{box-shadow:0 18px 36px -24px rgb(15 26 46/.4)}
            .fwa-kb-row{display:flex;align-items:center;gap:14px;padding:12px 16px;border-top:1px solid var(--fwa-line)}
            .fwa-kb-tile{width:44px;height:44px;border-radius:13px;display:grid;place-items:center;color:#fff;flex:none}
            .fwa-kb-grip{width:32px;height:44px;display:grid;place-items:center;color:var(--fwa-muted);cursor:grab;flex:none;touch-action:none}
            .fwa-kb-round{width:44px;height:44px;border-radius:50%;border:1px solid var(--fwa-line);background:var(--fwa-card);color:var(--fwa-text);display:grid;place-items:center;cursor:pointer;flex:none}
            .fwa-kb-round:hover{background:var(--fwa-soft)}.fwa-kb-round[disabled]{opacity:.35;cursor:default}
            .fwa-kb-pick{display:flex;flex-wrap:wrap;gap:8px}
            .fwa-kb-pick button{width:44px;height:44px;border-radius:12px;border:1px solid var(--fwa-line);background:var(--fwa-card);color:var(--fwa-text);display:grid;place-items:center;cursor:pointer}
            .fwa-kb-pick button[aria-pressed=true]{outline:3px solid var(--primary-500);outline-offset:2px}
            .fwa-kb-edit{padding:16px 18px;border-top:1px solid var(--fwa-line);background:var(--fwa-soft)}
            .fwa-kb input[type=text],.fwa-kb select{min-height:44px}
            .fwa-kb-line{display:flex;align-items:center;gap:8px;min-height:48px}
            .fwa-kb-line>span:first-child{flex:1;min-width:0;overflow-wrap:anywhere}
            .fwa-kb .fwa-chip svg{color:var(--primary-600)}.dark .fwa-kb .fwa-chip svg{color:var(--primary-400)}
            .fwa-kb-who{display:none}
            @media(max-width:640px){.fwa-kb-row{gap:10px;padding-inline:12px}.fwa-kb-row .fwa-chip{display:none}.fwa-kb-who{display:inline}.fwa-kb-grip{width:24px}}
            .fwa-kb-switch{appearance:none;flex:none;width:48px;height:28px;border-radius:999px;background:#7a8597;position:relative;cursor:pointer;transition:background .15s}
            .fwa-kb-switch::before{content:"";position:absolute;inset-block-start:3px;inset-inline-start:3px;width:22px;height:22px;border-radius:50%;background:#fff;transition:inset-inline-start .15s}
            .fwa-kb-switch:checked{background:var(--primary-600)}.fwa-kb-switch:checked::before{inset-inline-start:23px}
            .fwa-kb-switch:focus-visible{outline:3px solid var(--primary-500);outline-offset:2px}
            .fwa-kb-path summary{display:flex;align-items:center;gap:12px;min-height:56px;list-style:none;cursor:pointer}.fwa-kb-path summary::-webkit-details-marker{display:none}
        </style>
        <x-forumwright::admin.hero :hero="$hero"><a class="fh-do" href="{{ route('forumwright.kb.write') }}">Write an article</a></x-forumwright::admin.hero>
        <div class="fwa-kb-top">
            <div class="fwa-tabs" role="tablist" aria-label="Knowledge base">
                @foreach (['sections' => 'Sections', 'feedback' => 'Feedback', 'settings' => 'Settings'] as $key => $label)<button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="open('{{ $key }}')">{{ $label }}</button>@endforeach
            </div>
        </div>

        @if ($attention->isNotEmpty())
            <section class="fwa-card fwa-kb-card" style="margin-top:20px">
                <h2 class="fwa-h fwa-pad" style="font-size:18px">Needs attention</h2>
                @foreach ($attention as $a)
                    <div class="fwa-kb-row" wire:key="need-{{ $a->id }}"><span class="fwa-kb-tile" style="background:#b45309">{{ $icon('warn', 21) }}</span>
                        <div style="flex:1;min-width:0"><b>{{ $a->title ?: 'No title yet' }}</b><p class="fwa-muted" style="margin:2px 0 0">{{ $a->attention === 'erased' ? 'Out of view. Someone whose words are in it had their posts removed: rewrite it, or confirm none of their words are left.' : 'A post it came from was taken down. Check that it still holds up.' }}</p></div>
                        <x-filament::button tag="a" color="gray" :href="route('forumwright.kb.edit', $a->id)">Open</x-filament::button></div>
                @endforeach
            </section>
        @endif

        @if ($tab === 'sections')
            <div class="fwa-cols">
                <section class="fwa-main" style="gap:0">
                    <div class="fwa-card fwa-kb-card">
                        <div class="fwa-pad fwa-kb-top"><h2 class="fwa-h" style="font-size:18px">Sections</h2><x-filament::button color="gray" wire:click="edit(0)" icon="heroicon-o-plus">Add a section</x-filament::button></div>
                        @if ($editing === 0)@include('forumwright::admin.partials.knowledge-section')@endif
                        @if ($sections->isEmpty() && $editing !== 0)<p class="fwa-pad fwa-muted" style="border-top:1px solid var(--fwa-line);margin:0">Start with one section, like “Getting started”. Articles go inside sections, and each section decides who can read it.</p>@endif
                        <div wire:sort="sortSection">
                            @foreach ($order as $id)
                                @php $s = $sections[$id]; $n = $counts->get($id); $live = (int) ($n->live ?? 0); $drafts = (int) ($n->drafts ?? 0); @endphp
                                <div wire:sort:item="{{ $id }}" wire:key="sec-{{ $id }}">
                                    <div class="fwa-kb-row" @if ($s->parent_id) style="padding-inline-start:52px" @endif>
                                        <span wire:sort:handle class="fwa-kb-grip" title="Drag to change the order"><svg width="14" height="18" viewBox="0 0 14 18" fill="currentColor" aria-hidden="true"><circle cx="4" cy="3" r="1.5"/><circle cx="10" cy="3" r="1.5"/><circle cx="4" cy="9" r="1.5"/><circle cx="10" cy="9" r="1.5"/><circle cx="4" cy="15" r="1.5"/><circle cx="10" cy="15" r="1.5"/></svg></span>
                                        <span class="fwa-kb-tile" style="background:{{ $s->color }}">{{ $icon($s->icon, 22) }}</span>
                                        <div style="flex:1;min-width:0"><b style="overflow-wrap:anywhere">{{ $s->name }}</b><p class="fwa-muted" style="margin:0">{{ trans_choice(':count article|:count articles', $live, ['count' => $live]) }}{{ $drafts ? ' · '.trans_choice(':count draft|:count drafts', $drafts, ['count' => $drafts]) : '' }}{{ in_array($id, $last, true) ? ' · Last in search' : '' }}<span class="fwa-kb-who"> · {{ $levels[$readers[$id]] }}</span></p></div>
                                        <span class="fwa-chip">{{ $icon($readers[$id] === 'everyone' ? 'globe' : 'lock', 14) }}{{ $levels[$readers[$id]] }}</span>
                                        <button type="button" class="fwa-kb-round" wire:click="edit({{ $id }})" aria-expanded="{{ $editing === $id ? 'true' : 'false' }}" aria-label="Edit {{ $s->name }}">{{ $icon('edit') }}</button>
                                    </div>
                                    @if ($editing === $id)<div wire:sort:ignore>@include('forumwright::admin.partials.knowledge-section', ['s' => $s])</div>@endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
                <aside class="fwa-side">@include('forumwright::admin.partials.knowledge-site')</aside>
            </div>
        @elseif ($tab === 'settings')
            <div style="max-width:560px;margin-top:20px">@include('forumwright::admin.partials.knowledge-site')</div>
        @else
            <div class="fwa-cols">
                <section class="fwa-main"><div class="fwa-card fwa-kb-card">
                    <h2 class="fwa-h fwa-pad" style="font-size:18px">What was missing</h2>
                    @forelse ($reasons as $r)
                        <div class="fwa-kb-row" wire:key="why-{{ $r->id }}"><div style="flex:1;min-width:0"><p style="margin:0;overflow-wrap:anywhere">{{ $r->reason }}</p><p class="fwa-muted" style="margin:4px 0 0"><a href="{{ \Forumwright\Models\KbArticle::address((int) $r->article_id, $r->title) }}" style="font-weight:600;text-decoration:underline">{{ $r->title }}</a> · {{ \Illuminate\Support\Carbon::parse($r->created_at)->diffForHumans() }}</p></div>
                            <button type="button" class="fwa-kb-round" wire:click="deleteReason({{ $r->id }})" aria-label="Delete this">{{ $icon('x') }}</button></div>
                    @empty
                        <p class="fwa-pad fwa-muted" style="border-top:1px solid var(--fwa-line);margin:0">When someone says an article didn’t help, they can write what was missing. It shows here, without their name.</p>
                    @endforelse
                </div></section>
                <aside class="fwa-side"><div class="fwa-card">
                    <h2 class="fwa-h fwa-pad" style="font-size:18px">Was it helpful?</h2>
                    @forelse ($voted as $a)
                        <div class="fwa-kb-row" wire:key="vote-{{ $a->id }}"><div style="flex:1;min-width:0"><a href="{{ $a->url() }}" style="font-weight:600;overflow-wrap:anywhere">{{ $a->title }}</a><p class="fwa-muted" style="margin:2px 0 0">{{ number_format($a->helpful_yes) }} yes · {{ number_format($a->helpful_no) }} no</p></div></div>
                    @empty
                        <p class="fwa-pad fwa-muted" style="border-top:1px solid var(--fwa-line);margin:0">No answers yet.</p>
                    @endforelse
                </div></aside>
            </div>
        @endif
    </div>
</x-filament-panels::page>
