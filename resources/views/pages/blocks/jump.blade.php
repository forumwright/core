@php $links = array_filter(array_map(fn (array $row, int $i): string => (string) $d->button($row['link'], 'pb-ch', "items.$i.link"), $c['items'], array_keys($c['items']))); @endphp
@if ($links !== [])<nav class="pb-w pb-chips" aria-label="{{ __('forumwright::pages.jump_label') }}">{!! implode('', $links) !!}</nav>@endif
