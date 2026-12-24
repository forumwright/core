<?php

namespace Forumwright\Helper;

/** Which language a text is in, when that is plain to see: by its letters, or by the small words every sentence has. */
final class Language
{
    private const SMALL = [
        'en' => 'the and is are you your this that with for not have was when what how to of it i my can does but',
        'de' => 'der die das und ist sind nicht ich sie wie mit für auf ein eine wenn aber dann den dem zu wir mein kann',
        'fr' => 'le les des est vous pas une dans pour avec sur je que qui mais nous votre mon comment ne et du',
        'es' => 'el los las es una para con por no que se mi como pero cuando su está del al y más',
        'it' => 'il gli è una per con non che si mio come ma quando della sono nel anche ho',
        'pt' => 'os uma para com não que se meu como mas quando são você do da em um está',
        'nl' => 'de het een is niet ik je met voor op dat en van als maar wij kan mijn hoe naar',
        'pl' => 'nie jest się na do że to jak ale czy mój mam przez dla po od',
        'sv' => 'och är det inte jag att en ett som på med för när men kan min hur av',
    ];

    public static function of(string $text): ?string
    {
        $letters = max(1, preg_match_all('/\p{L}/u', $text));
        foreach (['ja' => '\p{Hiragana}\p{Katakana}', 'ko' => '\p{Hangul}', 'zh' => '\p{Han}', 'cyrillic' => '\p{Cyrillic}', 'ar' => '\p{Arabic}', 'he' => '\p{Hebrew}', 'el' => '\p{Greek}', 'th' => '\p{Thai}', 'hi' => '\p{Devanagari}'] as $name => $class) {
            if (preg_match_all('/['.$class.']/u', $text) / $letters > ($name === 'ja' ? 0.15 : 0.4)) {
                return $name;
            }
        }
        $words = Shared::words($text);
        $found = array_map(fn (string $small): int => count(array_intersect($words, explode(' ', $small))), self::SMALL);
        arsort($found);
        [$first, $second] = array_values($found);

        return $first >= 3 && $first >= $second * 1.5 ? (string) array_key_first($found) : null;
    }

    /** Only when both are plain to see and differ. */
    public static function differ(string $a, string $b): bool
    {
        $x = self::of($a);
        $y = self::of($b);

        return $x !== null && $y !== null && $x !== $y;
    }
}
