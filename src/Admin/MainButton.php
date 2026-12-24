<?php

namespace Forumwright\Admin;

use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ButtonComponent;

/**
 * Filament's buttons in the site's accent: the shades our own buttons have. Filament picks a pale shade with dark words in
 * light mode as soon as its hover shade can't carry white ones. Other colors and outlined buttons stay Filament's.
 */
final class MainButton extends ButtonComponent
{
    public function getColorMap(array $color): array
    {
        if ($this->isOutlined || $color !== FilamentColor::getColor('primary')) {
            return parent::getColorMap($color);
        }
        // 0 is white. A shade lighter when pointed at, or darker where white words wouldn't read on that.
        $hover = Color::isTextContrastRatioAccessible($color[500], 'rgb(255, 255, 255)') ? 500 : 700;

        return [
            'bg' => 600, 'text' => 0, 'hover:bg' => $hover, 'hover:text' => 0,
            'dark:bg' => 400, 'dark:text' => 950, 'dark:hover:bg' => 300, 'dark:hover:text' => 950,
        ];
    }
}
