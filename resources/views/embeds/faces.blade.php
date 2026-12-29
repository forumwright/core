@if ($people->isNotEmpty())<span class="fw-embed-faces" aria-hidden="true">@foreach ($people as $face)@include('forumwright::partials.avatar', ['user' => $face, 'size' => 27])@endforeach</span>@endif
