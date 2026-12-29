{{-- Where a card leads. The name is what the page calls itself, so the host of the link always stands behind it, in full: a page can
     call itself "PayPal", but it can't call its address that. --}}
@php ['name' => $name, 'host' => $host] = \Forumwright\Links\LinkPreviews::from($page); @endphp
<span class="fw-embed-from">@include('forumwright::embeds.chain')@if ($name !== null)<bdi>{{ $name }}</bdi><span aria-hidden="true">·</span>@endif<span class="fw-embed-host" dir="ltr">{{ $host }}</span></span>
