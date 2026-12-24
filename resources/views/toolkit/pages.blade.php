@props(['of', 'wire' => false])
@php
    use Forumwright\View\{Icons, Kit};
    $counted = $of instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    $page = $of instanceof \Illuminate\Contracts\Pagination\Paginator ? $of->getPageName() : null;
    $live = fn (?int $n) => $wire && $page !== null && $n !== null ? new \Illuminate\Support\HtmlString(' wire:click.prevent="gotoPage('.$n.', \''.e($page).'\')"') : '';
    [$before, $after] = [$of->previousPageUrl(), $of->nextPageUrl()];
@endphp
@if ($before !== null || $after !== null)
<nav {{ $attributes->class('fwk-pages')->merge(['aria-label' => __('forumwright::ui.pages')]) }}>
    @if ($before !== null)<a rel="prev" href="{{ $before }}" aria-label="{{ __('forumwright::toolkit.previous') }}"{{ $live($page ? $of->currentPage() - 1 : null) }}>{{ Icons::svg('chevron-left', 19) }}</a>@endif
    @if ($counted)
        @foreach (Kit::numbers($of) as $n)
            @if ($n === null)<span aria-hidden="true">…</span>
            @elseif ($n === $of->currentPage())<a href="{{ $of->url($n) }}" aria-current="page" aria-label="{{ __('forumwright::toolkit.page', ['n' => $n]) }}">{{ $n }}</a>
            @else<a href="{{ $of->url($n) }}" @class(['fwk-near' => ! in_array($n, [1, $of->lastPage()], true)]) aria-label="{{ __('forumwright::toolkit.page', ['n' => $n]) }}"{{ $live($n) }}>{{ $n }}</a>
            @endif
        @endforeach
    @endif
    @if ($after !== null)<a rel="next" href="{{ $after }}" aria-label="{{ __('forumwright::toolkit.next') }}"{{ $live($page ? $of->currentPage() + 1 : null) }}>{{ Icons::svg('chevron-right', 19) }}</a>@endif
</nav>
@endif
