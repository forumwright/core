<?php

namespace Forumwright\Messaging;

use Forumwright\Members\Pictures;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        $raw = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($raw);
        if (! function_exists('imagecreatefromstring') || $info === false
            || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > 40_000_000) {
            throw ValidationException::withMessages(['picture' => __('forumwright::messages.picture_invalid')]);
        }
        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            throw ValidationException::withMessages(['picture' => __('forumwright::messages.picture_invalid')]);
        }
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
