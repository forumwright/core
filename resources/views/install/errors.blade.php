@foreach ($errors->all() as $e)<p class="error" tabindex="-1">{{ $e }}</p>@endforeach
@if (Str::contains(implode(' ', $errors->all()), '.env file'))<p class="muted">Is that file lost? <a href="https://community.forumwright.com/kb/170-my-env-file-is-lost">This guide</a> gets your community going again.</p>@endif
