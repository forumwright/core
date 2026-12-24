{{-- Share: the phone's own share sheet, or the menu (resources/js/share.js, downloaded on the first click). Needs $post; $reply for one reply. --}}
@php
    $shared = $reply ?? null;
    $open = app(\Forumwright\Forum\PostAccess::class)->canView(null, $post);
    $about = $post->title ?: \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain($post->body), 80);
    $name = $shared?->author?->display_name ?? __('forumwright::members.deleted_member');
    $where = $post->group_id !== null && $post->group ? __('forumwright::sharing.private_group', ['name' => $post->group->name]) : __('forumwright::sharing.private_place');
@endphp
<button type="button" data-fw-share="{{ $shared ? 'reply' : ($post->isThread() ? 'discussion' : 'post') }}"
    data-url="{{ $post->url().($shared ? '?reply='.$shared->id.'#r'.$shared->id : '') }}"
    data-title="{{ $shared ? __('forumwright::sharing.reply_by', ['name' => $name, 'title' => $about]) : $about }}"
    data-text="{{ \Illuminate\Support\Str::limit(\Forumwright\Content\RichText::plain(($shared ?? $post)->body), 120) }}"
    @if ($shared) data-name="{{ __('forumwright::sharing.reply_name', ['name' => $name]) }}" @endif
    @unless ($open) data-private="{{ $where }}" @endunless aria-haspopup="dialog" class="fw-share">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V3M7.5 7.5 12 3l4.5 4.5M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>{{ __('forumwright::sharing.share') }}</button>
@once<script type="application/json" data-fw-share-menu>@json(app(\Forumwright\Settings\Sharing::class)->menu(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES)</script>@endonce
