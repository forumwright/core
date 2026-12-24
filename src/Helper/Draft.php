<?php

namespace Forumwright\Helper;

use Forumwright\Content\RichText;

/**
 * What the model wrote, checked by us. It counts only when it's sure and every step has a source we gave it; anything else
 * is for a person. The HTML and the list of sources are ours: the model never writes a link or a tag.
 *
 * @phpstan-type Source array{n: int, type: string, id: int, anchor: string|null, heading: string}
 * @phpstan-type Offer array{title: string, text: string, commands: bool, source: Source}
 */
final readonly class Draft
{
    private const MOST = 6000;

    /** @param list<Source> $sources */
    private function __construct(public string $kind, public string $html, public array $sources, public string $why, public string $problem, public string $missing) {}

    /**
     * @param  array<string, mixed>|null  $form
     * @param  array<int, Offer>  $offered  number => what it was given
     */
    public static function from(?array $form, array $offered, string $said, string $rules, bool $mayAsk): self
    {
        $line = fn (string $key): string => mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_string($form[$key] ?? null) ? $form[$key] : '')), 0, 400);
        $person = fn (string $why): self => new self('person', '', [], $why, $line('problem'), $line('missing'));
        if ($form === null) {
            return $person('broken');
        }
        if (($form['do'] ?? null) === 'ask') {
            $question = $line('question');

            return match (true) {
                $question === '' || ! $mayAsk => $person('unsure'),
                ($bad = self::bad($question, $said, $rules) ?? (self::link($question) ? 'link' : null) ?? self::unfounded('text', $question, [])) !== null => $person($bad),
                default => new self('ask', '<p>'.self::inline($question).'</p>', [], '', $line('problem'), $line('missing')),
            };
        }
        if (($form['do'] ?? null) !== 'answer' || ($form['sure'] ?? null) !== 'yes' || ! is_array($form['parts'] ?? null)) {
            return $person('unsure');
        }
        $parts = $sources = [];
        $lost = 0;
        foreach (array_slice(array_values($form['parts']), 0, 20) as $part) {
            $text = is_array($part) && is_string($part['text'] ?? null) ? trim($part['text']) : '';
            if ($text === '') {
                continue;
            }
            $kind = $part['kind'] ?? 'text';
            $numbers = array_values(array_filter((array) ($part['sources'] ?? []), fn ($n): bool => is_int($n) && isset($offered[$n])));
            if ($numbers === []) {
                if ($kind !== 'text') {
                    return $person('no_source'); // a list of steps with one missing would send people wrong
                }
                $lost++;

                continue;
            }
            if (($bad = self::unfounded($kind, $text, array_map(fn (int $n): array => $offered[$n], $numbers))) !== null) {
                return $person($bad);
            }
            foreach ($numbers as $n) {
                $sources[$n] ??= ['n' => count($sources) + 1] + $offered[$n]['source'];
            }
            $parts[] = [$kind, $text, array_values(array_unique(array_map(fn (int $n): int => $sources[$n]['n'], $numbers)))];
        }
        if ($parts === [] || $lost >= count($parts)) {
            return $person('no_source');
        }
        // A command may hold an address when a guide has all of it (unfounded); what people read never does.
        $read = implode("\n", array_column(array_filter($parts, fn (array $p): bool => $p[0] !== 'code'), 1));
        if (($bad = self::bad(implode("\n", array_column($parts, 1)), $said, $rules) ?? (self::link($read) ? 'link' : null)) !== null) {
            return $person($bad);
        }

        return new self('answer', self::html($parts), array_values($sources), '', $line('problem'), $line('missing'));
    }

    /**
     * A command or an address that isn't word for word in the sources this part names.
     *
     * @param  list<Offer>  $named
     */
    private static function unfounded(string $kind, string $text, array $named): ?string
    {
        $texts = fn (array $from): array => array_values(array_map(fn (array $o): string => $o['title']."\n".$o['source']['heading']."\n".$o['text'], $from));
        $commands = $texts(array_filter($named, fn (array $o): bool => $o['commands']));
        $guides = $texts(array_filter($named, fn (array $o): bool => $o['source']['type'] === Passage::ARTICLE));
        foreach ($kind === 'code' ? [$text] : Literal::commands($text) as $command) {
            if (! Literal::in($command, self::link($command) ? $guides : $commands)) {
                return 'command';
            }
        }
        foreach (Literal::addresses($text) as $address) {
            if (! Literal::names($address, $guides)) {
                return 'link';
            }
        }

        return null;
    }

    private static function link(string $text): bool
    {
        return preg_match('~\w://|\bwww\.|\bmailto:|[\w.+-]+@[\w-]+\.\w~iu', $text) === 1;
    }

    private static function bad(string $text, string $said, string $rules): ?string
    {
        return match (true) {
            mb_strlen($text) > self::MOST => 'broken',
            Shared::has($text, $rules, 10) => 'rules',
            Language::differ($said, $text) => 'language',
            default => null,
        };
    }

    /** @param list<array{string, string, list<int>}> $parts */
    private static function html(array $parts): string
    {
        $out = '';
        $list = false;
        foreach ($parts as $i => [$kind, $text, $numbers]) {
            $read = self::inline($text).implode('', array_map(fn (int $n): string => ' '.RichText::NUMBER.'['.$n.']', $numbers)); // Shown makes them links
            if ($kind === 'step') {
                $out .= ($list ? '' : '<ol>').'<li>'.$read;
                $list = true;
                // What to copy belongs to its step, so the numbers go on after it.
                $out .= ($parts[$i + 1][0] ?? '') === 'code' ? '' : '</li>';

                continue;
            }
            if ($kind === 'code' && $list) {
                $out .= '<pre><code>'.e($text).'</code></pre>'.(($parts[$i + 1][0] ?? '') === 'code' ? '' : '</li>');

                continue;
            }
            $out .= ($list ? '</ol>' : '').($kind === 'code' ? '<pre><code>'.e($text).'</code></pre>' : '<p>'.$read.'</p>');
            $list = false;
        }

        return $out.($list ? '</ol>' : '');
    }

    private static function inline(string $text): string
    {
        $text = e((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/^(?:\d+[.)]|[-*•])\s+|(?<=[\s.,;:!?])\[\d{1,2}\]/u', '', $text)));

        return (string) preg_replace(['/\*\*([^*]+)\*\*/u', '/`([^`]+)`/u'], ['<strong>$1</strong>', '<code>$1</code>'], $text);
    }
}
