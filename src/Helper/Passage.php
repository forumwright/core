<?php

namespace Forumwright\Helper;

/** A piece of a guide or a discussion that may hold the answer. Every part has its own address on the page. */
final readonly class Passage
{
    public const ARTICLE = 'article';

    public const POST = 'post';

    public const REPLY = 'reply';

    /**
     * @param  self::*  $type
     * @param  string  $title  of the article or the discussion
     * @param  list<array{url: string, heading: string, text: string}>  $parts
     * @param  bool  $commands  whether a command in it may be passed on: a guide or staff, not what anyone can write
     */
    public function __construct(public string $type, public int $id, public string $title, public array $parts, public bool $commands, public float $score = 0.0) {}
}
