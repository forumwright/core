<?php

namespace Forumwright\Admin;

use Filament\Support\Facades\FilamentColor;
use Filament\Support\View\Components\ToggleComponent;

/** Filament's switches in the site's accent, the shade the main buttons and our own switches have in light mode. */
final class MainToggle extends ToggleComponent
{
    public function getColorMap(array $color): array
    {
        $map = parent::getColorMap($color);

        return $color === FilamentColor::getColor('primary') ? [...$map, 'bg' => 600, 'text' => 600] : $map;
    }
}
