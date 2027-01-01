@extends('forumwright::layouts.app', ['title' => __('forumwright::members.data_title'), 'noindex' => true])

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('forumwright::settings.nav')

        {{-- Download everything --}}
        <section class="fw-card p-5 sm:p-6" aria-labelledby="data-export">
            <div class="flex items-start gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-fw-accent-soft text-fw-accent" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-4-4 4 4 4-4M5 21h14"/></svg></span>
                <div class="min-w-0">
                    <h2 id="data-export" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::members.export_title') }}</h2>
                    <p class="mt-1 text-fw-muted">{{ __('forumwright::members.export_help') }}</p>
                </div>
            </div>
            <div class="mt-5 flex flex-wrap items-center gap-3 border-t border-fw-line pt-5">
                @if ($export && $export->status === 'ready' && $export->expires_at > now())
                    <a href="{{ route('forumwright.settings.data.download') }}" class="fw-btn fw-btn-primary min-h-11">{{ __('forumwright::members.export_download') }}</a>
                    <span class="text-sm text-fw-muted">{{ __('forumwright::members.export_ready', ['size' => \Illuminate\Support\Number::fileSize((int) $export->bytes, 1), 'date' => \Forumwright\Members\Zones::reader($export->expires_at)->isoFormat('LL')]) }}</span>
                @elseif ($export && in_array($export->status, ['pending', \Forumwright\Members\AccountExport::BUILDING], true))
                    <span class="inline-flex items-center gap-2 font-semibold text-fw-text"><span class="fw-pulse shrink-0" aria-hidden="true"></span>{{ __('forumwright::members.export_pending') }}</span>
                @else
                    <form method="POST" action="{{ route('forumwright.settings.data.export') }}">
                        @csrf
                        <button type="submit" class="fw-btn fw-btn-primary min-h-11">{{ __('forumwright::members.export_start') }}</button>
                    </form>
                    @if ($export && $export->status === 'failed')<span class="text-sm font-semibold text-fw-danger">{{ __('forumwright::members.export_failed') }}</span>@endif
                @endif
            </div>
        </section>

        @if ($joining !== null && $joining['answers'] !== [])
            <section class="fw-card mt-5 p-5 sm:p-6" aria-labelledby="data-joining">
                <h2 id="data-joining" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::joining.mine_title') }}</h2>
                <p class="mt-1 mb-4 text-fw-muted">{{ __($viewer->awaiting_approval_at !== null ? 'forumwright::joining.mine_waits' : 'forumwright::joining.mine_help', ['site' => app(\Forumwright\Settings\Settings::class)->get('site.name', config('app.name')), 'date' => \Forumwright\Members\Zones::reader($joining['until'])->isoFormat('LL')]) }}</p>
                @include('forumwright::joining.answers', ['answers' => $joining['answers']])
            </section>
        @endif

        {{-- Erase the account --}}
        <section class="fw-card mt-5 border-fw-danger/30 p-5 sm:p-6" aria-labelledby="data-erase" x-data="{ open: {{ $errors->hasAny(['password', 'posts', 'confirm']) ? 'true' : 'false' }} }">
            <div class="flex items-start gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-fw-danger/10 text-fw-danger" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M5 7l1 13h12l1-13M9 7V4h6v3"/></svg></span>
                <div class="min-w-0">
                    <h2 id="data-erase" class="text-lg font-extrabold text-fw-text">{{ __('forumwright::members.erase_title') }}</h2>
                    <p class="mt-1 text-fw-muted">{{ __('forumwright::members.erase_help') }}</p>
                </div>
            </div>
            @if ($lastOwner)
                <p class="mt-5 border-t border-fw-line pt-5 text-fw-muted">{{ __('forumwright::members.erase_last_owner') }} <a href="{{ \Forumwright\Admin\Resources\Members\MembersResource::getUrl() }}" class="font-semibold text-fw-accent underline">{{ __('forumwright::members.erase_last_owner_go') }}</a></p>
            @elseif ($lastAdmin)
                <p class="mt-5 border-t border-fw-line pt-5 text-fw-muted">{{ __('forumwright::members.erase_last_admin') }}</p>
            @else
                @php $shares = app(\Forumwright\Federation\Fed::class)->shares($viewer) || in_array(true, app(\Forumwright\Networks\Answers::class)->of($viewer), true); @endphp
                <div class="mt-5 grid gap-5 border-t border-fw-line pt-5 sm:grid-cols-2 [&_h3]:font-bold [&_h3]:text-fw-text [&_li]:mt-1.5 [&_ul]:mt-1 [&_ul]:list-disc [&_ul]:ps-5 [&_ul]:text-sm [&_ul]:text-fw-muted">
                    <div class="min-w-0">
                        <h3>{{ __('forumwright::members.erase_goes') }}</h3>
                        <ul>
                            @foreach (['who', 'people', 'places', 'staff'] as $w)<li>{{ __('forumwright::members.erase_goes_'.$w) }}</li>@endforeach
                            @if ($joining !== null && $joining['answers'] !== [])<li>{{ __('forumwright::joining.erase_goes') }}</li>@endif
                            <x-forumwright::slot name="settings.erase.goes" :member="$viewer" />
                        </ul>
                    </div>
                    <div class="min-w-0">
                        <h3>{{ __('forumwright::members.erase_stays') }}</h3>
                        <ul>
                            @foreach (['messages', 'counts', 'others', 'records', 'made', ...(app(\Forumwright\Settings\Settings::class)->get('kb.any', false) ? ['articles'] : []), ...($shares ? ['servers'] : []), 'handle', 'backups'] as $w)<li>{{ __('forumwright::members.erase_stays_'.$w) }}</li>@endforeach
                            <x-forumwright::slot name="settings.erase.stays" :member="$viewer" />
                        </ul>
                    </div>
                </div>
                <div class="mt-5 border-t border-fw-line pt-5">
                    <button type="button" x-show="! open" x-on:click="open = true" class="fw-btn min-h-11 fw-btn-ghost text-fw-danger">{{ __('forumwright::members.erase_start') }}</button>
                    <form method="POST" action="{{ route('forumwright.settings.data.erase') }}" x-show="open" x-cloak class="grid gap-4">
                        @csrf
                        <fieldset class="grid gap-2">
                            <legend class="mb-1 font-bold text-fw-text">{{ __('forumwright::members.erase_posts_legend') }}</legend>
                            @foreach (['keep', 'remove'] as $choice)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-fw-line p-3.5 has-[:checked]:border-fw-accent has-[:checked]:bg-fw-accent-soft">
                                    <input type="radio" name="posts" value="{{ $choice }}" @checked(old('posts', 'keep') === $choice) class="mt-1">
                                    <span><span class="block font-semibold text-fw-text">{{ __('forumwright::members.erase_posts_'.$choice) }}</span><span class="block text-sm text-fw-muted">{{ __('forumwright::members.erase_posts_'.$choice.'_help') }}</span></span>
                                </label>
                            @endforeach
                        </fieldset>
                        <div>
                            <label for="erase-password" class="mb-1.5 block font-bold text-fw-text">{{ __('forumwright::members.erase_password') }}</label>
                            <input id="erase-password" type="password" name="password" autocomplete="current-password" required class="fw-input w-full sm:max-w-sm">
                            @error('password')<p class="mt-1.5 text-sm font-semibold text-fw-danger">{{ $message }}</p>@enderror
                        </div>
                        <label class="flex min-h-11 items-center gap-3 text-fw-text"><input type="checkbox" name="confirm" value="1" required><span>{{ __('forumwright::members.erase_confirm') }}</span></label>
                        <div class="flex flex-wrap gap-3">
                            <button type="submit" class="fw-btn min-h-11 bg-fw-danger font-bold text-fw-on-danger hover:opacity-90">{{ __('forumwright::members.erase_button') }}</button>
                            <button type="button" x-on:click="open = false" class="fw-btn min-h-11 fw-btn-ghost">{{ __('forumwright::ui.cancel') }}</button>
                        </div>
                    </form>
                </div>
            @endif
        </section>
    </div>
@endsection
