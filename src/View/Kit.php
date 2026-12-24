<?php

namespace Forumwright\View;

use Forumwright\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\View\ComponentAttributeBag;

/** What the toolkit's parts (<x-fw::button> and the others, in resources/views/toolkit) share. */
final class Kit
{
    public const PREFIX = 'fw';

    /** @var array<string, true> */
    private static array $noted = [];

    /** <x-fw::…> is the toolkit's alone. An extension that puts components of its own there is switched off, with this as the reason. */
    public static function keepPrefix(Application $app): void
    {
        if (! $app->resolved('blade.compiler')) {
            return; // nobody has registered a component yet
        }
        $blade = $app->make('blade.compiler');
        $taken = isset($blade->getClassComponentNamespaces()[self::PREFIX]) || isset($blade->getAnonymousComponentNamespaces()[self::PREFIX])
            || in_array(self::PREFIX, array_column($blade->getAnonymousComponentPaths(), 'prefix'), true)
            || array_filter(array_keys($blade->getClassComponentAliases()), fn ($name) => str_starts_with((string) $name, self::PREFIX.'::')) !== [];
        if ($taken) {
            throw new \LogicException('It registers components under "'.self::PREFIX.'", which belongs to Forumwright\'s own toolkit. They need another name, such as the extension\'s.');
        }
    }

    /** A value from a short list. Anything else gives the first one, and a log line for whoever wrote the page. */
    public static function pick(string $part, string $option, mixed $value, string ...$allowed): string
    {
        if (is_string($value) && in_array($value, $allowed, true)) {
            return $value;
        }
        self::note("<x-fw::{$part}> has no {$option} \"".(is_scalar($value) ? $value : get_debug_type($value)).'". It can be: '.implode(', ', $allowed));

        return $allowed[0];
    }

    /** Never breaks a page over a mistake in one: once per request, in the log. */
    public static function note(string $what): void
    {
        if (! isset(self::$noted[$what])) {
            self::$noted[$what] = true;
            Log::warning('Toolkit: '.$what.'.');
        }
    }

    /** An address given as an option: web, email, phone and this site's own. Never javascript: or anything else that runs. */
    public static function href(mixed $url): ?string
    {
        $url = is_scalar($url) || $url instanceof \Stringable ? trim((string) $url) : '';
        // Browsers skip control characters and spaces inside a scheme ("java\nscript:"), so look at it without them.
        $bare = (string) preg_replace('/[\x00-\x20\x7F-\x9F\x{200B}-\x{200F}\x{2028}-\x{202F}\x{FEFF}]+/u', '', mb_scrub($url));
        if ($url === '' || (preg_match('/^([^\/?#]*?):/', $bare, $m) && ! in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true))) {
            if ($url !== '') {
                self::note('a link was left out, because its address starts with "'.mb_substr($bare, 0, 20).'"');
            }

            return null;
        }

        return $url;
    }

    /**
     * What an option list may add to a tag: Livewire, Alpine, data- and aria- attributes, id, rel, target … never on… and
     * never the address, which has its own option.
     *
     * @param  array<string, mixed>  $item
     * @param  list<string>  $own
     */
    public static function extra(array $item, array $own): ComponentAttributeBag
    {
        $item = array_filter($item, fn ($k) => ! in_array($k, $own, true) && ! preg_match('/^(on|href$|style$|srcdoc$|formaction$)/i', (string) $k)
            && preg_match('/^[a-zA-Z@:][\w@:.-]*$/', (string) $k), ARRAY_FILTER_USE_KEY);

        // The bag prints values as they are (it expects Blade to have escaped them), so escape them here.
        return new ComponentAttributeBag(array_map(fn ($v) => is_bool($v) || $v === null ? $v : e(is_scalar($v) || $v instanceof \Stringable ? (string) $v : ''), $item));
    }

    /** "guests[0][name]" as the validator calls it: "guests.0.name". */
    public static function key(string $name): string
    {
        return rtrim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    }

    /** What was typed before a form came back with a mistake. Two forms on one page that use the same name can't be told apart. */
    public static function old(?string $name, mixed $value): mixed
    {
        return $name === null || $name === '' ? $value : old(self::key($name), $value);
    }

    /** Whether Livewire or Alpine holds this control's value: then nothing is sent with a form, and nothing comes back. */
    public static function live(ComponentAttributeBag $attributes): bool
    {
        return $attributes->whereStartsWith(['wire:model', 'x-model'])->isNotEmpty();
    }

    /**
     * What was ticked before a form came back with a mistake. A browser sends nothing for an unticked box, which looks the
     * same as a box in another form on the page. So each box says it was there, with its name in a hidden "_shown[]" field;
     * the box's own name still arrives only when it's ticked.
     */
    public static function ticked(string $name, mixed $value): mixed
    {
        $key = self::key($name);

        return session()->hasOldInput($key) || in_array($key, (array) session()->getOldInput('_shown'), true) ? session()->getOldInput($key) : $value;
    }

    /** The hidden field that ticked() looks for. It goes where its box goes, and stays away when the box can't be changed. */
    public static function shown(string $name, ComponentAttributeBag $attributes): HtmlString
    {
        if ($attributes->get('disabled', false) !== false) {
            return new HtmlString('');
        }
        $form = $attributes->get('form');

        return new HtmlString('<input type="hidden" name="_shown[]" value="'.e(self::key($name)).'"'.(is_string($form) ? ' form="'.e($form, false).'"' : '').'>');
    }

    /**
     * Ties a field's label, help and mistake to the first control inside it, whichever it is: ours or plain HTML.
     *
     * @param  list<string>  $about  which of "help" and "error" the field shows: their ids are the control's own id with that behind it
     * @return array{0: string, 1: string} the HTML, and the control's id
     */
    public static function tie(string $html, string $id, array $about, bool $wrong): array
    {
        $html = (string) preg_replace_callback('/<(input|select|textarea)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i', function (array $m) use (&$id, $about, $wrong, &$done) {
            if ($done || preg_match('/\stype\s*=\s*["\']?hidden\b/i', $m[2])) {
                return $m[0];
            }
            $done = true;
            $rest = $m[2];
            $new = '';
            if (preg_match('/\sid\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $rest, $has)) {
                $id = html_entity_decode($has[1] !== '' ? $has[1] : ($has[2] ?? ''), ENT_QUOTES);
            } else {
                $new .= ' id="'.e($id).'"';
            }
            $about = array_map(fn (string $what) => $id.'-'.$what, $about);
            if ($about !== []) {
                if (preg_match('/\saria-describedby\s*=\s*"([^"]*)"/i', $rest, $has)) {
                    $rest = str_replace($has[0], '', $rest);
                    array_unshift($about, html_entity_decode($has[1], ENT_QUOTES));
                }
                $new .= ' aria-describedby="'.e(implode(' ', $about)).'"';
            }
            if ($wrong && ! preg_match('/\saria-invalid\b/i', $rest)) {
                $new .= ' aria-invalid="true"';
            }

            return '<'.$m[1].$new.$rest.'>';
        }, $html);
        if (trim((string) preg_replace('/<!--.*?-->/s', '', $html)) === '') {
            self::note("the field \"{$id}\" has nothing in it: put an input, select or textarea between its tags");
        }

        return [$html, $id];
    }

    /**
     * Whether an avatar may show its member as online. The member's own choice decides, whatever the extension asks:
     * "my connections" shows nothing here, because finding out who is one would cost a query for every avatar.
     */
    public static function online(?User $member): bool
    {
        $has = $member?->getAttributes() ?? [];
        if ($member === null || ! isset($has['last_seen_at'], $has['online_to'], $has['show_online']) || ! $member->last_seen_at?->gt(now()->subMinutes(5))) {
            return false;
        }

        return ($member->online_to === 'everyone' && $member->show_online) || (int) auth()->id() === (int) $member->id;
    }

    /**
     * The page numbers to show: the first, the last, and the ones around where you are; null is a gap.
     *
     * @param  LengthAwarePaginator<int, mixed>  $pages
     * @return list<int|null>
     */
    public static function numbers(LengthAwarePaginator $pages): array
    {
        [$last, $at] = [max(1, $pages->lastPage()), $pages->currentPage()];
        $show = array_values(array_unique(array_filter([1, $at - 1, $at, $at + 1, $last], fn (int $n) => $n >= 1 && $n <= $last)));
        $out = [];
        foreach ($show as $i => $n) {
            if ($i > 0 && $n - $show[$i - 1] === 2) {
                $out[] = $n - 1; // a gap of one is that page
            } elseif ($i > 0 && $n - $show[$i - 1] > 2) {
                $out[] = null;
            }
            $out[] = $n;
        }

        return $out;
    }
}
