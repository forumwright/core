<?php

namespace Forumwright\Access;

/**
 * The answer to "can they?", with the rules that made it: what the access checker shows.
 *
 * @phpstan-type Step array{role: string, color: string, where: string, effect: string, outcome: string, decides: bool}
 */
final class Decision
{
    /** @param list<array{role: string, color: string, where: string, effect: string, outcome: string, decides: bool}> $steps */
    public function __construct(
        public readonly bool $allowed,
        public readonly string $reason,
        public readonly array $steps = [],
    ) {}
}
