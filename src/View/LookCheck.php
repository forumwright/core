<?php

namespace Forumwright\View;

use Forumwright\Forumwright;
use Symfony\Component\Finder\Finder;

/**
 * Reads views and stylesheets for what would make an extension look out of place: colors that don't follow the
 * community's theme, left and right where a language may read the other way, parts of the toolkit that don't exist, and
 * pictures and buttons a screen reader can't name. And its classes, for admin pages without the band they all begin with. A line that has to break a rule says why: "look: a brand's logo".
 */
final class LookCheck
{
    private const COLOR = '/(?<![\w&\/#])#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})\b(?![\w-])|\b(?:rgba?|hsla?)\(/i';

    private const SIDES = '/\b(?:margin|padding|border)-(?:left|right)\b|(?<![\w-])(?:left|right)\s*:\s*(?:-?[\d.]|auto|calc|var|m(?:in|ax)\()|text-align\s*:\s*(?:left|right)|float\s*:\s*(?:left|right)/';

    private const SIDE_CLASSES = '/(?<![\w-])-?(?:ml|mr|pl|pr|left|right|rounded-[lr]|rounded-[tb][lr]|border-[lr]|scroll-m[lr]|scroll-p[lr])-[\w\[]|(?<![\w-])text-(?:left|right)(?![\w-])/';

    private const VALUES = [
        'look' => ['primary', 'ghost', 'quiet', 'danger'], 'size' => ['normal', 'small'],
        'tone' => ['button' => [], 'badge' => ['neutral', 'accent', 'ok', 'danger'], 'notice' => ['info', 'ok', 'danger']],
    ];

    /** What a page in the admin extends, by its full name. */
    private const PAGES = '/^Filament\\\\(?:Pages\\\\(?:Page|SettingsPage)|Resources\\\\Pages\\\\\w+)$/';

    /** @return list<array{file: string, line: int, rule: string, say: string}> */
    public function folder(string $path): array
    {
        $found = $this->pages($path);
        foreach (Finder::create()->files()->in($path)->exclude(['vendor', 'node_modules', 'dist', 'build'])->name(['*.blade.php', '*.css'])->sortByName() as $file) {
            array_push($found, ...$this->text($file->getContents(), $file->getRelativePathname()));
        }

        return $found;
    }

    /** @return list<array{file: string, line: int, rule: string, say: string}> */
    public function text(string $text, string $file): array
    {
        $found = [];
        $lines = explode("\n", $text);
        $allowed = fn (int $n) => preg_match('/\blook:\s*\S/', ($lines[$n - 1] ?? '').(preg_match('/^\s*(?:\{\{--|\/\*)/', $lines[$n - 2] ?? '') ? $lines[$n - 2] : '')) === 1;
        $say = function (int $line, string $rule, string $what) use (&$found, $file, $allowed): void {
            if (! $allowed($line)) {
                $found[] = ['file' => $file, 'line' => $line, 'rule' => $rule, 'say' => $what];
            }
        };
        $css = str_ends_with($file, '.css');
        foreach ($lines as $i => $line) {
            // Links to a place on the page look like colors (#add), and a shadow in black is a shadow under every theme.
            $bare = (string) preg_replace(['/\b(?:href|action|for|id)="[^"]*"/', '/rgba?\(\s*0[\s,]+0[\s,]+0\s*[\/,][^)]*\)/', '/\'href\'\s*=>\s*\'[^\']*\'/'], '', $line);
            if (preg_match(self::COLOR, $bare, $m)) {
                $say($i + 1, 'color', "{$m[0]} is the same in every theme. Use one of the theme's colors, such as var(--fw-accent) or text-fw-muted.");
            }
            if (preg_match(self::SIDES, $bare, $m) || (! $css && preg_match(self::SIDE_CLASSES, $bare, $m))) {
                $say($i + 1, 'side', trim($m[0]).' stays put where people read from right to left. Use start and end: ms-, pe-, start-, margin-inline-start.');
            }
        }
        if ($css) {
            return $found;
        }
        $at = fn (int $offset) => substr_count($text, "\n", 0, $offset) + 1;
        preg_match_all('/<x-fw::([\w.-]+)((?:[^>"\']|"[^"]*"|\'[^\']*\'|(?<=[-=])>)*?)(\/?)>/', $text, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($tags as $tag) {
            [$part, $rest, $line] = [$tag[1][0], ' '.$tag[2][0], $at($tag[0][1])];
            if (! is_file(Forumwright::path("resources/views/toolkit/{$part}.blade.php"))) {
                $say($line, 'part', "There is no <x-fw::{$part}>. The gallery (Admin, Extensions, For developers) shows every part.");

                continue;
            }
            foreach (['look' => self::VALUES['look'], 'size' => in_array($part, ['avatar', 'icon'], true) ? [] : self::VALUES['size'], 'tone' => self::VALUES['tone'][$part] ?? []] as $option => $may) {
                if ($may !== [] && preg_match('/\s'.$option.'="([^"{$]*)"/', $rest, $m) && ! in_array($m[1], $may, true)) {
                    $say($line, 'part', "<x-fw::{$part}> has no {$option} \"{$m[1]}\". It can be: ".implode(', ', $may).'.');
                }
            }
            if (preg_match($part === 'icon' ? '/\sname="([^":{$]+)"/' : '/\sicon="([^":{$]+)"/', $rest, $m) && ! isset(Icons::PATHS[$m[1]])) {
                $say($line, 'part', "There is no icon named \"{$m[1]}\". The gallery lists them all.");
            }
            if ($part === 'button' && $tag[3][0] === '/' && ! preg_match('/\s:?(?:label|aria-label)=/', $rest)) {
                $say($line, 'name', 'This button is only an icon, so a screen reader has nothing to say. Give it label="…".');
            }
        }
        // The band stands first, and has one main button. Behind an @if there may be another one, for another state.
        if (preg_match('/<x-filament-panels::page\b[^>]*>(.*?)<x-forumwright::admin\.hero\b/s', $text, $before, PREG_OFFSET_CAPTURE)
            && preg_match('/<(?:h[1-3]|form|table|x-fw::(?:card|table|page)|x-filament::section)\b|\{\{\s*\$this->(?:form|table|content)\b/', $before[1][0], $m, PREG_OFFSET_CAPTURE)) {
            $say($at($before[1][1] + $m[0][1]), 'band', 'The band stands first on an admin page. Put <x-forumwright::admin.hero> before this.');
        }
        preg_match_all('/<x-forumwright::admin\.hero\b(?:[^>"]|"[^"]*")*(?<!\/)>(.*?)<\/x-forumwright::admin\.hero>/s', $text, $bands, PREG_OFFSET_CAPTURE);
        foreach ($bands[1] as [$in, $offset]) {
            if (substr_count($in, 'fh-do') > 1 && ! preg_match('/@(?:if|else|unless|can|auth|isset|switch)/', $in)) {
                $say($at($offset + (int) strrpos($in, 'fh-do')), 'band', 'A band has one main button. Put the others further down on the page.');
            }
        }
        preg_match_all('/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $text, $pictures, PREG_OFFSET_CAPTURE);
        foreach ($pictures[0] as [$tag, $offset]) {
            if (! preg_match('/\s:?alt\b/i', $tag)) {
                $say($at($offset), 'name', 'This picture has no alt. Say what it shows, or alt="" when it only decorates.');
            }
        }
        preg_match_all('/<button\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/button>/is', $text, $buttons, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($buttons as $button) {
            if (! preg_match('/aria-label|\stitle=|\{\{\s*\$attributes/i', $button[1][0]) && ! preg_match('/<x-fw::icon\b[^>]*\s:?label=/', $button[2][0]) && trim((string) preg_replace('/<svg.*?<\/svg>|<[^>]*>|&\w+;/s', '', $button[2][0])) === '') {
                $say($at($button[0][1]), 'name', 'This button has no words. Give it aria-label="…".');
            }
        }
        usort($found, fn ($a, $b) => $a['line'] <=> $b['line']);

        return $found;
    }

    /**
     * The admin pages and lists in a folder's classes that bring no band: neither with HasHero, their own or a parent's, nor in their
     * view. Whether a view draws it on every tab isn't something the text can tell.
     *
     * @return list<array{file: string, line: int, rule: string, say: string}>
     */
    private function pages(string $path): array
    {
        $files = fn (string $name) => Finder::create()->files()->in($path)->exclude(['vendor', 'node_modules', 'dist', 'build', 'tests'])->name($name)->sortByName();
        $classes = [];
        foreach ($files('*.php') as $file) {
            $code = $file->getContents();
            if (str_ends_with($file->getFilename(), '.blade.php') || ! preg_match('/^((?:\w+\s+)*)class\s+(\w+)\s+extends\s+([\\\\\w]+)/m', $code, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $space = preg_match('/^namespace\s+([\\\\\w]+)\s*;/m', $code, $n) ? $n[1].'\\' : '';
            $parent = $m[3][0];
            [$first, $rest] = explode('\\', $parent, 2) + [1 => null];
            $parent = match (true) {
                $first === '' => (string) $rest,
                preg_match('/^use\s+([\\\\\w]+\\\\'.$first.'|[\\\\\w]+\s+as\s+'.$first.')\s*;/m', $code, $use) === 1 => trim((string) preg_replace('/\s+as\s+\w+$/', '', $use[1]), '\\').($rest === null ? '' : '\\'.$rest),
                default => $space.$parent,
            };
            $body = substr($code, $m[0][1]);
            $classes[$space.$m[2][0]] = ['name' => $m[2][0], 'parent' => $parent, 'abstract' => str_contains($m[1][0], 'abstract'), 'file' => $file->getRelativePathname(), 'line' => substr_count($code, "\n", 0, $m[2][1]) + 1,
                'band' => preg_match('/^\s*use\s+[^;(]*\bHasHero\b/m', $body) === 1, 'view' => preg_match('/\$view\s*=\s*[\'"]([^\'"]+)[\'"]/', $body, $v) ? $v[1] : null, 'said' => preg_match('/\blook:\s*\S/', implode(array_slice(explode("\n", $code), max(0, substr_count($code, "\n", 0, $m[2][1]) - 1), 2))) === 1];
        }
        $draws = function (string $view, int $deep = 0) use ($files, &$draws): bool {
            $end = str_replace('.', '/', (string) preg_replace('/^.*::/', '', $view)).'.blade.php';
            foreach ($files('*.blade.php') as $file) {
                if (str_ends_with('/'.str_replace('\\', '/', $file->getRelativePathname()), '/'.$end)) {
                    $text = $file->getContents();
                    preg_match_all('/@include\w*\(\s*[\'"]([^\'"]+)[\'"]/', $text, $others);

                    return str_contains($text, '<x-forumwright::admin.hero') || ($deep < 4 && array_filter($others[1], fn (string $other) => $draws($other, $deep + 1)) !== []);
                }
            }

            return false;
        };
        $found = [];
        foreach ($classes as $class) {
            $band = false;
            $view = null;
            $last = '';
            for ($at = $class, $i = 0; $at !== null && $i < 9; $at = $classes[$last = $at['parent']] ?? null, $i++) {
                $band = $band || $at['band'];
                $view ??= $at['view'];
            }
            if ($class['abstract'] || $class['said'] || $band || preg_match(self::PAGES, $last) !== 1 || ($view !== null && $draws($view))) {
                continue;
            }
            $found[] = ['file' => $class['file'], 'line' => $class['line'], 'rule' => 'band', 'say' => "Every admin page begins with a band, and {$class['name']} brings none: it gets a plain one with your extension's name. Write \"use HasHero;\" in the class (Forumwright\\Admin\\HasHero) and say in hero() what stands there."];
        }

        return $found;
    }
}
