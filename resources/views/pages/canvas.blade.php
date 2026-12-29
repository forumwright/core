{{-- The page inside the editor: what visitors get, with every block marked (PageEditorController::canvas). --}}
@extends('forumwright::layouts.app', ['full' => true, 'pageCss' => \Forumwright\Pages\Look::css($look).$tuned, 'pageScheme' => \Forumwright\Pages\Look::scheme($look), 'over' => ! empty($look['over'])])
@push('head')
    {{ \Forumwright\Settings\Theme::fontFaces(...array_values(\Forumwright\Pages\Look::FACES), ...array_values(\Forumwright\Pages\Tune::FONTS)) }}
    @vite(['resources/css/pages.css', 'resources/css/pages-more.css', 'resources/css/page-editor.css', 'resources/js/page-parts.js', 'resources/js/page-writing.js'])
@endpush
@section('content')
    <div class="pb{{ $editing ? ' is-editing' : '' }}{{ isset($look['face']) ? ' pb-face-'.$look['face'] : '' }}">{!! $html !!}</div>
@endsection
