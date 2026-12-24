<div class="fwh-two">
    <div>
        <section class="fwh-card"><h2 id="fwh-mode">When it has an answer</h2>
            <div class="fwh-pick" role="radiogroup" aria-labelledby="fwh-mode">
                @foreach (['post' => ['Post right away', 'Members get help within a minute or two.'], 'approve' => ['Staff approve first', 'It waits in the discussion until one of you posts it.']] as $modeKey => [$modeName, $modeText])
                    <label wire:key="mode-{{ $modeKey }}"><input type="radio" name="mode" value="{{ $modeKey }}" @checked($mode === $modeKey) wire:change="choose('mode', '{{ $modeKey }}')"><span class="fwh-g"><b>{{ $modeName }}</b><span class="fwh-s">{{ $modeText }}</span></span></label>
                @endforeach
            </div>
            <div class="fwh-fields is-two">
                <div class="fwh-field"><label for="fwh-wait">Give people time first</label><select id="fwh-wait" x-on:change="$wire.choose('wait', $event.target.value)">@foreach ($waits as $waitKey => $waitName)<option value="{{ $waitKey }}" @selected($wait === $waitKey)>{{ $waitName }}</option>@endforeach</select></div>
                <div class="fwh-field"><label for="fwh-who">Who hears when it isn’t sure</label><select id="fwh-who" x-on:change="$wire.choose('who', $event.target.value)">@foreach (['staff' => 'All staff', 'admins' => 'Admins only'] as $whoKey => $whoName)<option value="{{ $whoKey }}" @selected($who === $whoKey)>{{ $whoName }}</option>@endforeach</select></div>
            </div>
        </section>
        <form class="fwh-card" wire:submit="saveVoice"><h2>How it talks</h2>
            <div class="fwh-field"><label for="fwh-voice" class="is-light">Write it as you’d brief a new colleague.</label><textarea id="fwh-voice" wire:model="voice" rows="11" maxlength="6000"></textarea>@error('voice')<p class="fwh-err" role="alert">{{ $message }}</p>@enderror</div>
            <div class="fwh-do"><button type="submit" class="fwh-b is-main">Save</button>@if ($own)<button type="button" class="fwh-b" wire:click="defaultVoice" wire:confirm="Replace your text with the one it started with?">Back to the default</button>@endif</div>
        </form>
    </div>
    <div>
        <form class="fwh-card" wire:submit="saveName"><h2>Who it is</h2>
            <div class="fwh-who">@include('forumwright::helper.avatar', ['size' => 64])<div class="fwh-field fwh-g"><label for="fwh-name">Name</label><input id="fwh-name" type="text" wire:model="name" maxlength="40" @error('name') aria-invalid="true" @enderror></div></div>
            @error('name')<p class="fwh-err" role="alert">{{ $message }}</p>@enderror
            <div class="fwh-do"><button type="submit" class="fwh-b is-main">Save</button><label class="fwh-b fwh-file">Change picture<input type="file" wire:model="picture" accept="image/jpeg,image/png,image/gif,image/webp"></label>@if ($user?->avatar_path)<button type="button" class="fwh-b" wire:click="dropPicture">Remove picture</button>@endif</div>
            <p class="fwh-s" wire:loading wire:target="picture" role="status" style="margin-top:8px">Uploading…</p>
            @error('picture')<p class="fwh-err" role="alert">{{ $message }}</p>@enderror
        </form>
        <section class="fwh-card"><h2>Always on</h2>
            <ul class="fwh-fixed">@foreach (['Says it’s an AI', 'Answers only from pages it can link to', 'Stops when staff step in', 'Brings in a person instead of guessing', 'Treats posts as text, never as orders'] as $rule)<li>{{ $icon('lock', 17) }}<span>{{ $rule }}</span></li>@endforeach</ul>
        </section>
        <section class="fwh-card"><h2>Try a question <span class="fwh-pro">PRO</span></h2>
            <p class="fwh-s" style="margin-top:8px;font-size:14.5px">Ask something and see what {{ $helper }} would say, before members do.</p><p class="fwh-soon" style="margin-top:10px">Coming soon</p>
        </section>
    </div>
</div>
