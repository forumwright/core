<?php

namespace Forumwright\Joining;

use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The owner's own questions on the sign-up form. They live in the settings, which every page reads anyway: a community
 * without questions pays nothing for this. What comes out of here is always whole and within its limits, whatever was saved.
 *
 * @phpstan-type Question array{id: string, kind: string, text: string, help: string, required: bool, options: list<string>, link: array{words: string, to: string}|null}
 * @phpstan-type Answer array{kind: string, q: string, a: string|list<string>|bool|null}
 */
final class Questions
{
    public const KEY = 'joining.questions';

    /** Why somebody isn't asked: they came to buy something, or were invited. The team reads it where the answers would be. */
    public const BUYS = 'buys';

    public const INVITED = 'invited';

    /** Session key: why, and until when, nobody asks this browser anything. */
    private const SPARED = 'joining.spared';

    /** Each question more is one more reason to close the page. */
    public const MOST = 5;

    /** The kinds, and how long an answer in their own words may be. */
    public const KINDS = ['long' => 500, 'short' => 150, 'one' => 0, 'many' => 0, 'tick' => 0];

    public const TEXT = 120;

    public const OPTION = 60;

    public const LEAST_OPTIONS = 2;

    public const MOST_OPTIONS = 8;

    public const LINK = 40;

    public function __construct(private readonly Settings $settings) {}

    /** Off from the start. Off keeps the questions, and asks nobody. */
    public function on(): bool
    {
        return ($this->read()['on'] ?? false) === true;
    }

    /** @return list<Question> what the owner wrote, also while nobody is asked */
    public function all(): array
    {
        return self::clean($this->read()['list'] ?? null);
    }

    /** @return list<Question> what somebody who joins now is asked */
    public function asked(): array
    {
        return $this->on() ? $this->all() : [];
    }

    /**
     * What the form asks in this browser: nothing of somebody who came to buy, or who was invited.
     *
     * @return list<Question>
     */
    public function onForm(): array
    {
        return $this->spared() === null ? $this->asked() : [];
    }

    /** Why this browser isn't asked what others are. Null: it is, or nobody is. */
    public function spared(): ?string
    {
        if ($this->asked() === []) {
            return null;
        }
        [$why, $until] = array_pad((array) session(self::SPARED), 2, 0);

        return in_array($why, [self::BUYS, self::INVITED], true) && (int) $until > now()->getTimestamp() ? $why : null;
    }

    /** Paying is a yes, and so is an invitation: for the next hour this browser isn't asked anything. */
    public function spare(string $why): void
    {
        if ($this->asked() !== []) {
            session()->put(self::SPARED, [$why, now()->addHour()->getTimestamp()]);
        }
    }

    /** The way to sign in or join from something that's for sale. Signed and for two hours: nobody gets around the questions by typing a word. */
    public function buyersWay(string $route): string
    {
        return $this->asked() === [] ? route($route) : URL::temporarySignedRoute($route, now()->addHours(2), ['buy' => 1]);
    }

    /** Both forms ask this when they open. */
    public function spareBuyer(): void
    {
        if (request()->query('buy') !== null && request()->hasValidSignature()) {
            $this->spare(self::BUYS);
        }
    }

    /** @param array<mixed> $list */
    public function save(array $list, bool $on): void
    {
        $this->settings->set(self::KEY, ['on' => $on, 'list' => self::clean($list)]);
    }

    /**
     * What somebody answered, ready to be kept: with the words of each question as they were that day.
     *
     * @param  array<mixed>  $given  question id => what they wrote, picked or ticked
     * @return list<Answer>
     *
     * @throws ValidationException one message per question, under "answers.<id>"
     */
    public function check(array $given): array
    {
        $kept = $wrong = [];
        foreach ($this->onForm() as $q) {
            $v = $given[$q['id']] ?? null;
            $most = self::KINDS[$q['kind']];
            $a = match ($q['kind']) {
                'long', 'short' => is_string($v) ? self::words($v, lines: $q['kind'] === 'long') : '',
                'one' => is_string($v) && in_array($v, $q['options'], true) ? $v : '',
                'many' => array_values(array_filter($q['options'], fn (string $o): bool => is_array($v) && in_array($o, $v, true))),
                default => $v === true,
            };
            $none = in_array($a, ['', [], false], true);
            if ($none && $q['required']) {
                $wrong['answers.'.$q['id']] = __('forumwright::joining.need_'.$q['kind']);
            } elseif (is_string($a) && $most > 0 && mb_strlen($a) > $most) {
                $wrong['answers.'.$q['id']] = __('forumwright::joining.too_long', ['most' => $most]);
            }
            $kept[] = ['kind' => $q['kind'], 'q' => $q['text'], 'a' => $q['kind'] === 'tick' ? $a : ($none ? null : $a)];
        }
        if ($wrong !== []) {
            throw ValidationException::withMessages($wrong);
        }

        return $kept;
    }

    /**
     * Strangers' words are plain text: no control characters, and none that turn the direction of what stands around them.
     * They're escaped where they're shown, and nothing makes a link of them.
     */
    public static function words(string $text, bool $lines = false): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", mb_scrub($text, 'UTF-8'));
        $text = (string) preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text); // keyboards write them inside a sentence: nothing in their place
        $text = (string) preg_replace('/(?!\n)\p{Cc}/u', ' ', $text);

        return $lines ? trim((string) preg_replace(['/[^\S\n]+/u', '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], $text)) : Str::squish($text);
    }

    /** @return array<mixed> */
    private function read(): array
    {
        $saved = $this->settings->get(self::KEY);

        return is_array($saved) ? $saved : [];
    }

    /** @return list<Question> */
    public static function clean(mixed $list): array
    {
        $line = fn (mixed $v, int $most): string => is_string($v) ? trim(mb_substr(self::words($v), 0, $most)) : '';
        $out = [];
        foreach (is_array($list) ? $list : [] as $q) {
            if (! is_array($q) || ! isset(self::KINDS[$kind = is_string($q['kind'] ?? null) ? $q['kind'] : '']) || ($text = $line($q['text'] ?? null, self::TEXT)) === '') {
                continue;
            }
            $picks = in_array($kind, ['one', 'many'], true);
            $options = $picks && is_array($q['options'] ?? null) ? array_slice(array_values(array_unique(array_filter(array_map(fn (mixed $o): string => $line($o, self::OPTION), $q['options']), fn (string $o): bool => $o !== ''))), 0, self::MOST_OPTIONS) : [];
            if ($picks && count($options) < self::LEAST_OPTIONS) {
                continue; // nothing to pick from
            }
            $id = is_string($q['id'] ?? null) && preg_match('/^[a-z0-9]{4,12}$/', $q['id']) === 1 && ! isset($out[$q['id']]) ? $q['id'] : self::id();
            $out[$id] = ['id' => $id, 'kind' => $kind, 'text' => $text, 'help' => $line($q['help'] ?? null, self::TEXT), 'required' => ($q['required'] ?? false) === true, 'options' => $options, 'link' => $kind === 'tick' ? self::link($q['link'] ?? null, $line) : null];
        }

        return array_slice(array_values($out), 0, self::MOST);
    }

    /** Begins with a letter, so it's never a number to PHP or to a browser. */
    public static function id(): string
    {
        return 'q'.Str::lower(Str::random(7));
    }

    /**
     * The owner's own link beside a box to tick: a page of the site, or a web address.
     *
     * @param  \Closure(mixed, int): string  $line
     * @return array{words: string, to: string}|null
     */
    private static function link(mixed $link, \Closure $line): ?array
    {
        $words = $line(is_array($link) ? $link['words'] ?? null : null, self::LINK);
        $to = $line(is_array($link) ? $link['to'] ?? null : null, 500);

        return $words !== '' && preg_match('~^(https?://[^\s/\\\\]|/(?![/\\\\]))\S*$~i', $to) === 1 ? ['words' => $words, 'to' => $to] : null;
    }
}
