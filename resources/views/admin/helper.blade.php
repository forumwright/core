@php
    $icon = fn (string $name, int $size = 20) => view('forumwright::helper.icon', compact('name', 'size'));
    $tile = fn (string $name, string $color) => '<span class="fwh-tile" style="background:'.$color.'">'.$icon($name, 21).'</span>';
    $dollars = fn (int $n): string => '$'.(($n % 1_000_000) === 0 ? number_format($n / 1_000_000) : number_format($n / 1_000_000, 2));
    $short = fn (int $n): string => $n >= 100_000_000 ? '$'.number_format(intdiv($n, 1_000_000)) : $dollars($n); // for a ring
    $cents = fn (int $n): string => rtrim(rtrim(number_format($n / 10_000, 1), '0'), '.').'¢';
    $switch = fn (string $label, bool $on, string $click) => '<button type="button" class="fwh-sw" role="switch" aria-label="'.e($label).'" aria-checked="'.($on ? 'true' : 'false').'" wire:click="'.e($click).'"></button>';
    $m = $state['month'];
    $is = $state['is'];
    $next = now()->addMonthNoOverflow()->startOfMonth()->format('F j');
    $left = $limit > 0 ? min(100, (int) round($spent / $limit * 100)) : 0;
    $share = fn (int $n): int => $m['all'] > 0 ? (int) round($n / $m['all'] * 100) : 0;
    $money = [$short($spent), 'of '.$dollars($limit), $left, $left >= 80 ? 'wait' : ''];
    $missed = [number_format($state['missed']), 'posts since', $state['missed'] > 0 ? 60 : 0];
    [$chip, $title, $text, $rings] = match ($is) {
        'setup' => ['Not set up yet', $helper.' can answer your members', 'It answers new posts from your own guides, and brings in a person when it isn’t sure.', []],
        'nowhere' => ['Needs you', $helper.' has nowhere to answer', 'It’s on, but the tags it answered in are gone, or guests can’t open them anymore. Pick where it answers.', []],
        'off' => ['Off', $helper.' is switched off', 'Nothing is read, and nothing is sent. What it wrote stays in the discussions.', $m['all'] > 0 ? [[number_format($m['answered']), 'answered', 100], $money] : []],
        'account' => ['Needs you', $state['why'] === 'suspended' ? $helper.'’s account is suspended' : $helper.'’s account is gone', $state['why'] === 'suspended' ? 'It’s quiet until the suspension ends or you lift it.' : 'Switch it off and on again, and it gets a new one.', []],
        'key' => ['Needs you', match ($state['why']) {
            'credit' => 'There’s no credit left at '.$companyName, 'unreadable' => 'The saved key can’t be read here', 'refused' => $companyName.' doesn’t accept its requests', default => $companyName.' refused the key',
        }, match ($state['why']) {
            'credit' => $helper.' is quiet. Add credit there, or raise your limit there. Then press “Test it”.', 'refused' => $helper.' is quiet. Pick another model, or update Forumwright. Then press “Test it”.', default => $helper.' is quiet. Put in a working key and it answers again.',
        }, [[number_format(count($failures ?? []) ?: 3), 'failed in a row', 100, 'wait'], $missed]],
        'away' => ['Paused', $companyName.' can’t be reached', $helper.' is quiet and tries again in '.$state['minutes'].' '.($state['minutes'] === 1 ? 'minute' : 'minutes').'. You don’t have to do anything.', [['3', 'failed in a row', 100, 'wait'], $missed]],
        'limit' => ['Limit reached', $helper.' reached its limit', 'It’s quiet until '.$next.'. Members see nothing, their posts just wait for people.', [[$short($spent), 'of '.$dollars($limit).' spent', $left, 'wait'], $missed, [number_format($state['today']), 'answers today', 0]]],
        default => ['Answering', $m['answered'] === 0 ? $helper.' is reading along' : $helper.' answered '.number_format($m['answered']).' '.($m['answered'] === 1 ? 'post' : 'posts').' in '.now()->format('F'),
            $dollars($spent).' of '.$dollars($limit).' spent. At '.$dollars($limit).' it goes quiet until '.$next.'.', [[number_format($m['answered']), 'answered', $m['answered'] > 0 ? 100 : 0], [number_format($m['person']), 'to a person', $share($m['person']), 'wait'], $money]],
    };
    if (! $isOwner && $is === 'key') {
        $text = $helper.' is quiet until the owner takes care of it.';
    }
    $bad = in_array($is, ['nowhere', 'account', 'key', 'away', 'limit'], true);
    $todo = fn (string $what, string $says, int $n): array => isset($state['missing'][$what]) ? ['v' => $n, 'c' => 'wait', 't' => $says, 'todo' => true] : ['icon' => 'check', 'c' => 'ok', 't' => $says, 'done' => true];
    $hero = new \Forumwright\Admin\Hero($bad ? 'needs' : ($is === 'ok' ? 'reach' : 'idle'), $icon('mark', 28), $title, $text, [$is === 'ok' ? 'ok' : ($is === 'off' ? 'off' : 'wait'), $chip], $is === 'setup'
        ? [$todo('limit', 'set a limit', 1), $todo('key', 'save a key', 2), $todo('places', 'pick where it answers', 3)]
        : array_map(fn (array $r): array => ['v' => $r[0], 't' => $r[1], 'p' => $r[2], 'c' => $r[3] ?? ''], $rings));
@endphp
<x-filament-panels::page>
    @include('forumwright::admin.helper-styles')
    <div class="fwh">
        <x-forumwright::admin.hero :hero="$hero" :role="$bad ? 'status' : null">
            @if ($m['waiting'] > 0 && $is === 'ok')<button type="button" class="fh-do" wire:click="filter('waiting')">{{ $m['waiting'] === 1 ? 'One answer waits' : number_format($m['waiting']).' answers wait' }} for you</button>@endif
            @if ($is === 'nowhere')<button type="button" class="fh-do" wire:click="open('places')">Pick where it answers</button>@endif
            @if (! $isOwner)
            @elseif ($is === 'limit')<button type="button" class="fh-do" x-on:click="$wire.open('overview').then(() => document.getElementById('l-month')?.focus())">Raise the limit</button>
            @elseif ($is === 'key')<button type="button" class="fh-do" x-on:click="$wire.open('overview').then(() => document.getElementById('fwh-key')?.scrollIntoView({ block: 'center' }))">{{ in_array($state['why'], ['credit', 'refused'], true) ? 'Go to the key' : 'Replace the key' }}</button>
            @elseif ($is === 'away')<button type="button" class="fh-do" wire:click="tryNow">Try now</button>@endif
        </x-forumwright::admin.hero>

        <div class="fwh-tabs" role="tablist" aria-label="AI helper">
            @foreach ($tabs as $tabKey => $tabName)<button type="button" role="tab" aria-selected="{{ $tab === $tabKey ? 'true' : 'false' }}" wire:click="open('{{ $tabKey }}')">{{ $tabName }}</button>@endforeach
        </div>

        <div wire:key="tab-{{ $tab }}">@include('forumwright::admin.helper-'.$tab)</div>
    </div>
</x-filament-panels::page>
