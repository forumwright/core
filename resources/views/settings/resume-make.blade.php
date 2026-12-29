{{-- Making a resume from the professional profile (resources/js/resume/make.js). The fields under "how to reach you" have no
     name on purpose, and stand in no form: what's typed there never comes to the server. --}}
@extends('forumwright::layouts.app', ['title' => __('forumwright::resume.make_title'), 'noindex' => true])

@push('head')@vite(['resources/css/resume.css', 'resources/js/resume/make.js'])@endpush

@php
    $icon = fn (string $name, int $size = 20) => view('forumwright::partials.resume-icon', ['name' => $name, 'size' => $size]);
    $t = fn (string $key) => __('forumwright::resume.'.$key);
    $words = ['locale' => str_replace('_', '-', app()->getLocale()), 'comma' => ', ', 'check' => $t('check_it'), 'failed' => $t('draw_failed'), 'signed_out' => $t('make_signed_out'), 'parts' => __('forumwright::resume.parts')];
    foreach (['page', 'pages', 'size', 'page_of', 'too_much', 'skills_fit', 'missing', 'file', 'few_words', 'nothing_yet', 'some_of', 'move', 'moved', 'not_kept', 'earned', 'earned_check', 'name_fixed', 'names_fixed', 'name_look', 'name_here', 'scan', 'earned_newest'] as $key) {
        $words[$key] = $t($key);
    }
    $edge = 'M'.implode('L', array_map(fn (int $i) => round(($i % 2 ? 60 : 54) * cos(deg2rad($i * 7.5)), 1).' '.round(($i % 2 ? 60 : 54) * sin(deg2rad($i * 7.5)), 1), range(0, 47))).'Z';
    $paper = $page['chosen']['paper'] ?? $page['paper'];
@endphp

@section('content')
<div class="mx-auto max-w-[62rem]">
    @include('forumwright::settings.nav')
    <div id="fw-rs" class="fw-rs">
        <script type="application/json" data-page>@json($page + ['t' => $words], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
        <h1 class="text-2xl font-bold text-fw-text">{{ $t('make_title') }}</h1>
        <p class="mt-1 text-fw-muted">{{ $t('make_help') }}</p>
        <noscript><p class="fw-mail-note mt-4 rounded-2xl p-4">{{ $t('make_js') }}</p></noscript>
        @if ($empty)
            <div class="fw-rs-left mt-4">
                <h2>{{ $t('make_empty') }}</h2>
                <p class="mt-1">{{ $t('make_empty_text') }}</p>
                <a href="{{ route($reads ? 'forumwright.settings.resume' : 'forumwright.settings.dossier') }}" class="fw-btn fw-btn-primary mt-3">{{ $t($reads ? 'read_mine' : 'fill_in') }}</a>
            </div>
        @endif

        <div class="fw-rs-make">
            <section class="fw-rs-stage" aria-labelledby="rs-pdf">
                <header>
                    <div><h2 id="rs-pdf">{{ $t('your_pdf') }}</h2><span data-size>&nbsp;</span></div>
                    <div class="fw-rs-seg" role="group" aria-label="{{ $t('paper') }}">
                        @foreach (\Forumwright\Profiles\ResumeChoices::PAPERS as $size)<button type="button" data-paper="{{ $size }}" aria-pressed="{{ $paper === $size ? 'true' : 'false' }}">{{ $t($size) }}</button>@endforeach
                    </div>
                    <button type="button" class="fw-btn fw-rs-white" data-download>{{ $icon('down', 21) }}{{ $t('download') }}</button>
                </header>
                <div role="status">
                    @foreach (['failed', 'much', 'skills', 'missing', 'kept'] as $note)<p class="fw-rs-note" data-note="{{ $note }}" hidden></p>@endforeach
                </div>
                <div class="fw-rs-names" data-names hidden>{{ $icon('info', 20) }}<div><p data-names-text></p><ul data-names-fix></ul></div></div>
                <div class="fw-rs-pages" data-pages></div>
            </section>

            <div class="fw-rs-col">
                @if ($page['designs'] !== [])
                    <section class="fw-card fw-rs-card" aria-labelledby="rs-design">
                        <h2 id="rs-design">{{ $t('design') }}</h2>
                        <div class="fw-rs-designs" role="group" aria-labelledby="rs-design">
                            @foreach ([['id' => 'plain', 'name' => 'Plain'], ...$page['designs']] as $design)<button type="button" data-design="{{ $design['id'] }}" aria-pressed="false" @if ($design['id'] !== 'plain') hidden @endif><canvas width="200" height="259" aria-hidden="true"></canvas>{{ $design['name'] }}</button>@endforeach
                        </div>
                        <div class="fw-rs-colors" data-colors hidden>
                            @foreach ($page['colors'] as $color => $name)<button type="button" data-color="{{ $color }}" style="--c:{{ $color }}" aria-pressed="false" aria-label="{{ $name }}" title="{{ $name }}"></button>@endforeach
                        </div>
                        <p class="mt-3 text-fw-muted">{{ $t('design_help') }}</p>
                    </section>
                @endif
                <section class="fw-card fw-rs-card" aria-labelledby="rs-on">
                    <h2 id="rs-on">{{ $t('whats_on') }}</h2>
                    <p class="text-fw-muted">{{ $t('order_help') }}</p>
                    <ul class="fw-rs-parts" data-parts></ul>
                    <p class="sr-only" role="status" data-moved></p>
                    <label class="fw-rs-one">
                        <span><b>{{ $t('one_page') }}</b><small>{{ $t('one_page_help') }}</small></span>
                        <input type="checkbox" role="switch" class="fw-rs-sw" data-one @checked($page['chosen']['one_page'])>
                    </label>
                </section>
                <section class="fw-card fw-rs-card">
                    <h2><label for="rs-about">{{ $t('about_you') }}</label></h2>
                    <textarea id="rs-about" class="fw-input mt-3" rows="4" maxlength="{{ \Forumwright\Profiles\ResumeChoices::ABOUT }}" dir="auto" aria-describedby="rs-about-help" data-about></textarea>
                    <p id="rs-about-help" class="fw-help">{{ $t('about_help') }}</p>
                </section>
                <section class="fw-card fw-rs-card" aria-labelledby="rs-reach">
                    <h2 id="rs-reach">{{ $t('reach_you') }}</h2>
                    <div class="fw-rs-reach">
                        @foreach (['name' => ['reach_name', 'text'], 'phone' => ['phone', 'tel'], 'place' => ['place', 'text'], 'email' => ['email', 'email']] as $field => [$label, $type])
                            <label @class(['is-wide' => in_array($field, ['name', 'email'])])>{{ $t($label) }}<input type="{{ $type }}" class="fw-input" maxlength="160" dir="auto" autocomplete="off" spellcheck="false" data-reach="{{ $field }}"></label>
                        @endforeach
                    </div>
                    <p class="fw-rs-safe mt-4">{{ $icon('lock', 22) }}<span><strong>{{ $t('only_pdf') }}</strong> {{ __('forumwright::resume.only_pdf_text', ['site' => app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name'))]) }}</span></p>
                    <label class="fw-rs-keep">
                        <span class="fw-rs-tick"><input type="checkbox" data-remember aria-describedby="rs-until"><span>{{ $icon('tick', 18) }}</span></span>
                        <span>{{ $t('remember') }}<small id="rs-until">{{ $t('remember_help') }}</small></span>
                    </label>
                </section>
            </div>
        </div>

        <template data-part-row>
            <li class="fw-rs-part">
                <button type="button" class="fw-rs-grip" aria-label="{{ $t('move_up') }}" aria-expanded="false" data-grip><svg width="14" height="22" viewBox="0 0 14 22" fill="currentColor" aria-hidden="true"><circle cx="3" cy="4" r="2"/><circle cx="11" cy="4" r="2"/><circle cx="3" cy="11" r="2"/><circle cx="11" cy="11" r="2"/><circle cx="3" cy="18" r="2"/><circle cx="11" cy="18" r="2"/></svg></button>
                <b data-name></b>
                <button type="button" class="fw-rs-count" aria-label="{{ $t('whats_on') }}" data-count><span></span><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>
                <label class="fw-rs-hit"><input type="checkbox" role="switch" class="fw-rs-sw" data-on></label>
                <div class="fw-rs-moves" data-moves hidden><button type="button" class="fw-btn fw-btn-ghost" data-move="-1">{{ $t('move_up') }}</button><button type="button" class="fw-btn fw-btn-ghost" data-move="1">{{ $t('move_down') }}</button></div>
                <ul class="fw-rs-lines" data-lines hidden></ul>
            </li>
        </template>
        <template data-name-row>
            <li><span data-says></span> <a>{{ $t('name_change') }}</a> <button type="button">{{ $t('name_without') }}</button></li>
        </template>
        <template data-earned-row>
            <li class="fw-rs-earned"><label>
                <svg width="50" height="50" viewBox="-62 -62 124 124" aria-hidden="true"><path d="{{ $edge }}"/><circle r="44" fill="none" stroke-width="1.6"/><path d="M-19 1l13 13l25 -27" fill="none" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span><b dir="auto"></b><small></small></span><input type="checkbox" role="switch" class="fw-rs-sw">
            </label><p role="status" data-fixes></p></li>
        </template>
        <template data-line-row>
            <li><label><span class="fw-rs-tick"><input type="checkbox"><span>{{ $icon('tick', 18) }}</span></span><span><b dir="auto"></b><small dir="auto"></small></span></label></li>
        </template>
    </div>
</div>
@endsection
