{{-- Reading a resume into the professional profile. The file is read by resources/js/resume in this browser; what it finds is
     only ever put in as text (textContent, values), never as HTML. --}}
@extends('forumwright::layouts.app', ['title' => __('forumwright::resume.title'), 'noindex' => true])

@push('head')@vite(['resources/css/resume.css', 'resources/js/resume/page.js'])@endpush

@php
    use Forumwright\Profiles\Dossiers;
    $icon = fn (string $name, int $size = 22) => view('forumwright::partials.resume-icon', ['name' => $name, 'size' => $size]);
    $months = collect(range(1, 12))->mapWithKeys(fn (int $n) => [sprintf('%02d', $n) => now()->startOfYear()->addMonths($n - 1)->isoFormat('MMMM')]);
    $t = fn (string $key) => __('forumwright::resume.'.$key);
    $words = ['locale' => str_replace('_', '-', app()->getLocale()), 'why' => __('forumwright::resume.why'), 'will' => __('forumwright::resume.will'), 'part' => __('forumwright::resume.part'),
        'cefr' => __('forumwright::dossier.cefr'), 'present' => __('forumwright::dossier.present'), 'until' => __('forumwright::dossier.until')];
    foreach (['reading', 'pasted', 'jobs', 'job', 'schools', 'school', 'skills', 'skill', 'languages', 'language', 'certificates', 'certificate', 'new', 'there_count', 'take', 'not_listed', 'says', 'look', 'level_right', 'no_title', 'left_part', 'left_volunteer', 'left_reach', 'left_reach_text', 'left_pages', 'left_pages_text', 'left_more', 'room', 'no_room', 'things', 'thing', 'nothing_picked', 'found_help', 'found_ai', 'skills_help', 'skills_ai', 'add', 'adding', 'fix', 'failed', 'signed_out', 'too_often'] as $key) {
        $words[$key] = $t($key);
    }
    $words['left_more_text'] = __('forumwright::resume.left_more_text', $page['most']);
    $sections = [ // the part of the check, whose setting it follows, its heading
        'work' => ['timeline', __('forumwright::dossier.experience')], 'education' => [null, __('forumwright::dossier.education')], 'skills' => ['skills', __('forumwright::dossier.skills')],
        'language' => ['languages', __('forumwright::dossier.languages')], 'certificate' => ['certificates', __('forumwright::dossier.certificates')],
    ];
@endphp

@section('content')
<div class="mx-auto max-w-3xl">
    @include('forumwright::settings.nav')
    <div id="fw-rs" class="fw-rs" data-now="pick">
        <script type="application/json" data-page>@json($page + ['t' => $words], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
        <input type="file" data-file accept=".pdf,.docx,.zip,application/pdf" class="sr-only" tabindex="-1" aria-hidden="true">

        <section data-view="pick" class="grid gap-4">
            <div>
                <h1 class="text-2xl font-bold text-fw-text" tabindex="-1">{{ $t('title') }}</h1>
                <p class="mt-1 text-fw-muted">{{ $t('help') }}</p>
            </div>
            <noscript><p class="fw-mail-note rounded-2xl p-4">{{ $t('needs_js') }} <a href="{{ route('forumwright.settings.dossier') }}">{{ $t('by_hand_button') }}</a></p></noscript>
            <div class="fw-rs-drop" data-drop>
                {{ $icon('up', 40) }}
                <h2><span class="fw-rs-mouse">{{ $t('drop') }}</span><span class="fw-rs-touch">{{ $t('pick') }}</span></h2>
                <p>{{ $t('kinds') }}</p>
                <button type="button" class="fw-btn fw-btn-primary" data-choose>{{ $icon('up', 20) }}{{ $t('choose') }}</button>
            </div>
            <p class="fw-rs-safe">{{ $icon('lock', 27) }}<span><strong>{{ $t('safe') }}</strong> {{ __('forumwright::resume.safe_text', ['site' => app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name'))]) }}</span></p>
            <div class="fw-card flex gap-3 p-5">{{ $icon('info', 23) }}<div class="min-w-0"><h2 class="font-bold text-fw-text">{{ $t('linkedin') }}</h2><p class="text-fw-muted">{{ $t('linkedin_text') }}</p></div></div>
            <p class="text-center text-fw-muted">{{ $t('no_file') }} <button type="button" class="fw-rs-link" data-show="ways">{{ $t('paste_instead') }}</button></p>
        </section>

        <section data-view="reading" class="fw-rs-band" hidden>
            <h1 tabindex="-1" data-reading role="status"></h1>
            <span class="fw-rs-run" aria-hidden="true"></span>
            <button type="button" class="fw-btn fw-rs-white" data-cancel>{{ $t('cancel') }}</button>
        </section>

        {{-- It couldn't be read, or they have no file: three other ways. --}}
        <section data-view="ways" class="grid gap-4" hidden>
            <div class="fw-rs-band is-warm" data-why hidden><span class="fw-rs-name" data-name></span><h1 tabindex="-1" data-why-title></h1><p data-why-text></p></div>
            <x-forumwright::slot name="resume.read" place="ways" />
            <div class="fw-card fw-rs-way">
                <span class="fw-rs-ic">{{ $icon('file', 26) }}</span>
                <div class="min-w-0"><h2>{{ $t('another') }}</h2><p>{{ $t('another_text') }}</p></div>
                <button type="button" class="fw-btn fw-btn-primary" data-choose>{{ $t('another_button') }}</button>
            </div>
            <form class="fw-card fw-rs-way" data-paste>
                <span class="fw-rs-ic">{{ $icon('paste', 26) }}</span>
                <div class="min-w-0"><h2>{{ $t('paste') }}</h2><p>{{ $t('paste_text') }}</p></div>
                <textarea class="fw-input" rows="6" maxlength="200000" aria-label="{{ $t('paste_here') }}" required></textarea>
                <button type="submit" class="fw-btn fw-btn-ghost">{{ $t('paste_button') }}</button>
            </form>
            <div class="fw-card fw-rs-way">
                <span class="fw-rs-ic">{{ $icon('pen', 26) }}</span>
                <div class="min-w-0"><h2>{{ $t('by_hand') }}</h2><p>{{ $t('by_hand_text') }}</p></div>
                <a href="{{ route('forumwright.settings.dossier') }}" class="fw-btn fw-btn-ghost">{{ $t('by_hand_button') }}</a>
            </div>
        </section>

        <form data-view="check" class="grid gap-4" novalidate hidden>
            <div class="fw-rs-band">
                <span class="fw-rs-name" data-name></span>
                <h1 tabindex="-1">{{ $t('found') }}</h1>
                <p data-found>{{ $t('found_help') }}</p>
                <ul class="fw-rs-rings" data-rings></ul>
            </div>
            @foreach ($sections as $kind => [$section, $heading])
                <section class="fw-card p-5 sm:p-6" data-section="{{ $kind }}" aria-labelledby="rs-{{ $kind }}" hidden>
                    <header class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <h2 id="rs-{{ $kind }}" class="text-lg font-bold text-fw-text">{{ $heading }} <small class="ms-1 text-sm font-semibold text-fw-muted" data-count></small></h2>
                        <label class="inline-flex items-center gap-2 text-sm text-fw-muted"><span>{{ __('forumwright::dossier.visibility') }}</span>
                            <select class="fw-input !w-auto !py-1.5 text-sm" data-seen="{{ $section ?? 'timeline' }}">
                                @foreach (Dossiers::VISIBILITY as $v)<option value="{{ $v }}" @selected($visibility[$section ?? 'timeline'] === $v)>{{ __('forumwright::dossier.vis_'.$v) }}</option>@endforeach
                            </select>
                        </label>
                    </header>
                    <p class="fw-rs-room" data-room role="status" hidden></p>
                    @if ($kind === 'skills')
                        <p class="mt-1 text-fw-muted" data-skills-help>{{ $t('skills_help') }}</p>
                        <ul class="fw-rs-skills" data-items></ul>
                        <p class="mt-3 text-sm text-fw-muted" data-unlisted hidden></p>
                    @else
                        <ul data-items></ul>
                    @endif
                </section>
            @endforeach
            <section class="fw-rs-left"><h2>{{ $t('left') }}</h2><ul data-left></ul></section>
            <p class="text-center text-fw-muted">{{ $t('other_file') }} <button type="button" class="fw-rs-link" data-choose>{{ $t('another_button') }}</button></p>
            <x-forumwright::slot name="resume.read" place="check" />
            <div class="fw-rs-bar">
                <p class="fw-rs-will" data-will aria-live="polite"></p>
                <p class="fw-error" data-error role="alert" hidden></p>
                <div><strong data-things></strong>
                    <button type="button" class="fw-btn fw-btn-quiet" data-cancel>{{ $t('cancel') }}</button>
                    <button type="submit" class="fw-btn fw-btn-primary">{{ $t('add') }}</button></div>
            </div>
        </form>

        <x-forumwright::slot name="resume.read" place="view" />

        {{-- One line of the check. What the file says is filled in as text. --}}
        <template data-row>
            <li class="fw-rs-row">
                <label class="fw-rs-tick"><input type="checkbox" checked><span aria-hidden="true">{{ $icon('tick', 18) }}</span></label>
                <span class="fw-rs-ic"></span>
                <div class="fw-rs-what"><h3 dir="auto"></h3><p dir="auto" data-org></p><p class="text-fw-muted" data-when></p><p class="fw-rs-text" dir="auto" data-text></p></div>
                <div class="fw-rs-act"><span class="fw-rs-chip is-ok" data-there hidden>{{ $icon('tick', 15) }}{{ $t('there') }}</span><button type="button" class="fw-rs-chip" data-look hidden>{{ $t('look') }}</button><button type="button" class="fw-btn fw-btn-quiet" data-correct>{{ $icon('pen', 18) }}{{ $t('correct') }}</button></div>
                <div class="fw-rs-edit" hidden></div>
            </li>
        </template>
        @foreach (['work', 'education', 'language', 'certificate'] as $kind)<template data-ic="{{ $kind }}">{{ $icon($kind) }}</template>@endforeach
        @foreach (['info', 'lock'] as $sign)<template data-sign="{{ $sign }}">{{ $icon($sign, 20) }}</template>@endforeach
        @foreach (['work', 'education', 'language', 'certificate'] as $kind)
            <template data-form="{{ $kind }}">
                <p class="fw-error !mt-0 is-wide" role="alert" data-wrong hidden></p>
                <label class="is-wide">{{ __('forumwright::dossier.'.['work' => 'job_title', 'education' => 'school_title', 'language' => 'language', 'certificate' => 'cert_title'][$kind]) }}<input type="text" class="fw-input" name="title" maxlength="{{ $kind === 'language' ? 60 : 120 }}" dir="auto"></label>
                @if ($kind === 'language')
                    <label class="is-wide">{{ __('forumwright::dossier.cefr_level') }}<select class="fw-input" name="cefr"><option value="">{{ $t('which_level') }}</option>@foreach (Dossiers::CEFR as $c)<option value="{{ $c }}">{{ __('forumwright::dossier.cefr.'.$c) }}</option>@endforeach</select></label>
                @else
                    <label @class(['is-wide' => $kind === 'certificate'])>{{ __('forumwright::dossier.'.['work' => 'company', 'education' => 'school_name', 'certificate' => 'issuer'][$kind]) }}<input type="text" class="fw-input" name="org" maxlength="120" dir="auto"></label>
                    @if ($kind !== 'certificate')<label>{{ __('forumwright::dossier.location') }}<input type="text" class="fw-input" name="location" maxlength="80" dir="auto"></label>@endif
                    @foreach ($kind === 'certificate' ? ['starts' => 'issued'] : ['starts' => 'started', 'ends' => 'ended'] as $which => $label)
                        <fieldset data-date="{{ $which }}"><legend>{{ __('forumwright::dossier.'.$label) }}</legend><span class="flex gap-2">
                            <select class="fw-input min-w-0 flex-[3]" name="{{ $which }}_month" aria-label="{{ __('forumwright::dossier.month') }}"><option value="">{{ __('forumwright::dossier.year_only') }}</option>@foreach ($months as $n => $month)<option value="{{ $n }}">{{ $month }}</option>@endforeach</select>
                            <input type="text" inputmode="numeric" maxlength="4" class="fw-input min-w-0 flex-[2]" name="{{ $which }}_year" placeholder="{{ __('forumwright::dossier.year') }}" aria-label="{{ __('forumwright::dossier.year') }}"></span>
                            @if ($which === 'ends')<label class="fw-rs-still"><input type="checkbox" name="current"> {{ __('forumwright::dossier.current') }}</label>@endif
                        </fieldset>
                    @endforeach
                    @if ($kind !== 'certificate')<label class="is-wide">{{ __('forumwright::dossier.description') }}<textarea class="fw-input" name="description" rows="4" maxlength="{{ \Forumwright\Profiles\EntryRules::DESCRIPTION }}" dir="auto"></textarea></label>@endif
                @endif
                <div class="is-wide flex flex-wrap gap-2"><button type="button" class="fw-btn fw-btn-primary" data-done>{{ $t('done') }}</button><button type="button" class="fw-btn fw-btn-quiet" data-leave>{{ $t('leave') }}</button></div>
            </template>
        @endforeach
        <template data-skill><li><button type="button" aria-pressed="true"><span aria-hidden="true">{{ $icon('tick', 14) }}</span><bdi></bdi></button></li></template>
    </div>
</div>
@endsection
