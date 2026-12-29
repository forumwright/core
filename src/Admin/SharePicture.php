<?php

namespace Forumwright\Admin;

use Forumwright\Mail\Letterhead;
use Forumwright\Settings\ShareImage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Has the picture for shared links drawn by the browser of whoever runs the site, when it's missing or out of date
 * (Settings\ShareImage). On the dashboard, Site and Appearance; nobody has to do anything for it. Appearance shows it, too.
 * The logo for emails is made on the same visits (Mail\Letterhead): by the server, or by the browser when it's an SVG.
 */
final class SharePicture extends Component
{
    #[Locked]
    public bool $show = false;

    /** Part of pages that change the site, and only for as long as you may open those. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('settings.manage') ?? false, 403);
    }

    /** The name, the colour or the icon was saved: look again. */
    #[On('fw-share-picture')]
    public function again(): void {}

    public function keep(string $mark, string $picture): void
    {
        app(ShareImage::class)->keep($mark, (string) base64_decode($picture, true));
    }

    public function keepLogo(string $of, string $picture): void
    {
        $top = app(Letterhead::class);
        if (strlen($picture) <= 3_000_000 && $top->waits() === $of && is_string($raw = base64_decode($picture, true))) {
            $top->keep($of, $raw);
        }
    }

    public function render(ShareImage $image, Letterhead $top): View
    {
        $logo = $top->waits();
        if ($logo !== null && $top->keep($logo)) {
            $logo = null;
        }
        if ($image->nameless()) {
            $image->forget();
        }

        return view('forumwright::admin.share-picture', [
            'large' => $top->refused(), 'logo' => $logo, 'svg' => $logo !== null && Letterhead::canDraw() && str_ends_with(strtolower($logo), '.svg') ? (string) Storage::disk('public')->get($logo) : null,
            'wanted' => $image->wanted(), 'url' => $image->url(),
            'says' => match (true) {
                $image->uploaded() !== null => 'This is the picture you uploaded.',
                $image->closed() => 'Your community is closed, so its name isn’t on the picture.',
                $image->drawn() !== null => 'Made from your name, tagline, color and icon. When you change one of them, it changes by itself. Apps that showed the old one may keep it for a while.',
                default => 'Your icon, for now. This browser is drawing one with your name. If it can’t, this one stays.',
            },
        ]);
    }
}
