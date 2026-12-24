<?php

namespace Forumwright\Extensions;

use Forumwright\Extend\Extender;
use Forumwright\View\Icons;

/**
 * An extension as the registry found it: a folder with extension.json + extend.php ("folder"),
 * a Composer package in the site's own vendor/ whose composer.json carries extra.forumwright ("composer"), or one
 * installed from Admin → Extensions ("installed").
 */
final class Extension
{
    private const COLORS = ['#1d6aa5', '#a85b00', '#b1284f', '#177a4a', '#6442a6', '#0f766e', '#7b5b0b', '#b0481f'];

    /** @var list<Extender>|null */
    private ?array $extenders = null;

    /**
     * @param  array<string, string>  $autoload  PSR-4 prefix => directory (absolute), folder extensions only
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $version,
        public readonly string $path,
        public readonly string $requires,
        public readonly string $source,
        public readonly string $extendFile,
        public readonly array $autoload = [],
        public readonly string $description = '',
        public readonly string $icon = 'grid',
        public readonly string $color = self::COLORS[0],
    ) {}

    /**
     * How it looks in lists: an icon by its name in the toolkit, and a color. Without a color it gets one of ours, always the same.
     *
     * @param  array<array-key, mixed>  $own  what its extension.json or extra.forumwright says
     * @return array{icon: string, color: string}
     */
    public static function face(array $own, string $name = ''): array
    {
        $color = $own['color'] ?? null;

        return [
            'icon' => is_string($own['icon'] ?? null) && isset(Icons::PATHS[$own['icon']]) ? $own['icon'] : 'grid',
            'color' => is_string($color) && preg_match('/^#[0-9a-f]{6}$/iD', $color) ? $color : self::COLORS[crc32((string) ($own['name'] ?? $name)) % count(self::COLORS)],
        ];
    }

    /**
     * The extenders extend.php returns. Loaded once; a file that returns something else is an error the
     * registry reports as the reason the extension is off.
     *
     * @return list<Extender>
     */
    public function extenders(): array
    {
        if ($this->extenders !== null) {
            return $this->extenders;
        }
        if (! is_file($this->extendFile)) {
            return $this->extenders = [];
        }
        $returned = (static fn (string $file) => require $file)($this->extendFile);
        $returned = is_array($returned) ? $returned : [$returned];
        foreach ($returned as $i => $extender) {
            if (! $extender instanceof Extender) {
                throw new \UnexpectedValueException("extend.php item {$i} is not a Forumwright extender (".get_debug_type($extender).').');
            }
        }

        return $this->extenders = array_values($returned);
    }

    /** A path inside the extension's folder. */
    public function path(string $path = ''): string
    {
        return $this->path.($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
