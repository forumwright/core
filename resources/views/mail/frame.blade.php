{{-- Every email of ours. Tables and styles in the lines, as mail programs need them; the few rules at the top are for real dark
     colors and phones, and it holds without them. Colors stand twice (bgcolor and style): some programs only read one. --}}
@php
    /** @var \Forumwright\Mail\Frame $frame */
    $top = app(\Forumwright\Mail\Letterhead::class);
    $accent = $top->accent();
    $on = $top->onAccent();
    $soft = $top->soft();
    [$band, $glow, $ring] = $top->band($frame->tone);
    $ground = \Forumwright\Mail\Letterhead::LIGHT;
    $url = \Forumwright\Support\SiteAddress::root();
    $host = parse_url($url, PHP_URL_HOST) ?: $url;
    $f = "font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;";
    $t = 'role="presentation" border="0" cellpadding="0" cellspacing="0"';
    $rtl = in_array(strtok(app()->getLocale(), '_-'), ['ar', 'fa', 'he', 'ur'], true);
    $face = fn (array $x, int $s, string $ring = '') => new \Illuminate\Support\HtmlString($x['src'] !== null
        ? '<img src="'.e($x['src']).'" width="'.$s.'" height="'.$s.'" alt="" style="display: block; border: 0; border-radius: '.$s.'px; background-color: #c9d1de; '.$ring.'">'
        : '<table '.$t.'><tr><td width="'.$s.'" height="'.$s.'" align="center" valign="middle" bgcolor="'.$x['color'].'" style="width: '.$s.'px; height: '.$s.'px; border-radius: '.$s.'px; background-color: '.$x['color'].'; '.$f.' font-size: '.(int) round($s * .42).'px; font-weight: bold; line-height: '.$s.'px; '.$ring.'"><font color="#ffffff">'.e($x['letter']).'</font></td></tr></table>');
    $gap = fn (int $h) => new \Illuminate\Support\HtmlString('<div style="height: '.$h.'px; line-height: '.$h.'px; font-size: 0;">&nbsp;</div>');
    $chip = fn (string $words) => new \Illuminate\Support\HtmlString('<table '.$t.'><tr><td bgcolor="#ffffff" style="border-radius: 99px; background-color: #ffffff; padding: 5px 13px; '.$f.' font-size: 12px; font-weight: bold; line-height: 16px;"><font color="'.$band.'">'.e($words).'</font></td></tr></table>');
    $sign = ['account' => 'account', 'money' => 'money', 'check' => 'check'][$frame->tone] ?? null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $frame->heading !== '' ? $frame->heading : $top->name() }}</title>
<style>
@media (max-width: 620px) {
.fw-pad { padding-left: 22px !important; padding-right: 22px !important; } {{-- look: the same left and right --}}
.fw-wide { display: none !important; }
.fw-full { width: 100% !important; }
.fw-btn { display: block !important; }
.fw-wrap { padding: 0 10px !important; }
}
@media (prefers-color-scheme: dark) {
.fw-ground { background-color: #0d1219 !important; }
.fw-card { background-color: #171e29 !important; border-color: #273142 !important; }
.fw-text { color: #eceff5 !important; }
.fw-muted { color: #a3adbf !important; }
.fw-soft { background-color: {{ $top->softDark() }} !important; }
.fw-note { background-color: #1f2836 !important; }
.fw-line { border-color: #273142 !important; }
}
</style>
</head>
<body class="fw-ground" style="margin: 0; padding: 0; background-color: {{ $ground }};">
@if ($frame->preview !== '')<div style="display: none; max-height: 0; overflow: hidden;">{{ $frame->preview }}</div>@endif
<table {!! $t !!} width="100%" class="fw-ground" bgcolor="{{ $ground }}" style="background-color: {{ $ground }};"><tr><td align="center" class="fw-wrap" style="padding: 0 16px;">
<table {!! $t !!} width="600" style="width: 100%; max-width: 600px;">
@include('forumwright::mail-parts.html.header', ['url' => $url, 'class' => 'fw-text'])
<tr><td>
<table {!! $t !!} width="100%" class="fw-card" bgcolor="#ffffff" style="background-color: #ffffff; border: 1px solid #dfe4ec; border-radius: 21px;">
@if ($frame->wide !== null)
<tr><td><img src="{{ $frame->wide }}" width="598" alt="" style="display: block; border: 0; width: 100%; height: auto; border-radius: 20px 20px 0 0;"></td></tr>
@else
<tr><td class="fw-pad" bgcolor="{{ $band }}" style="background-color: {{ $band }}; background-image: radial-gradient(circle at {{ $rtl ? '0%' : '100%' }} 0%, {{ $glow }} 0, {{ $band }} 58%); border-radius: 20px 20px 0 0; padding: {{ $frame->air ? '54px 34px 56px' : '28px 34px 30px' }};">
@if ($frame->who !== null)
<table {!! $t !!} width="100%"><tr>
<td width="56" valign="middle">{{ $face($frame->who['face'], 56, 'box-shadow: 0 0 0 3px #ffffff;') }}</td><td width="16" style="font-size: 0;">&nbsp;</td>
<td valign="middle"><p style="margin: 0; {{ $f }} font-size: 17px; font-weight: bold; line-height: 23px;"><font color="#ffffff"><span dir="auto">{{ $frame->who['name'] }}</span></font></p>
@if ($frame->who['did'] !== '')<p style="margin: 1px 0 0; {{ $f }} font-size: 14px; line-height: 20px;"><font color="#ffffff">{{ $frame->who['did'] }}</font></p>@endif</td>
@if ($frame->tag !== '')<td valign="top" align="{{ $rtl ? 'left' : 'right' }}" class="fw-wide">{{ $chip($frame->tag) }}</td>@endif
</tr></table>
@if ($frame->heading !== ''){{ $gap(20) }}@endif
@elseif ($frame->picture !== null)
<table {!! $t !!}><tr><td width="84" height="84" align="center" valign="middle" bgcolor="#ffffff" style="width: 84px; height: 84px; border-radius: 22px; background-color: #ffffff;"><img src="{{ $frame->picture }}" width="64" height="64" alt="" style="display: block; border: 0; width: 64px; height: 64px; object-fit: contain;"></td></tr></table>
{{ $gap(20) }}
@elseif ($frame->air)
<table {!! $t !!} align="center" style="margin: 0 auto;"><tr>
@if (($mark = $top->mark()) !== null)
<td width="52" height="52" align="center" valign="middle"><img src="{{ $mark }}" width="52" height="52" alt="" style="display: block; border: 0; border-radius: 16px; background-color: #ffffff;"></td>
@else
<td width="52" height="52" align="center" valign="middle" bgcolor="#ffffff" aria-hidden="true" style="width: 52px; height: 52px; border-radius: 16px; background-color: #ffffff; {{ $f }} font-size: 26px; font-weight: bold; line-height: 52px; text-align: center;"><font color="{{ $band }}">{{ $top->letter() }}</font></td>
@endif
</tr></table>
{{ $gap(22) }}
@elseif ($sign !== null)
<table {!! $t !!}><tr><td width="52" height="52" align="center" valign="middle" bgcolor="#ffffff" style="width: 52px; height: 52px; border-radius: 16px; background-color: #ffffff;"><img src="{{ \Forumwright\Support\SiteAddress::during(fn () => asset('brand/mail-'.$sign.'.png')) }}" width="28" height="28" alt="" style="display: block; border: 0;"></td>
@if ($frame->tag !== '')<td width="14" style="font-size: 0;">&nbsp;</td><td valign="middle">{{ $chip($frame->tag) }}</td>@endif</tr></table>
{{ $gap(20) }}
@endif
@if ($frame->heading !== '')<h1 dir="auto" style="margin: 0; {{ $f }} {{ $frame->air ? 'font-size: 32px; font-weight: bold; line-height: 40px; text-align: center;' : 'font-size: 25px; font-weight: bold; line-height: 32px; text-align: start;' }} word-break: break-word;"><font color="#ffffff">{{ $frame->heading }}</font></h1>@endif
@if ($frame->under !== '')<p style="margin: 8px 0 0; {{ $f }} font-size: 15px; line-height: 22px;"><font color="#ffffff">{{ $frame->under }}</font></p>@endif
@if ($frame->counts !== [])
{{ $gap(22) }}
<table {!! $t !!} width="100%"><tr>
@foreach ($frame->counts as [$n, $what])
<td align="center" valign="top" width="{{ intdiv(100, count($frame->counts)) }}%"><table {!! $t !!}><tr><td height="54" align="center" valign="middle" style="min-width: 36px; height: 54px; padding: 0 9px; border: 3px solid {{ $ring }}; border-radius: 60px; {{ $f }} font-size: 21px; font-weight: bold; line-height: 54px;"><font color="#ffffff">{{ number_format($n) }}</font></td></tr></table>
<p style="margin: 8px 0 0; {{ $f }} font-size: 13px; line-height: 18px;"><font color="#ffffff">{{ $what }}</font></p></td>
@endforeach
</tr></table>
@endif
</td></tr>
@endif
<tr><td class="fw-pad" style="padding: 28px 34px 32px;">
@if ($frame->wide !== null && $frame->heading !== '')<h1 dir="auto" class="fw-text" style="margin: 0 0 12px; {{ $f }} font-size: 25px; font-weight: bold; line-height: 32px; color: #1f2937; text-align: start; word-break: break-word;">{{ $frame->heading }}</h1>@endif
@foreach ($frame->parts as $i => [$kind, $what])
@if ($i > 0){{ $gap(in_array($kind, ['small', 'text'], true) ? 18 : 22) }}@endif
@switch($kind)
@case('text')
<p dir="auto" class="fw-text" style="margin: 0; {{ $f }} font-size: 16px; line-height: 26px; color: #1f2937; text-align: start; word-break: break-word;">{!! nl2br(e($what), false) !!}</p>
@break
@case('small')
<p class="fw-muted" style="margin: 0; {{ $f }} font-size: 14px; line-height: 21px; color: #56607a;">{{ $what }}</p>
@break
@case('person')
<table {!! $t !!}><tr><td width="36" valign="middle">{{ $face($what['face'], 36) }}</td><td width="11" style="font-size: 0;">&nbsp;</td><td valign="middle" class="fw-text" style="{{ $f }} font-size: 15px; font-weight: bold; line-height: 20px; color: #1f2937;"><span dir="auto">{{ $what['name'] }}</span></td></tr></table>
@break
@case('quote')
<table {!! $t !!} width="100%"><tr><td width="4" bgcolor="{{ $accent }}" style="width: 4px; background-color: {{ $accent }}; font-size: 0;">&nbsp;</td><td class="fw-soft" bgcolor="{{ $soft }}" style="background-color: {{ $soft }}; border-radius: {{ $rtl ? '14px 0 0 14px' : '0 14px 14px 0' }}; padding: 18px 20px;"><p dir="auto" class="fw-text" style="margin: 0; {{ $f }} font-size: 17px; line-height: 27px; color: #1f2937; text-align: start; word-break: break-word;">{!! nl2br(e($what), false) !!}</p></td></tr></table>
@break
@case('button')
<table {!! $t !!} class="fw-full"><tr><td align="center" bgcolor="{{ $accent }}" style="border-radius: 99px; background-color: {{ $accent }};"><a href="{{ $what[1] }}" class="fw-btn" style="display: inline-block; padding: 14px 30px; border-radius: 99px; {{ $f }} font-size: 16px; font-weight: bold; line-height: 20px; color: {{ $on }}; text-decoration: none;"><font color="{{ $on }}">{{ $what[0] }}</font></a></td></tr></table>
@break
@case('go')
<p style="margin: 0; {{ $f }} font-size: 15px; line-height: 22px;"><a href="{{ $what[1] }}" class="fw-text" style="color: #1f2937; text-decoration: underline;">{{ $what[0] }}</a></p>
@break
@case('card')
<table {!! $t !!} width="100%"><tr><td class="fw-note" bgcolor="#f3f5f9" style="background-color: #f3f5f9; border-radius: 14px; padding: 14px 18px;"><a href="{{ $what['url'] }}" style="text-decoration: none;"><p dir="auto" class="fw-text" style="margin: 0 0 2px; {{ $f }} font-size: 15px; font-weight: bold; line-height: 21px; color: #1f2937; text-align: start; word-break: break-word;">{{ $what['title'] }}</p><p class="fw-muted" style="margin: 0; {{ $f }} font-size: 13px; line-height: 19px; color: #56607a;">{{ $what['from'] }}</p></a></td></tr></table>
@break
@case('list')
<table {!! $t !!} width="100%">
@foreach ($what as $j => $line)
<tr><td dir="auto" class="fw-line fw-text" style="padding: 12px 0; {{ $j < count($what) - 1 ? 'border-bottom: 1px solid #e6eaf1;' : '' }} {{ $f }} font-size: 15px; line-height: 22px; color: #1f2937; text-align: start; word-break: break-word;">{{ $line }}</td></tr>
@endforeach
</table>
@break
@case('note')
<table {!! $t !!} width="100%"><tr><td class="fw-note" bgcolor="#f3f5f9" style="background-color: #f3f5f9; border-radius: 14px; padding: 16px 18px;"><p class="fw-text" style="margin: 0 0 3px; {{ $f }} font-size: 14px; font-weight: bold; line-height: 20px; color: #1f2937;">{{ $what[0] }}</p><p class="fw-muted" style="margin: 0; {{ $f }} font-size: 14px; line-height: 21px; color: #56607a;">{{ $what[1] }}</p></td></tr></table>
@break
@case('facts')
<table {!! $t !!} width="100%">
@foreach ($what as $j => [$label, $value])
<tr><td class="fw-line fw-muted" style="padding: 12px 0; {{ $j < count($what) - 1 ? 'border-bottom: 1px solid #e6eaf1;' : '' }} {{ $f }} font-size: 15px; line-height: 21px; color: #56607a;">{{ $label }}</td><td align="{{ $rtl ? 'left' : 'right' }}" class="fw-line fw-text" style="padding: 12px 0; {{ $j < count($what) - 1 ? 'border-bottom: 1px solid #e6eaf1;' : '' }} {{ $f }} font-size: 15px; font-weight: bold; line-height: 21px; color: #1f2937; word-break: break-word;"><span dir="auto">{{ $value }}</span></td></tr>
@endforeach
</table>
@break
@case('rows')
<table {!! $t !!} width="100%">
@foreach ($what as $j => $row)
<tr><td class="fw-line" style="padding: {{ $j === 0 ? '0' : '14px' }} 0 14px; {{ $j < count($what) - 1 ? 'border-bottom: 1px solid #e6eaf1;' : '' }}"><a href="{{ $row['url'] }}" style="text-decoration: none;"><table {!! $t !!} width="100%"><tr>
<td width="42" valign="top">{{ $face($row['face'] ?? ['src' => null, 'letter' => $top->letter(), 'color' => $accent], 42) }}</td><td width="14" style="font-size: 0;">&nbsp;</td>
<td valign="middle"><p dir="auto" class="fw-text" style="margin: 0; {{ $f }} font-size: 15px; line-height: 22px; color: #1f2937; text-align: start; word-break: break-word;">{!! $row['html'] !!}</p>@if ($row['when'] !== '')<p class="fw-muted" style="margin: 2px 0 0; {{ $f }} font-size: 13px; line-height: 18px; color: #56607a;">{{ $row['when'] }}</p>@endif</td>
</tr></table></a></td></tr>
@endforeach
</table>
@break
@endswitch
@endforeach
</td></tr></table>
</td></tr>
<tr><td align="center" class="fw-pad" style="padding: 22px 34px 40px;">
@if ($frame->why !== '')<p class="fw-muted" style="margin: 0 0 6px; {{ $f }} font-size: 13px; line-height: 20px; color: #56607a;">{{ $frame->why }}</p>@endif
@if ($frame->links !== [])<p class="fw-muted" style="margin: 0 0 6px; {{ $f }} font-size: 13px; line-height: 20px; color: #56607a;">@foreach ($frame->links as $i => [$words, $to])@if ($i > 0) &nbsp;·&nbsp; @endif<a href="{{ $to }}" class="fw-muted" style="color: #56607a; text-decoration: underline;">{{ $words }}</a>@endforeach</p>@endif
<p class="fw-muted" style="margin: 0; {{ $f }} font-size: 13px; line-height: 20px; color: #56607a;"><span dir="auto">{{ $top->name() }}</span>, <a href="{{ $url }}" class="fw-muted" style="color: #56607a; text-decoration: none;">{{ $host }}</a></p>
</td></tr>
</table>
</td></tr></table>
</body>
</html>
