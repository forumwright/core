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
    /** So many pixels has a copy we work on: 2667 x 1500 is as much as a cover needs from a phone's photo. */
    private const COPY = 4_000_000;

    /** An uploaded picture, the right way up. One that has to be turned is made smaller first: turning takes the memory of all of it once more. */
    public static function read(string $path, string $field): GdImage
    {
        $img = self::open((string) file_get_contents($path), $field);
        if (self::turn($path) === 0) {
            return $img;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        if ($w * $h > self::COPY) {
            $by = sqrt(self::COPY / ($w * $h));
            $small = imagecreatetruecolor(max(1, (int) round($w * $by)), max(1, (int) round($h * $by)));
            imagecopyresampled($small, $img, 0, 0, 0, 0, imagesx($small), imagesy($small), $w, $h);
            $img = $small;
        }

        return self::upright($img, $path);
    }

    /** Opens it, or says why not. PHP doesn't refuse a picture there's no memory for, it dies, and whoever sent it gets no answer. */
    public static function open(string $raw, string $field): GdImage
    {
        if (! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages([$field => __('forumwright::members.avatar_no_gd')]);
        }
        $info = @getimagesizefromstring($raw);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            throw ValidationException::withMessages([$field => __('forumwright::members.avatar_invalid')]);
        }
        if ($info[0] * $info[1] > 40_000_000 || ! self::fits($info[0] * $info[1], $info[2], strlen($raw))) {
            throw ValidationException::withMessages([$field => __('forumwright::members.picture_too_large')]);
        }

        return @imagecreatefromstring($raw) ?: throw ValidationException::withMessages([$field => __('forumwright::members.avatar_invalid')]);
    }

    public static function upright(GdImage $img, string $path): GdImage
    {
        $turn = self::turn($path);

        return $turn === 0 ? $img : (imagerotate($img, $turn, 0) ?: $img);
    }

    /** How far a phone's photo has to be turned: it stores that as an EXIF flag, which GD ignores. */
    private static function turn(string $path): int
    {
        $exif = function_exists('exif_read_data') && @exif_imagetype($path) === IMAGETYPE_JPEG ? @exif_read_data($path) : false;

        return match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
    }

    /**
     * A JPEG's file without what the camera wrote into it, above all where the photo was taken. The picture itself isn't touched, and it
     * still says which way is up. Any other file comes back as it is.
     */
    public static function bare(string $jpeg): string
    {
        if (! str_starts_with($jpeg, "\xFF\xD8\xFF")) {
            return $jpeg;
        }
        [$out, $at, $notes, $turn] = ['', 2, false, 1];
        // Its parts begin with FF and a letter. In the drawing itself an FF has 00 or D0 to D7 behind it.
        while (preg_match('/\xFF([^\x00\xD0-\xD7\xFF])/', $jpeg, $m, PREG_OFFSET_CAPTURE, $at) === 1) {
            $part = $m[0][1];
            $out .= substr($jpeg, $at, $part - $at); // the drawing before it
            $kind = ord($m[1][0]);
            if ($kind === 0xD9) {
                $notes = $notes || $part + 2 < strlen($jpeg); // the end: phones put a second picture behind it, with notes of its own

                return $notes ? "\xFF\xD8".($turn > 1 ? "\xFF\xE1\0\x22Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0".chr($turn)."\0\0\0\0\0\0" : '').$out."\xFF\xD9" : $jpeg;
            }
            $size = strlen($jpeg) > $part + 3 ? (int) (unpack('n', $jpeg, $part + 2) ?: [1 => 0])[1] : 0;
            if ($size < 2) {
                return $jpeg; // cut off, or no JPEG after all
            }
            $all = substr($jpeg, $part, $size + 2);
            // What a program needs to show it: anything but APP1 to APP15 and remarks, of which the colors stay (ICC_PROFILE, Adobe).
            if (($kind > 0xE0 && $kind < 0xF0 && ! ($kind === 0xE2 && str_starts_with(substr($all, 4), 'ICC_PROFILE')) && $kind !== 0xEE) || $kind === 0xFE) {
                $notes = true;
                $turn = $kind === 0xE1 && str_starts_with(substr($all, 4), 'Exif') ? self::flag(substr($all, 10)) : $turn;
            } else {
                $out .= $all;
            }
            $at = $part + strlen($all);
        }

        return $jpeg;
    }

    /** The flag for which way is up, out of an EXIF block. */
    private static function flag(string $tiff): int
    {
        [$two, $four] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $read = fn (string $as, int $at): int => strlen($tiff) >= $at + 4 ? (int) (unpack($as, $tiff, $at) ?: [1 => 0])[1] : 0;
        $first = $read($four, 4);
        for ($i = 0; $i < min(200, $read($two, $first)); $i++) {
            if ($read($two, $first + 2 + 12 * $i) === 0x0112) {
                return max(1, min(8, $read($two, $first + 10 + 12 * $i)));
            }
        }

        return 1;
    }

    /** Is there memory for it and a copy? (Only the GD that comes with PHP keeps to the limit: another one takes its memory outside of it.) */
    public static function fits(int $pixels, int $kind, int $bytes): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        // Four bytes a pixel, a little more for its rows, and a PNG is read whole before it's a picture.
        $needs = (int) ($pixels * ($kind === IMAGETYPE_PNG ? 8 : 4.25)) + $bytes + 4 * self::COPY;

        return $limit <= 0 || ! str_contains(gd_info()['GD Version'], 'bundled') || memory_get_usage() + $needs < $limit * 0.95;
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
