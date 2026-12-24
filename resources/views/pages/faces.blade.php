<span class="pb-faces" aria-hidden="true">@foreach ($people as $rowPerson)@include('forumwright::partials.avatar', ['user' => $rowPerson, 'size' => $size])@endforeach</span>
