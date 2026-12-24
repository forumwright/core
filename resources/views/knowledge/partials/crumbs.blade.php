{{-- Knowledge base › section › …: $trail is the sections above this page. --}}
<nav aria-label="{{ __('forumwright::knowledge.breadcrumb') }}" class="text-[13.5px] font-semibold">
    <ol class="flex flex-wrap items-center gap-x-2">
        <li><a href="{{ route('forumwright.kb') }}" class="inline-flex min-h-11 items-center text-fw-muted no-underline transition-colors hover:text-fw-accent">{{ \Forumwright\Support\HeaderNav::knowledgeName() }}</a></li>
        @foreach ($trail as $s)<li class="flex items-center gap-2 text-fw-muted">@include('forumwright::knowledge.partials.icon', ['name' => 'next', 'size' => 14])<a href="{{ $s->url() }}" class="inline-flex min-h-11 items-center text-fw-muted no-underline transition-colors hover:text-fw-accent">{{ $s->name }}</a></li>@endforeach
    </ol>
</nav>
