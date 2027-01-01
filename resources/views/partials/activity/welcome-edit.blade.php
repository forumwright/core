{{-- The fields stand where the words stood, in the same size. $words: Settings\Welcome, $feed as in welcome.blade --}}
@php
    $fields = collect(\Forumwright\Settings\Welcome::FIELDS)->map(fn (string $s, string $f): string => (string) ($errors->welcome->any() ? old($f) : $words->own($f)));
    $own = collect(\Forumwright\Settings\Welcome::FIELDS)->map(fn (string $s, string $f): string => $words->own($f));
    $lines = ['members' => $words->ours('line', true, $feed), 'visitors' => $words->ours('line', false, $feed)];
    $field = 'block w-full resize-none rounded-xl border border-white/30 bg-black/25 px-3.5 text-white placeholder:text-white/65 placeholder:opacity-100 field-sizing-content focus:border-white focus:outline-none focus:ring-3 focus:ring-white/25';
@endphp
<form method="POST" action="{{ route('forumwright.welcome') }}" x-show="open" x-cloak x-on:keydown.escape.prevent="away()" class="mt-2 max-w-2xl"
    x-data="{ who: @js($errors->welcome->has('visitors') ? 'visitors' : 'members'), w: @js($fields), lines: @js($lines), away() { this.w = @js($own); this.show(false); } }">@csrf
    <div role="radiogroup" aria-label="{{ __('forumwright::welcome.who') }}" class="inline-flex rounded-xl border border-white/20 bg-black/20 p-1">
        @foreach (['members', 'visitors'] as $rowWho)
            <label class="relative inline-flex min-h-11 cursor-pointer items-center rounded-lg px-4 text-[15px] font-bold text-white/80 transition-colors hover:text-white has-checked:bg-white has-checked:text-black/85 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-white"><input type="radio" name="who" value="{{ $rowWho }}" x-model="who" class="sr-only">{{ __('forumwright::welcome.'.$rowWho) }}</label>
        @endforeach
    </div>
    @foreach (['members', 'visitors'] as $rowWho)
        <div x-show="who === '{{ $rowWho }}'" class="mt-3">
            <textarea name="{{ $rowWho }}" rows="1" maxlength="{{ \Forumwright\Settings\Welcome::LONGEST[$rowWho] }}" x-model="w.{{ $rowWho }}" x-on:keydown.enter.prevent="$el.form.requestSubmit()" aria-label="{{ __('forumwright::welcome.headline').': '.__('forumwright::welcome.'.$rowWho) }}" placeholder="{{ $words->ours($rowWho, $rowWho === 'members', $feed) }}" class="{{ $field }} py-2 text-3xl font-extrabold leading-tight sm:text-4xl">{{ $fields[$rowWho] }}</textarea>
            @error($rowWho, 'welcome')<p class="mt-1.5 w-fit rounded-lg bg-fw-surface px-3 py-1.5 text-[15px] font-semibold text-fw-danger" role="alert">{{ $message }}</p>@enderror
        </div>
    @endforeach
    <textarea name="line" rows="1" maxlength="{{ \Forumwright\Settings\Welcome::LONGEST['line'] }}" x-model="w.line" x-on:keydown.enter.prevent="$el.form.requestSubmit()" aria-label="{{ __('forumwright::welcome.line') }}" x-bind:placeholder="lines[who]" class="{{ $field }} mt-2.5 py-2.5 text-[17px] leading-normal max-sm:placeholder-shown:min-h-19 max-[22rem]:placeholder-shown:min-h-25">{{ $fields['line'] }}</textarea>
    @error('line', 'welcome')<p class="mt-1.5 w-fit rounded-lg bg-fw-surface px-3 py-1.5 text-[15px] font-semibold text-fw-danger" role="alert">{{ $message }}</p>@enderror
    <p class="mt-2.5 text-[15px] text-white/80"><span x-show="! w[who] || ! w.line">{{ __('forumwright::welcome.now') }}</span> <span x-show="who === 'members'">{{ __('forumwright::welcome.name') }}</span></p>
    <div class="mt-3.5 flex flex-wrap items-center gap-2.5">
        <button class="inline-flex min-h-11 cursor-pointer items-center rounded-xl bg-white px-5 font-extrabold text-black/85 shadow-lg">{{ __('forumwright::ui.save') }}</button>
        <button type="button" x-on:click="away()" class="inline-flex min-h-11 cursor-pointer items-center rounded-xl border border-white/30 bg-white/10 px-5 font-bold text-white hover:bg-white/20">{{ __('forumwright::ui.cancel') }}</button>
        <button type="button" x-show="w.members || w.visitors || w.line" x-on:click="w = { members: '', visitors: '', line: '' }" class="inline-flex min-h-11 cursor-pointer items-center px-2 font-bold text-white/80 transition-colors hover:text-white">{{ __('forumwright::welcome.ours') }}</button>
    </div>
</form>
