<?php

namespace Forumwright\View;

use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;

/**
 * The line icons every part of the toolkit draws with. The names are a promise to extension authors: within a major
 * version none goes away or comes to mean something else. An extension adds its own with (new Extend\View)->icons().
 */
final class Icons
{
    /** The ones that point somewhere: they turn around where people read from right to left. */
    private const TURNS = ['arrow-right', 'chevron-left', 'chevron-right', 'external', 'sign-out'];

    /** For a row of a menu that brings none of its own. */
    public const PLAIN = 'page';

    /** Names saved in built pages before the toolkit had its own: they keep working. */
    private const WERE = ['cal' => 'calendar', 'game' => 'gamepad', 'pic' => 'image', 'spark' => 'sparkle', 'tool' => 'wrench'];

    public const PATHS = [
        'arrow-down' => 'M12 5v14M6 13l6 6 6-6',
        'arrow-right' => 'M5 12h14M13 6l6 6-6 6',
        'arrow-up' => 'M12 19V5M6 11l6-6 6 6',
        'bell' => 'M6 16v-5a6 6 0 0 1 12 0v5l1.5 2h-15zM10 21h4',
        'book' => 'M12 6c-2-1.5-5-2-8-2v14c3 0 6 .5 8 2 2-1.5 5-2 8-2V4c-3 0-6 .5-8 2zM12 6v14',
        'bookmark' => 'M6 4h12v17l-6-4.5L6 21z',
        'calendar' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        'cap' => 'M12 5L2.5 9.5 12 14l9.5-4.5zM6.5 11.5V16c1.5 1.5 3.4 2 5.5 2s4-.5 5.5-2v-4.5',
        'cart' => 'M3 4h3l2 11h10l2-8H7M9 20h.01M17 20h.01',
        'chart' => 'M5 20V10M12 20V4M19 20v-7',
        'chat' => 'M4 5h16v11H9l-5 4z',
        'check' => 'M5 12.5l4.5 4.5L19 7.5',
        'chevron-down' => 'M5 9l7 7 7-7',
        'chevron-left' => 'M15 5l-7 7 7 7',
        'chevron-right' => 'M9 5l7 7-7 7',
        'clock' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l3 2',
        'close' => 'M6 6l12 12M18 6 6 18',
        'code' => 'M8 7l-5 5 5 5M16 7l5 5-5 5M13.5 5l-3 14',
        'copy' => 'M9 9h11v11H9zM5 15H4V4h11v1',
        'desktop' => 'M3 5h18v11H3zM9 20h6M12 16v4',
        'download' => 'M12 4v11M7 11l5 5 5-5M5 20h14',
        'edit' => 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4',
        'external' => 'M14 5h5v5M19 5l-8 8M17 14v5H5V7h5',
        'eye' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
        'eye-off' => 'M3 3l18 18M10 6c5-1.5 9 2.5 12 6-1 1.5-2 2.7-3.3 3.8M6 7.5C4 9 2.8 10.8 2 12c3 5 7.5 7 12 6',
        'filter' => 'M4 6h16M7 12h10M10 18h4',
        'flag' => 'M5 21V4h13l-3 4.5 3 4.5H5',
        'flame' => 'M12 3c1 4 6 6 6 11a6 6 0 0 1-12 0c0-2 1-3.5 2-4.5 0 2 1 3 2 3 1.5-2 .5-6 2-9.5z',
        'gamepad' => 'M7 8h10a5 5 0 0 1 5 5v2a3 3 0 0 1-5.5 1.5L15 15H9l-1.5 1.5A3 3 0 0 1 2 15v-2a5 5 0 0 1 5-5zM7 11v3M5.5 12.5h3M16 12h.01M18 13.5h.01',
        'gear' => 'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1',
        'globe' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18',
        'grid' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z',
        'handbook' => 'M5 4h10a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h10',
        'heart' => 'M12 20S4 15 4 9.5A4.3 4.3 0 0 1 12 7a4.3 4.3 0 0 1 8 2.5C20 15 12 20 12 20z',
        'help' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7M12 16.5h.01',
        'highlighter' => 'M4 21h16M8.5 17l-3-3a1.4 1.4 0 0 1 0-2l7.5-7.5a2 2 0 0 1 2.8 0l2.7 2.7a2 2 0 0 1 0 2.8L11.5 17z',
        'history' => 'M4 12a8 8 0 1 0 2.5-5.8L4 8.5M4 4v4.5h4.5M12 8v4.5l3 2',
        'home' => 'M4 11l8-7 8 7M6 9.5V20h12V9.5M10 20v-5h4v5',
        'image' => 'M3 5h18v14H3zM3 16l5-5 5 5 3-3 5 5M16 9h.01',
        'info' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 11v5M12 8h.01',
        'install' => 'M8.5 2h7A2.5 2.5 0 0 1 18 4.5v15a2.5 2.5 0 0 1-2.5 2.5h-7A2.5 2.5 0 0 1 6 19.5v-15A2.5 2.5 0 0 1 8.5 2zM12 7v7M9 11l3 3 3-3M10 18h4',
        'leaf' => 'M5 19C4 9 10 4 20 4c0 10-5 16-13 14M5 19c2-5 5-8 9-10',
        'link' => 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
        'list' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
        'lock' => 'M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3',
        'mail' => 'M3 6h18v12H3zM3 7l9 7 9-7',
        'map' => 'M9 4 3 6.5v13L9 17l6 2.5 6-2.5V4l-6 2.5zM9 4v13M15 6.5v13',
        'medal' => 'M12 10a5 5 0 1 0 0 10 5 5 0 0 0 0-10zM9 10.5 6 3h4l2 5 2-5h4l-3 7.5',
        'moon' => 'M20 14A8.5 8.5 0 0 1 10 4a8.5 8.5 0 1 0 10 10z',
        'more' => 'M5 12h.01M12 12h.01M19 12h.01',
        'music' => 'M9 18V5l11-2v13M9 18a3 3 0 1 1-6 0 3 3 0 0 1 6 0zM20 16a3 3 0 1 1-6 0 3 3 0 0 1 6 0z',
        'page' => 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h4',
        'phone' => 'M7 3h10v18H7zM11 18h2',
        'pin' => 'M12 21s7-6.3 7-11.5a7 7 0 1 0-14 0C5 14.7 12 21 12 21zM12 7a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z',
        'play' => 'M7 4.5v15l12-7.5z',
        'plus' => 'M12 5v14M5 12h14',
        'quote' => 'M5 7h5v6c0 2.5-1.5 4-4 4.5M14 7h5v6c0 2.5-1.5 4-4 4.5',
        'redo' => 'M16 6l4 4-4 4M20 10H10a5 5 0 0 0 0 10h3',
        'search' => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-4-4',
        'shield' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
        'sign-out' => 'M10 4H5.5A1.5 1.5 0 0 0 4 5.5v13A1.5 1.5 0 0 0 5.5 20H10M15 8l4 4-4 4M19 12H9',
        'sliders' => 'M4 7h8M16.5 7H20M4 17h3.5M12 17h8M14.2 4.8a2.2 2.2 0 1 0 0 4.4 2.2 2.2 0 0 0 0-4.4zM9.8 14.8a2.2 2.2 0 1 0 0 4.4 2.2 2.2 0 0 0 0-4.4z',
        'sparkle' => 'M12 3l1.8 6.2L20 11l-6.2 1.8L12 19l-1.8-6.2L4 11l6.2-1.8z',
        'star' => 'M12 3l2.7 5.8 6.3.8-4.6 4.4 1.2 6.3L12 17.2 6.4 20.3l1.2-6.3L3 9.6l6.3-.8z',
        'sun' => 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.5 1.5M17.5 17.5 19 19M5 19l1.5-1.5M17.5 6.5 19 5',
        'tag' => 'M4 4h8l8 8-8 8-8-8zM8.5 8.5h.01',
        'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
        'undo' => 'M8 6 4 10l4 4M4 10h10a5 5 0 0 1 0 10h-3',
        'upload' => 'M12 16V5M7 9l5-5 5 5M5 20h14',
        'user' => 'M12 4a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM4 21c0-4.5 3.5-7 8-7s8 2.5 8 7',
        'user-plus' => 'M16 19c0-2.2-1.8-4-4-4H7c-2.2 0-4 1.8-4 4M9.5 4a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7zM19 8v6M16 11h6',
        'users' => 'M9 5a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7zM2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6M16 5.3a3.5 3.5 0 0 1 0 6.4M18 14.5c2.2.8 3.5 2.7 3.5 5.5',
        'video' => 'M3 6h13v12H3zM16 10l5-3v10l-5-3z',
        'warning' => 'M12 4 2.8 20h18.4zM12 10v4M12 17.2v.1',
        'wrench' => 'M14 6a4 4 0 0 1 5.5-2.5L17 6l1 1 2.5-2.5A4 4 0 0 1 15 10l-8 8-3-3 8-8z',
    ];

    /** @var array<string, string> an extension's own: "recipes:waffle" => its path */
    private static array $own = [];

    /** @param array<string, string> $icons name => what an SVG path's "d" holds, drawn on 24 by 24 */
    public static function add(string $prefix, array $icons): void
    {
        foreach ($icons as $name => $path) {
            if (! preg_match('/^[a-z0-9-]+$/', $prefix.$name) || ! preg_match('/^[MmLlHhVvCcSsQqTtAaZz0-9\s,.eE+-]+$/', $path)) {
                throw new \InvalidArgumentException("The icon {$prefix}:{$name} needs a name in small letters, digits and dashes, and only an SVG path's own letters and numbers.");
            }
            self::$own[$prefix.':'.$name] = $path;
        }
    }

    /** For a row of a menu, which always has one: a name that's missing or that nobody knows gives the quiet page. */
    public static function orPlain(mixed $name, int $size = 20): HtmlString
    {
        $drawn = is_string($name) && $name !== '' ? self::svg($name, $size) : null;

        return $drawn?->isNotEmpty() ? $drawn : self::svg(self::PLAIN, $size);
    }

    /** The drawing, hidden from screen readers unless $more names it (the words beside it say what it is). A name nobody knows draws nothing and is logged. */
    public static function svg(string $name, int $size = 20, ?ComponentAttributeBag $more = null): HtmlString
    {
        $name = self::WERE[$name] ?? $name;
        $path = self::PATHS[$name] ?? self::$own[$name] ?? null;
        if ($path === null) {
            Kit::note("there is no icon named \"{$name}\"");

            return new HtmlString('');
        }

        $turns = in_array($name, self::TURNS, true) ? 'fwk-turns' : '';
        $rest = $more === null ? ($turns !== '' ? ' class="fwk-turns"' : '').' aria-hidden="true"'
            : ' '.($turns !== '' ? $more->class($turns) : $more)->merge($more->has('aria-label') ? [] : ['aria-hidden' => 'true']);

        return new HtmlString('<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="'
            .($name === 'more' ? '3.6' : '2.1').'" stroke-linecap="round" stroke-linejoin="round"'.$rest.'><path d="'.$path.'"/></svg>');
    }
}
