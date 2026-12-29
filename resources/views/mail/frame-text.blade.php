@php
    /** @var \Forumwright\Mail\Frame $frame */
    $top = app(\Forumwright\Mail\Letterhead::class);
    $url = \Forumwright\Support\SiteAddress::root();
    $out = [$top->name().': '.$url];
    $who = $frame->who === null ? '' : trim($frame->who['name'].' '.$frame->who['did']);
    array_push($out, $who, $frame->heading, $frame->under, implode(', ', array_map(fn (array $c) => number_format($c[0]).' '.$c[1], $frame->counts)));
    foreach ($frame->parts as [$kind, $what]) {
        $out[] = match ($kind) {
            'person' => $what['name'].':',
            'button', 'go' => $what[0].': '.$what[1],
            'card' => $what['title'].' ('.$what['from'].")\n".$what['url'],
            'list' => implode("\n", array_map(fn (string $x) => '- '.$x, $what)),
            'note' => $what[0].' '.$what[1],
            'facts' => implode("\n", array_map(fn (array $x) => $x[0].': '.$x[1], $what)),
            'rows' => implode("\n\n", array_map(fn (array $r) => '- '.$r['text'].($r['when'] === '' ? '' : ' ('.$r['when'].')')."\n  ".$r['url'], $what)),
            default => $what,
        };
    }
    $out[] = '-- ';
    $out[] = trim($frame->why."\n".implode("\n", array_map(fn (array $l) => $l[0].': '.$l[1], $frame->links))."\n".$top->name().', '.(parse_url($url, PHP_URL_HOST) ?: $url));
@endphp
{!! implode("\n\n", array_filter($out, fn (string $line) => $line !== '')) !!}
