{{-- What can be done with one message: react, answer. It floats over the message's upper edge and takes no room, so nothing moves when it comes and
     goes. It stands inside the message's box (which is `relative`, in a `group` whose x-data has `tools`): the pointer brings it, a tap on the message
     where nothing hovers (Safari calls a finger's click a mouse's, so the device is asked and not the event), or the button only a keyboard and a screen reader meet. While a long message scrolls by, it stays in sight. $big: for a finger, always; `null`: on small screens. --}}
@props(['mine' => false, 'big' => null])
<button type="button" x-ref="more" data-fw-more x-on:click.stop="tools = ! tools" x-bind:aria-expanded="tools" class="sr-only">{{ __('forumwright::messages.react_or_reply') }}</button>
<span class="pointer-events-none absolute bottom-0 z-10 {{ $mine ? 'end-0' : 'start-0' }} {{ $big === null ? '-top-9 sm:-top-6' : ($big ? '-top-9' : '-top-6') }}">
    <span data-fw-message-bar x-bind:class="tools && '!visible !opacity-100 !delay-0'" x-on:click.stop="if ($event.target.closest('button')) { tools = false; if ($event.detail === 0) $refs.more.focus() }"
          class="pointer-events-auto sticky top-1 flex w-max max-w-[calc(100vw-2rem)] items-center gap-0.5 rounded-full border border-fw-line bg-fw-surface px-1 not-italic leading-none text-fw-muted shadow-[0_6px_18px_-8px_rgba(13,27,61,.45)] invisible opacity-0 transition-[opacity,visibility] duration-100 group-hover:visible group-hover:opacity-100 group-hover:delay-100 {{ $big === null ? 'text-sm sm:text-xs' : ($big ? 'text-sm' : 'text-xs') }}">{{ $slot }}</span>
</span>
