<?php

namespace Forumwright\Helper;

/** One question to a model: instructions that are ours, material that isn't, and the form to fill in. It gets no tools. */
final readonly class Ask
{
    /**
     * @param  array<string, mixed>  $form  a JSON schema
     * @param  int|null  $member  whose words it's about: it counts toward their day
     * @param  int|null  $look  which look it's for; null: none
     * @param  float  $share  up to which part of the month's limit it may be asked: below 1, the rest is left for the helper's answers
     */
    public function __construct(public string $kind, public string $model, public string $rules, public string $material, public array $form, public int $most, public int $seconds, public ?int $member = null, public ?int $look = null, public float $share = 1.0) {}

    /** No model makes more tokens of a text than it has bytes, so this can't be too low. The rest is for the form itself. */
    public function mostIn(): int
    {
        return strlen($this->rules) + strlen($this->material) + strlen((string) json_encode($this->form)) + 1000;
    }
}
