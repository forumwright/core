<section class="fw-card !rounded-[18px] p-5">
    <div class="flex items-center gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-[13px] bg-fw-accent-soft text-fw-accent">@include('forumwright::knowledge.partials.icon', ['name' => 'chat', 'size' => 22])</span>
        <div class="min-w-0"><h2 class="text-[17px] font-bold text-fw-text">{{ __('forumwright::knowledge.not_here') }}</h2><p class="text-[13.5px] text-fw-muted">{{ __('forumwright::knowledge.not_here_help') }}</p></div>
    </div>
    <a href="{{ route('forumwright.discussions.create') }}" class="fw-btn fw-btn-primary mt-3.5 min-h-11 w-full justify-center font-bold no-underline">{{ __('forumwright::knowledge.ask_community') }}</a>
</section>
