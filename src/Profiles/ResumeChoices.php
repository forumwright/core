<?php

namespace Forumwright\Profiles;

/**
 * What a member chose for the resume they make: how it looks and what's on it. Only what's listed here is ever kept.
 * Their phone number, address and email aren't: those stay in their browser and go into the PDF only.
 */
final class ResumeChoices
{
    /** What can be on a resume, in the order it starts with. */
    public const PARTS = ['about', 'work', 'certificates', 'education', 'skills', 'languages', 'links'];

    public const PAPERS = ['letter', 'a4'];

    public const ABOUT = 600;

    /**
     * @param  array<array-key, mixed>  $said
     * @return array{design?: string, color?: string, paper?: string, one_page: bool, order: list<string>, off: list<string>, without: list<int>, without_earned: list<string>, about: string}
     */
    public static function clean(array $said): array
    {
        $parts = fn (mixed $list) => array_values(array_unique(array_intersect(is_array($list) ? array_filter($list, is_string(...)) : [], self::PARTS)));
        $order = $parts($said['order'] ?? null);
        $out = [
            'one_page' => (bool) ($said['one_page'] ?? true),
            'order' => [...$order, ...array_values(array_diff(self::PARTS, $order))],
            'off' => $parts($said['off'] ?? null),
            // Lines of the profile that aren't on it, by number.
            'without' => array_slice(array_values(array_unique(array_filter(is_array($said['without'] ?? null) ? $said['without'] : [], fn (mixed $id) => is_int($id) && $id > 0))), 0, 200),
            // Certificates earned here that aren't on it, by their number.
            'without_earned' => array_slice(array_values(array_unique(array_filter(is_array($said['without_earned'] ?? null) ? $said['without_earned'] : [], fn (mixed $no) => is_string($no) && preg_match('~^[A-Za-z0-9-]{1,40}$~D', $no) === 1))), 0, 200),
            'about' => mb_substr(trim(is_string($said['about'] ?? null) ? $said['about'] : ''), 0, self::ABOUT),
        ];
        foreach (['design' => '~^[a-z0-9][a-z0-9-]{0,39}$~D', 'color' => '~^#[0-9a-f]{6}$~D', 'paper' => '~^('.implode('|', self::PAPERS).')$~D'] as $name => $looks) {
            if (is_string($said[$name] ?? null) && preg_match($looks, $said[$name])) {
                $out[$name] = $said[$name];
            }
        }

        return $out;
    }
}
