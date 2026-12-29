<?php

namespace Forumwright\Messaging;

use Forumwright\Members\Pictures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Pictures in messages: decoded and re-encoded (EXIF and location dropped, at most 1600 px), stored on the
 * PRIVATE disk and served only to the conversation's members (MessageAttachmentController).
 */
final class Attachments
{
    public const MAX_SIDE = 1600;

    /** @return array{path: string, width: int, height: int} */
    public function store(int $conversationId, UploadedFile $file): array
    {
        $src = Pictures::read($file->getRealPath(), 'picture');
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($dst, null, 82);
        if (! $webp) {
            imagejpeg($dst, null, 85);
        }
        $bytes = (string) ob_get_clean();
        $path = 'messages/'.$conversationId.'/'.Str::lower(Str::random(24)).($webp ? '.webp' : '.jpg');
        Pictures::keep('local', $path, $bytes, 'picture');

        return ['path' => $path, 'width' => $nw, 'height' => $nh];
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }
}
