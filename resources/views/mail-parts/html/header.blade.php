@props(['url'])
{{-- The community at the top of every email: its logo, or its first letter as a small mark and its name. The mark is a table cell
     with a color and a letter, no picture: it's there when pictures are blocked and when a mail program drops the styles. --}}
@php $top = app(\Forumwright\Mail\Letterhead::class); $logo = $top->logo(); $font = "font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;"; @endphp
<tr>
<td class="header" align="center" style="padding: 25px 16px; text-align: center;">
@if ($logo !== null)
<a href="{{ $url }}" style="{{ $font }} display: inline-block; color: #18181b; font-size: 19px; font-weight: bold; text-decoration: none;"><img src="{{ $logo['src'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $top->name() }}" class="fw-text" border="0" style="display: block; border: 0; max-width: 100%; height: auto;"></a>
@else
<table align="center" border="0" cellpadding="0" cellspacing="0" role="presentation" style="margin: 0 auto; max-width: 570px;">
<tr>
<td width="34" valign="middle" style="width: 34px;"><table border="0" cellpadding="0" cellspacing="0" role="presentation"><tr><td width="34" height="34" align="center" valign="middle" bgcolor="{{ $top->accent() }}" aria-hidden="true" style="width: 34px; height: 34px; border-radius: 9px; background-color: {{ $top->accent() }}; color: {{ $top->onAccent() }}; {{ $font }} font-size: 18px; font-weight: bold; line-height: 34px; text-align: center;"><font color="{{ $top->onAccent() }}">{{ $top->letter() }}</font></td></tr></table></td>
<td width="11" style="width: 11px; font-size: 0; line-height: 0;">&nbsp;</td>
<td valign="middle" style="text-align: start;"><a href="{{ $url }}" dir="auto" class="fw-text" style="{{ $font }} color: #18181b; font-size: 19px; font-weight: bold; line-height: 1.3; text-decoration: none; word-break: break-word;">{{ $top->name() }}</a></td>
</tr>
</table>
@endif
</td>
</tr>
