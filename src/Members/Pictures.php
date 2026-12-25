<?php

namespace Forumwright\Members;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Reading an uploaded picture safely: only real JPEG, PNG, GIF or WebP, not absurdly large, turned the right way up
 * (phones store the turn as an EXIF flag that GD ignores). The result is always re-encoded by the caller, so
 * EXIF (location!) and anything hiding in the file never reach the disk.
 */
final class Pictures
{
    public static function read(string $path, string $field): GdImage
    {
        if (! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages([$field => __('forumwright::members.avatar_no_gd')]);
        }
        $raw = (string) file_get_contents($path);
        $info = @getimagesizefromstring($raw);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] * $info[1] > 40_000_000) {
            throw ValidationException::withMessages([$field => __('forumwright::members.avatar_invalid')]);
        }
        $img = @imagecreatefromstring($raw);
        if ($img === false) {
            throw ValidationException::withMessages([$field => __('forumwright::members.avatar_invalid')]);
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $turn = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            $img = match ($turn) {
                3 => imagerotate($img, 180, 0) ?: $img,
                6 => imagerotate($img, -90, 0) ?: $img,
                8 => imagerotate($img, 90, 0) ?: $img,
                default => $img,
            };
        }

        return $img;
    }

    /**
     * On the disk, or not at all: a full disk is ordinary on a small host. Point to the file only after this, and delete an old one last.
     *
     * @throws ValidationException when it couldn't be saved
     */
    public static function keep(string $disk, string $path, string $bytes, string $field): void
    {
        if (! Storage::disk($disk)->put($path, $bytes)) {
            Storage::disk($disk)->delete($path); // the half that did fit
            throw self::notSaved($field);
        }
    }

    /**
     * The same for an upload Livewire or Filament has stored: they return its path also when the disk was full.
     *
     * @return string the path
     */
    public static function kept(string $disk, ?string $path, UploadedFile $file, string $field): string
    {
        $on = Storage::disk($disk);
        if ($path === null || ! $on->exists($path) || $on->size($path) !== $file->getSize()) {
            $path === null || $on->delete($path);
            throw self::notSaved($field);
        }

        return $path;
    }

    private static function notSaved(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => __('forumwright::members.file_not_saved')]);
    }

    /**
     * WebP where the server has it, else PNG.
     *
     * @return array{string, string} the bytes and the extension
     */
    public static function encode(GdImage $img, int $quality = 85): array
    {
        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($img, null, $quality);
        if (! $webp) {
            imagepng($img, null, 7);
        }

        return [(string) ob_get_clean(), $webp ? 'webp' : 'png'];
    }
}
