<?php

namespace Forumwright\Settings;

use Forumwright\Members\Pictures;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The site's own icon, from one square picture: the browser tab's favicon, the Apple touch icon, the home-screen
 * icons (192 and 512) and a maskable one (the picture on the accent colour, inside the safe circle Android crops to).
 * Kept in a new folder each time, so phones and browsers pick up the change.
 */
final class BrandIcons
{
    /** @return string the folder on the public disk */
    public function make(string $sourcePath, string $accent): string
    {
        $raw = (string) file_get_contents($sourcePath);
        $info = @getimagesizefromstring($raw);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || min($info[0], $info[1]) < 192) {
            throw ValidationException::withMessages(['icon' => __('forumwright::admin.icon_invalid')]);
        }
        $src = Pictures::open($raw, 'icon');
        $side = min(imagesx($src), imagesy($src));
        $px = min($side, 1024); // twice the largest icon, and never as much memory as the picture itself
        $square = imagecreatetruecolor($px, $px);
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagecopyresampled($square, $src, 0, 0, intdiv(imagesx($src) - $side, 2), intdiv(imagesy($src) - $side, 2), $px, $px, $side, $side);
        unset($src);

        $dir = 'branding/icons/'.Str::lower(Str::random(12));
        try {
            foreach (['favicon-32.png' => 32, 'apple-touch-icon.png' => 180, 'icon-192.png' => 192, 'icon-512.png' => 512] as $file => $px) {
                Pictures::keep('public', $dir.'/'.$file, self::png($square, $px, null, 1.0), 'icon');
            }
            Pictures::keep('public', $dir.'/icon-512-maskable.png', self::png($square, 512, $accent, .8), 'icon');
        } catch (ValidationException $e) {
            $this->forget($dir);
            throw $e;
        }

        return $dir;
    }

    public function forget(?string $dir): void
    {
        if ($dir !== null && str_starts_with($dir, 'branding/icons/')) {
            Storage::disk('public')->deleteDirectory($dir);
        }
    }

    private static function png(\GdImage $square, int $px, ?string $background, float $content): string
    {
        $out = imagecreatetruecolor($px, $px);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        if ($background !== null) {
            $hex = ltrim($background, '#');
            imagefill($out, 0, 0, (int) imagecolorallocate($out, (int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))));
            imagealphablending($out, true);
        } else {
            imagefill($out, 0, 0, (int) imagecolorallocatealpha($out, 0, 0, 0, 127));
        }
        $inner = (int) round($px * $content);
        $off = intdiv($px - $inner, 2);
        imagecopyresampled($out, $square, $off, $off, 0, 0, $inner, $inner, imagesx($square), imagesy($square));
        ob_start();
        imagepng($out, null, 9);

        return (string) ob_get_clean();
    }
}
