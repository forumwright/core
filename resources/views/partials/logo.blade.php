{{-- The site's logo, light and dark, in the header and in a footer that has it. --}}
@php [$theme, $logo] = [$t = app(\Forumwright\Settings\Theme::class), $t->hasOwnLogo()]; @endphp
@if ($logo)
    <img src="{{ $theme->logo() }}" alt="" class="fw-logo-light h-6 w-auto max-w-[min(11rem,100%)] object-contain sm:h-7 sm:max-w-[14rem] dark:hidden">
    <img src="{{ $theme->logo(true) }}" alt="" class="fw-logo-dark hidden h-6 w-auto max-w-[min(11rem,100%)] object-contain sm:h-7 sm:max-w-[14rem] dark:block">
    <span class="sr-only">{{ $siteName }}</span>
@else
    {{-- Until there's a logo, the community goes by its own name. --}}
    <span class="fw-site-name" title="{{ $siteName }}"><span aria-hidden="true" class="fw-site-mark">{{ mb_strtoupper(grapheme_substr($siteName, 0, 1) ?: '') }}</span><bdi class="fw-head">{{ $siteName }}</bdi></span>
@endif
