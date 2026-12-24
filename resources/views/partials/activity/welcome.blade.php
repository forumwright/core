{{-- The greeting on the front page. The name reads in its own direction, and a very long one breaks instead of running off a phone. --}}
<h1 class="mt-1.5 text-4xl font-extrabold leading-tight text-white [overflow-wrap:anywhere]">{!! __('forumwright::ui.home_welcome_back', ['name' => '<bdi>'.e($viewer->display_name).'</bdi>']) !!}</h1>
