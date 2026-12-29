<?php

namespace Forumwright\Mail;

use Carbon\CarbonInterface;
use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Illuminate\Mail\Mailables\Content;

/**
 * One email, as every email of ours looks: a band that says what kind of news it is, who did it and what it's about, their
 * words, one button, and at the end why it came and how to change that. Everything put in here is plain text.
 *
 * @phpstan-type Face array{src: ?string, letter: string, color: string}
 * @phpstan-type Row array{html: string, text: string, url: string, face: ?Face, when: string}
 */
final class Frame
{
    public string $tag = '';

    public string $heading = '';

    public string $under = '';

    /** @var array{name: string, did: string, face: Face}|null */
    public ?array $who = null;

    /** @var list<array{int, string}> */
    public array $counts = [];

    /** A picture in place of the band. */
    public ?string $wide = null;

    /** A small one in the band. */
    public ?string $picture = null;

    /** The community's mark above the heading, in the middle, and more room: for the happiest ones. */
    public bool $air = false;

    /** @var list<array{string, mixed}> */
    public array $parts = [];

    public string $preview = '';

    public string $why = '';

    /** @var list<array{string, string}> words and address */
    public array $links = [];

    /** @param 'people'|'account'|'money'|'check' $tone */
    private function __construct(public readonly string $tone) {}

    /** Something people did: in the community's own color. */
    public static function people(): self
    {
        return new self('people');
    }

    public static function account(): self
    {
        return (new self('account'))->tag((string) __('forumwright::mail.tag_account'))->why((string) __('forumwright::mail.why_account'));
    }

    public static function money(): self
    {
        return (new self('money'))->tag((string) __('forumwright::mail.tag_money'))->why((string) __('forumwright::mail.why_money'));
    }

    /** They should look at something. */
    public static function check(): self
    {
        return (new self('check'))->tag((string) __('forumwright::mail.tag_check'));
    }

    public function tag(string $tag): self
    {
        $this->tag = $tag;

        return $this;
    }

    public function who(?User $user, string $name, string $did): self
    {
        $this->who = ['name' => $name, 'did' => $did, 'face' => app(Faces::class)->of($user, $name)];

        return $this;
    }

    public function heading(string $heading, string $under = ''): self
    {
        [$this->heading, $this->under] = [$heading, $under];

        return $this;
    }

    public function air(): self
    {
        $this->air = true;

        return $this;
    }

    /** What an inbox shows behind the subject. */
    public function preview(string $preview): self
    {
        $this->preview = $preview;

        return $this;
    }

    /** An extension's: across the whole width, or a small square one. Addresses of this site, as FromExtensions checks them. */
    public function picture(?string $wide, ?string $small): self
    {
        [$this->wide, $this->picture] = [$wide, $small];

        return $this;
    }

    /** @param list<array{int, string}> $counts */
    public function counts(array $counts): self
    {
        $this->counts = $counts;

        return $this;
    }

    public function text(string $text): self
    {
        return $this->part('text', $text);
    }

    /** Somebody's own words. */
    public function quote(string $words): self
    {
        return $this->part('quote', $words);
    }

    /** Who said the words below, when there's more than one of them. */
    public function person(?User $user, string $name): self
    {
        return $this->part('person', ['name' => $name, 'face' => app(Faces::class)->of($user, $name)]);
    }

    public function button(string $words, string $url): self
    {
        return $this->part('button', [$words, $url]);
    }

    /** Another way to go, as words with a line under them. */
    public function go(string $words, string $url): self
    {
        return $this->part('go', [$words, $url]);
    }

    /**
     * A page somebody shows in what they wrote.
     *
     * @param  array{title: string, name: ?string, host: string, url: string}|null  $page
     */
    public function card(?array $page): self
    {
        return $page === null ? $this : $this->part('card', ['title' => $page['title'], 'from' => ($page['name'] === null ? '' : $page['name'].' · ').$page['host'], 'url' => $page['url']]);
    }

    /** @param list<string> $lines */
    public function list(array $lines): self
    {
        return $lines === [] ? $this : $this->part('list', $lines);
    }

    public function small(string $text): self
    {
        return $this->part('small', $text);
    }

    public function note(string $title, string $text): self
    {
        return $this->part('note', [$title, $text]);
    }

    /** @param list<array{string, string}> $facts */
    public function facts(array $facts): self
    {
        return $facts === [] ? $this : $this->part('facts', $facts);
    }

    /** @param list<Row> $rows */
    public function rows(array $rows): self
    {
        return $this->part('rows', $rows);
    }

    public function why(string $why): self
    {
        $this->why = $why;

        return $this;
    }

    public function link(string $words, string $url): self
    {
        $this->links[] = [$words, $url];

        return $this;
    }

    public function content(): Content
    {
        return new Content(view: 'forumwright::mail.frame', text: 'forumwright::mail.frame-text', with: ['frame' => $this]);
    }

    /**
     * An email is read hours or days later: "2 hours ago" would be wrong by then. It's their own clock, or the community's while
     * we don't know theirs, so it says which.
     */
    public static function at(?CarbonInterface $when, ?User $reader = null): string
    {
        $when = $when === null ? null : app(Zones::class)->local($when, $reader);

        return $when === null ? '' : (string) __('forumwright::mail.at', ['day' => $when->isoFormat('LL'), 'time' => $when->isoFormat('LT'), 'zone' => $when->format('T')]);
    }

    private function part(string $kind, mixed $what): self
    {
        $this->parts[] = [$kind, $what];

        return $this;
    }
}
