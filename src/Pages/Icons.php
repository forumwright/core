<?php

namespace Forumwright\Pages;

/** The line icons the page builder draws with: in blocks (Features) and in the editor itself. */
final class Icons
{
    /** The ones a card can carry. */
    public const FOR_CARDS = ['map', 'users', 'chat', 'heart', 'star', 'spark', 'cal', 'clock', 'pin', 'pic', 'video', 'book', 'tool', 'music', 'game', 'leaf', 'shield', 'globe', 'help', 'check', 'lock', 'safe', 'card', 'plug', 'undo'];

    public const PATHS = [
        'columns' => 'M4 5h7v14H4zM13 5h7v14h-7z',
        'arrow' => 'M5 12h14M13 6l6 6-6 6', 'map' => 'M9 4 3 6.5v13L9 17l6 2.5 6-2.5V4l-6 2.5zM9 4v13M15 6.5v13', 'chat' => 'M4 5h16v11H9l-5 4z',
        'heart' => 'M12 20S4 15 4 9.5A4.3 4.3 0 0 1 12 7a4.3 4.3 0 0 1 8 2.5C20 15 12 20 12 20z', 'plus' => 'M12 5v14M5 12h14', 'up' => 'M12 19V5M6 11l6-6 6 6',
        'down' => 'M12 5v14M6 13l6 6 6-6', 'copy' => 'M9 9h11v11H9zM5 15H4V4h11v1', 'eye' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
        'eyeoff' => 'M3 3l18 18M10 6c5-1.5 9 2.5 12 6-1 1.5-2 2.7-3.3 3.8M6 7.5C4 9 2.8 10.8 2 12c3 5 7.5 7 12 6', 'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
        'undo' => 'M8 6 4 10l4 4M4 10h10a5 5 0 0 1 0 10h-3', 'redo' => 'M16 6l4 4-4 4M20 10H10a5 5 0 0 0 0 10h3', 'back' => 'M15 5l-7 7 7 7', 'close' => 'M6 6l12 12M18 6 6 18',
        'desk' => 'M3 5h18v11H3zM9 20h6M12 16v4', 'phone' => 'M7 3h10v18H7zM11 18h2',
        'sun' => 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5', 'moon' => 'M20 14A8.5 8.5 0 0 1 10 4a8.5 8.5 0 1 0 10 10z',
        'pic' => 'M3 5h18v14H3zM3 16l5-5 5 5 3-3 5 5M16 9h.01', 'grid' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', 'list' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
        'users' => 'M9 5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7zM2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6M16 5.3a3.5 3.5 0 0 1 0 6.4M18 14.5c2.2.8 3.5 2.7 3.5 5.5',
        'star' => 'M12 3l2.7 5.8 6.3.8-4.6 4.4 1.2 6.3L12 17.2 6.4 20.3l1.2-6.3L3 9.6l6.3-.8z', 'text' => 'M5 6h14M12 6v13M9 19h6', 'num' => 'M5 20V10M12 20V4M19 20v-7',
        'help' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7M12 16.5h.01', 'clock' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
        'lock' => 'M7 11h10a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2zM8 11V8a4 4 0 0 1 8 0v3', 'check' => 'M5 12.5l4.5 4.5L19 7.5', 'pin' => 'M12 21s7-6.3 7-11.5a7 7 0 1 0-14 0C5 14.7 12 21 12 21zM12 7a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
        'cal' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4', 'spark' => 'M12 3l1.8 6.2L20 11l-6.2 1.8L12 19l-1.8-6.2L4 11l6.2-1.8z', 'btn' => 'M3 8h18v8H3zM8 12h8',
        'row' => 'M3 6h5v12H3zM10 6h5v12h-5zM17 6h4v12h-4z', 'side' => 'M3 5h18v14H3zM12 5v14', 'globe' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18',
        'video' => 'M3 6h13v12H3zM16 10l5-3v10l-5-3z', 'book' => 'M12 6c-2-1.5-5-2-8-2v14c3 0 6 .5 8 2 2-1.5 5-2 8-2V4c-3 0-6 .5-8 2zM12 6v14', 'tool' => 'M14 6a4 4 0 0 1 5.5-2.5L17 6l1 1 2.5-2.5A4 4 0 0 1 15 10l-8 8-3-3 8-8z',
        'music' => 'M9 18V5l11-2v13M9 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0zM20 16a3 3 0 1 1-6 0 3 3 0 0 1 6 0z', 'game' => 'M7 8h10a5 5 0 0 1 5 5v2a3 3 0 0 1-5.5 1.5L15 15H9l-1.5 1.5A3 3 0 0 1 2 15v-2a5 5 0 0 1 5-5zM7 11v3M5.5 12.5h3M16 12h.01M18 13.5h.01',
        'leaf' => 'M5 19C4 9 10 4 20 4c0 10-5 16-13 14M5 19c2-5 5-8 9-10', 'shield' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z', 'link' => 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
        'more' => 'M5 12h.01M12 12h.01M19 12h.01', 'history' => 'M4 12a8 8 0 1 0 2.5-5.800L4 8.5M4 4v4.5h4.5M12 8v4.5l3 2', 'code' => 'M8 7l-5 5 5 5M16 7l5 5-5 5M13.5 5l-3 14', 'quote' => 'M5 7h5v6c0 2.5-1.5 4-4 4.5M14 7h5v6c0 2.5-1.5 4-4 4.5',
        'safe' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6zM8.5 12l2.5 2.5 4.5-5', 'card' => 'M5 5h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM3 10h18M7 15h4', 'plug' => 'M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0zM12 17v4',
        'price' => 'M4 12V4h8l8.5 8.5-8 8zM8.5 8.5h.01', 'compare' => 'M4 5h16v14H4zM4 10h16M10 10v9M15 10v9', 'play' => 'M7 4.5v15l12-7.5z', 'steps' => 'M6 4v16M6 6h.01M6 12h.01M6 18h.01M10 6h10M10 12h10M10 18h10',
    ];

    public static function svg(string $name, int $size = 20, float $weight = 2): string
    {
        return '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'.$weight.'" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.(self::PATHS[$name] ?? self::PATHS['star']).'"/></svg>';
    }
}
