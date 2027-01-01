<?php

namespace Forumwright\Menu;

/**
 * Which of a menu's links have room in the header's row, worked out before the page is sent, so nothing moves while it loads.
 * The widths come from the letters alone: a little too wide rather than too narrow, for each font a community can have.
 */
final class Room
{
    /** Windows the row is worked out for, from the widest. Below the last one there's only the Menu. */
    public const WINDOWS = [1280, 1024];

    /** The row's words, in pixels. */
    private const SIZE = 15;

    private const MORE = 84;

    /**
     * How wide the words are, in ems. An ordinary small letter is .6; the others are more or less than that.
     * Measured with 62 words in 17 scripts in the fonts communities have (MenuRoomTest has them).
     */
    public static function ems(string $words): float
    {
        $words = (string) preg_replace('/\p{Mn}+|\p{Cf}+/u', '', $words); // marks over a letter take no room
        $ems = .6 * mb_strlen($words);
        foreach ([
            '/[ijlI|.,:;!\'’ ]/u' => -.3, '/[frtJ()\/"-]/u' => -.15, '/[mwM@%]/u' => .32, '/W/u' => .5, '/(?![IJMW])\p{Latin}(?<=\p{Lu})/u' => .17,
            '/[жмшщюыфЖМШЩЮЫФΩ]/u' => .3, '/(?![ЖМШЩЮЫФΩ])[\p{Cyrillic}\p{Greek}\p{Armenian}](?<=\p{Lu})/u' => .15, '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}ー]/u' => .42, '/\p{Extended_Pictographic}(?<![0-9#*])/u' => .8,
            '/&/u' => .2, '/[GOQ]/u' => .05, '/\p{Arabic}/u' => -.1, '/[\p{Bengali}\p{Armenian}\p{Tamil}\p{Malayalam}\p{Telugu}\p{Kannada}\p{Sinhala}]/u' => .12, '/[\p{Thai}\p{Lao}\p{Georgian}\p{Khmer}\p{Myanmar}]/u' => .04,
        ] as $some => $more) {
            $ems += $more * preg_match_all($some, $words);
        }

        return round($ems, 2);
    }

    /**
     * The links that go under "More" in a window this wide, by their place in the list. The owner says which go first and
     * which stay longest; the others go by their place, from the end. The one that looks like a button always stays.
     *
     * @param  list<array<string, mixed>>  $items  as Menus::draw() gives them
     * @param  float  $taken  what stands beside the row: name or logo, search, signing in …
     * @return list<int>
     */
    public static function over(array $items, int $window, float $taken): array
    {
        $room = min($window, 1200) - 48 - $taken;
        $wide = array_map(fn (array $i): float => self::item($i, $window), $items);
        $sum = array_sum($wide);
        if ($sum <= $room) {
            return [];
        }
        $over = [];
        foreach (['first', '', 'last'] as $which) {
            for ($n = count($items) - 1; $n >= 0 && $sum + self::MORE > $room; $n--) {
                if (($items[$n]['room'] ?? '') === $which && ! isset($items[$n]['button'])) {
                    $over[] = $n;
                    $sum -= $wide[$n];
                }
            }
        }
        sort($over);

        return $over;
    }

    /**
     * What stands beside the row, for a visitor or a member.
     *
     * @param  float|null  $logo  how wide the owner's logo is (Theme::logoWidth), or null: then the name stands there
     * @param  int  $added  how many things extensions put there
     * @param  bool  $short  the name may be cut short: it gives way before two or three links do
     */
    public static function beside(string $name, ?float $logo, bool $member, string $signIn, ?string $join, int $added, bool $short = false): float
    {
        $brand = $logo ?? 40 + ($short ? 70 : 18 * 1.12 * self::ems($name)); // the name is bigger and bolder
        $end = $member ? 4 * 44 + 3 * 10 : 44 + 10 + 24 + self::SIZE * 1.05 * self::ems($signIn) + ($join === null ? 0 : 10 + 36 + self::SIZE * 1.05 * self::ems($join));

        return min($brand, 260) + $end + 2 * 20 + $added * 54;
    }

    /** @param array<string, mixed> $item */
    private static function item(array $item, int $window): float
    {
        return self::SIZE * self::ems((string) $item['label']) + (isset($item['button']) ? 44 : ($window >= 1280 ? 24 : 20))
            + (isset($item['kids']) ? 18 : 0) + (($item['tab'] ?? false) ? 18 : 0) + 4;
    }
}
