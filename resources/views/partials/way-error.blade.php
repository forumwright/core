{{-- What's wrong, under its field: $for is the field's name. --}}
@error($for)<p id="{{ $for }}-error" class="fw-error" role="alert"><x-fw::icon name="warning" :size="17" /><span>{{ $message }}{{ $more ?? '' }}</span></p>@enderror
