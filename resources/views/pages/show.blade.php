{{-- A built page. Its blocks bring their own width, so the layout gives it the whole window. --}}
@extends('forumwright::layouts.app', ['full' => true, 'pageCss' => \Forumwright\Pages\Look::css($look).($tuned ?? ''), 'pageScheme' => \Forumwright\Pages\Look::scheme($look), 'over' => ! empty($look['over'])])
@push('head')
    @isset($look['face']){{ \Forumwright\Settings\Theme::fontFaces(\Forumwright\Pages\Look::FACES[$look['face']]) }}@endisset
    @if (! empty($fonts)){{ \Forumwright\Settings\Theme::fontFaces(...$fonts) }}@endif
    @vite(\Forumwright\Pages\Renderer::files($html))
    @if (! empty($jsonLd))<script type="application/ld+json">{!! json_encode($jsonLd, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>@endif
@endpush
@section('content')
    @if (! empty($previewing))<p class="border-b border-fw-line bg-fw-accent-soft px-4 py-2.5 text-center text-fw-text" role="note">{{ __('forumwright::pages.preview_note') }}</p>@endif
    @unless (str_contains($html, '<h1'))<h1 class="sr-only">{{ $heading }}</h1>@endunless
    <div class="pb{{ isset($look['face']) ? ' pb-face-'.$look['face'] : '' }}{{ isset($look['bar']) ? ' has-bar' : '' }}">{!! \Forumwright\Pages\Pictures::always($html, \Forumwright\Pages\Look::scheme($look) ?? app(\Forumwright\Settings\Theme::class)->forcedScheme()) !!}</div>
    @if (! empty($editPage))<a class="pb-edit" href="{{ route('forumwright.pages.edit', $editPage) }}">{{ __('forumwright::pages.edit_page') }}</a>@endif
@endsection
