<?php

namespace Forumwright\Helper;

/** What came back: the form filled in, or null when it stopped at the length limit, refused, or didn't follow the form. */
final readonly class Said
{
    /** @param array<string, mixed>|null $form */
    public function __construct(public ?array $form, public ?int $in, public ?int $out) {}

    public static function from(?string $text, bool $whole, ?int $in, ?int $out): self
    {
        $form = $whole && $text !== null ? json_decode($text, true) : null;

        return new self(is_array($form) ? $form : null, $in, $out);
    }
}
