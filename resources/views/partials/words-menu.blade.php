{{-- What resources/js/words.js needs for the menu on selected words: once per page, for members. Needs $subjects (what
     the page shows: posts, replies, a lesson). Pro adds its colors and notes in the slot. --}}
@auth
    <script type="application/json" data-fw-words-menu>@json(['react' => app(\Forumwright\Reactions\Reactions::class)->wordsOn(), 't' => __('forumwright::words') + ['react' => __('forumwright::reactions.react')]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
    <x-forumwright::slot name="words.menu" :subjects="$subjects" :viewer="auth()->user()" />
@endauth
