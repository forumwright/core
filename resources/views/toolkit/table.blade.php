@props(['columns', 'rows' => null, 'label' => null])
@php
    $cols = [];
    foreach ($columns as $key => $col) {
        $cols[$key] = is_array($col) ? $col + ['label' => '', 'number' => false, 'cell' => null] : ['label' => $col, 'number' => false, 'cell' => null];
    }
@endphp
<div class="fwk-table"><table {{ $attributes->merge(array_filter(['role' => 'table', 'aria-label' => $label])) }}>
    <thead role="rowgroup"><tr role="row">@foreach ($cols as $col)<th scope="col" role="columnheader" @class(['fwk-num' => $col['number']])>{{ $col['label'] }}</th>@endforeach</tr></thead>
    <tbody role="rowgroup">
    @foreach ($rows ?? [] as $row)
        <tr role="row">
        @foreach ($cols as $key => $col)
            @php $cell = $col['cell'] ? $col['cell']($row) : data_get($row, $key); @endphp
            @if ($loop->first)<th scope="row" role="rowheader">{{ $cell }}</th>
            @else<td role="cell" @class(['fwk-num' => $col['number']])><span class="fwk-of" aria-hidden="true">{{ $col['label'] }}</span><div>{{ $cell }}</div></td>
            @endif
        @endforeach
        </tr>
    @endforeach
    {{ $slot }}
    </tbody>
</table></div>
