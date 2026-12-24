{{-- A block's heading and line, with a link beside them ("All discussions"). --}}
@if ($c['heading'] !== '' || ($c['line'] ?? '') !== '' || $d->editing)
    <div class="pb-head"><div>{{ $d->heading($c['heading']) }}@isset($c['line']){{ $d->line($c['line']) }}@endisset</div>@if (! empty($more))<a class="pb-all" href="{{ $more }}">{{ $words }}{{ $d->icon('arrow', 19) }}</a>@endif</div>
@endif
