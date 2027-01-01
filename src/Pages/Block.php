<?php

namespace Forumwright\Pages;

/**
 * A kind of block. An extension adds its own with Extend\Block: say what can be changed (fields), how it looks (view),
 * and, when it shows what's happening now, for how long a drawing of it is good (keeps) and what it shows (data).
 */
abstract class Block
{
    public const WORDS = 'words';

    public const LIVE = 'live';

    public const PRO = 'pro';

    /** Its name in stored pages, up to 80 characters, an extension's id first: never change it once a page may have one. */
    abstract public function type(): string;

    abstract public function name(): string;

    /** A name from Icons::PATHS; one that isn't there shows nothing. */
    abstract public function icon(): string;

    /** The Blade view. It gets $c (the content), $layout, $d (a Draw: headings, buttons, pictures) and what data() returns. */
    abstract public function view(): string;

    /** @return list<Field> */
    abstract public function fields(): array;

    /** Where the picker lists it: Block::WORDS or LIVE (PRO is Pro's own). */
    public function shelf(): string
    {
        return self::WORDS;
    }

    /** Goes up when the view draws something different: pages made before are drawn again on their next visit. */
    public function version(): int
    {
        return 1;
    }

    /** @return array<string, string> layout => words; the first is the one a new block gets */
    public function layouts(): array
    {
        return [];
    }

    /** @return array<string, mixed> what a new block starts with */
    public function starter(): array
    {
        return [];
    }

    /**
     * The Design it starts with (Pro), or null.
     *
     * @return array<string, mixed>|null
     */
    public function dressed(): ?array
    {
        return null;
    }

    /** Whether it can sit on the page's own, a soft, the accent or a dark background. */
    public function hasTone(): bool
    {
        return true;
    }

    /** Whether its heading can be the page's main one (an opening). */
    public function opens(): bool
    {
        return false;
    }

    /** The Pro feature it needs, or null. */
    public function feature(): ?string
    {
        return null;
    }

    /** A permission besides "Build pages" someone needs to add or change it, or null. */
    public function permission(): ?string
    {
        return null;
    }

    /**
     * How many seconds a drawing of it is good for. Null: it never changes by itself, so it's drawn once, at publish.
     *
     * @param  array<string, mixed>  $content
     */
    public function keeps(array $content): ?int
    {
        return null;
    }

    /**
     * Whether it's different for each visitor: it depends on who's connected with whom, or who has blocked whom. Then it's drawn anew for each
     * one and never kept, data() may ask Audience::viewer(), and has to be quick. Whatever keeps() says doesn't matter then.
     *
     * @param  array<string, mixed>  $content  as it's stored
     */
    public function perVisitor(array $content): bool
    {
        return false;
    }

    /**
     * A drawing is kept for everybody who sees the same posts and groups. A block that shows something else that isn't
     * the same for all of them says here what it depends on, in a few letters: each answer has a drawing of its own.
     *
     * @param  array<string, mixed>  $content
     */
    public function varies(array $content, Audience $who): string
    {
        return '';
    }

    /**
     * One that fills itself (keeps() isn't null) shows what's inside the community, so strangers don't get it while that's
     * closed. True only for one that shows nothing but what is meant for them anyway.
     */
    public function forStrangers(): bool
    {
        return false;
    }

    /**
     * While the community is closed, strangers don't get a block's buttons to the discussions, the groups and so on: they'd
     * only lead to the door. True for one where joining is the first step anyway, what's for sale for example.
     */
    public function keepsButtons(): bool
    {
        return false;
    }

    /**
     * Whether these people get it at all: strangers don't get what fills itself while the community is closed.
     *
     * @param  array<string, mixed>  $content
     */
    final public function isFor(Audience $who, array $content): bool
    {
        return ! $who->outside() || ($this->keeps($content) === null && ! $this->perVisitor($content)) || $this->forStrangers();
    }

    /**
     * What the view shows besides the content. Ask $who for posts, groups and people: it only ever gives what they may
     * see, and the drawing is shared with everyone who may see the same. Never look at who's signed in yourself.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    public function data(array $content, Audience $who): array
    {
        return [];
    }

    /**
     * What it tells search engines (schema.org), or null: an event's date, questions and answers. Asked for at publishing. One that fills
     * itself (keeps() isn't null) is asked again with each drawing, so it can tell what it shows right then.
     *
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>|null
     */
    public function facts(array $content): ?array
    {
        return null;
    }
}
