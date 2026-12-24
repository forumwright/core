<?php

namespace Forumwright\Settings;

/** Which places the Share menu offers (Admin → Site). Plain links: nothing from these sites loads on our pages. */
final class Sharing
{
    public const NETWORKS = [
        'fediverse' => 'Fediverse', 'bluesky' => 'Bluesky', 'threads' => 'Threads', 'x' => 'X', 'facebook' => 'Facebook',
        'reddit' => 'Reddit', 'whatsapp' => 'WhatsApp', 'linkedin' => 'LinkedIn', 'email' => 'Email',
    ];

    private const OFF_AT_FIRST = ['linkedin'];

    public function __construct(private readonly Settings $settings, private readonly ShareImage $image) {}

    /** @return list<string> */
    public function networks(): array
    {
        $all = array_keys(self::NETWORKS);
        $on = $this->settings->get('sharing.networks');

        return array_values(is_array($on) ? array_intersect($all, $on) : array_diff($all, self::OFF_AT_FIRST));
    }

    /** @param array<mixed> $networks */
    public function set(array $networks): void
    {
        $this->settings->set('sharing.networks', array_values(array_intersect(array_keys(self::NETWORKS), $networks)));
    }

    /**
     * What the menu's script needs: the networks, the picture a link shows, and its words.
     *
     * @return array<string, mixed>
     */
    public function menu(): array
    {
        return ['networks' => $this->networks(), 'image' => $this->image->url(), 'words' => trans('forumwright::sharing.menu')];
    }
}
