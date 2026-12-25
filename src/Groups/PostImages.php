<?php

namespace Forumwright\Groups;

use Forumwright\Members\Pictures;
use Forumwright\Models\Post;
use Forumwright\Models\PostImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pictures in posts: re-encoded (EXIF and location dropped, at most 2000 px), kept on the private disk and
 * served through a route that checks the group can be seen (a group can turn private later).
 */
final class PostImages
{
    public const MAX_SIDE = 2000;

    public const MAX_PER_POST = 4;

    /** @return array{path: string, width: int, height: int} */
    public function store(int $groupId, UploadedFile $file): array
    {
        $img = self::encode($file, 'photos');
        $path = 'posts/'.$groupId.'/'.Str::lower(Str::random(24)).'.'.$img['ext'];
        Pictures::keep('local', $path, $img['bytes'], 'photos');

        return ['path' => $path, 'width' => $img['width'], 'height' => $img['height']];
    }

    /**
     * All of them, or none: one that isn't a picture leaves nothing on the disk.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, width: int, height: int}>
     */
    public function storeAll(int $groupId, array $files): array
    {
        $stored = [];
        try {
            foreach ($files as $file) {
                $stored[] = $this->store($groupId, $file);
            }
        } catch (\Throwable $e) {
            $this->drop(array_column($stored, 'path'));
            throw $e;
        }

        return $stored;
    }

    /** @param list<string> $paths */
    public function drop(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }
    }

    /**
     * Put a post's pictures in the order asked for, take some off and add new ones. Inside a transaction: the post is
     * locked, so two people saving at once take turns. One the other added meanwhile stays, after the rest; one that's
     * gone is skipped, and so is any that isn't this post's. Tells whether anything is different now, and which files to
     * delete once it's saved.
     *
     * @param  list<array{path: string, width: int, height: int}>  $stored  the new ones, already on the disk
     * @return array{changed: bool, files: list<string>}
     */
    public function change(Post $post, PictureChanges $wish, array $stored): array
    {
        Post::query()->whereKey($post->id)->lockForUpdate()->value('id');
        $all = PostImage::query()->where('post_id', $post->id)->orderBy('position')->orderBy('id')->get();
        [$gone, $kept] = $all->partition(fn (PostImage $i) => in_array($i->id, $wish->remove, true));
        if ($stored !== [] && $kept->count() + count($stored) > self::MAX_PER_POST) {
            throw ValidationException::withMessages(['photos' => __('forumwright::groups.too_many_photos', ['max' => self::MAX_PER_POST])]);
        }
        /** @var Collection<string, PostImage> $row */
        $row = collect($kept->all())->keyBy(fn (PostImage $i) => (string) $i->id);
        foreach ($stored as $n => $img) {
            $row["new{$n}"] = new PostImage(['post_id' => $post->id] + $img);
        }
        $place = array_flip($wish->order);
        $at = 0;
        $order = [];
        foreach ($row->sortBy(fn (PostImage $i, string $key) => $place[$key] ?? PHP_INT_MAX) as $image) {
            $image->fill(['position' => $at++])->save(); // only the ones that moved are written
            $order[] = $image->id;
        }
        PostImage::query()->whereKey($gone->modelKeys())->delete();
        $post->unsetRelation('images');

        return ['changed' => $stored !== [] || $all->modelKeys() !== $order, 'files' => array_values($gone->pluck('path')->all())];
    }

    /**
     * Is there memory to open it? PHP doesn't refuse a picture that's too much for it, it dies. (Only
     * with the GD that comes with PHP: another one takes its memory outside the limit.)
     *
     * @param  array<int|string, mixed>  $info  from getimagesize()
     */
    private static function fits(array $info): bool
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        // Four bytes a pixel, and a PNG is read whole before it's a picture. Then the smaller copy.
        $needs = (int) $info[0] * (int) $info[1] * ($info[2] === IMAGETYPE_PNG ? 8 : 5) + 4 * self::MAX_SIDE ** 2;

        return $limit <= 0 || ! str_contains(gd_info()['GD Version'], 'bundled') || memory_get_usage() + $needs < $limit * 0.95;
    }

    /**
     * Any picture a member uploads: checked to really be a picture, re-encoded (EXIF and location gone), at most
     * $maxSide px (2000 by default) on its longest side. WebP when the server can, else JPEG.
     *
     * @return array{bytes: string, width: int, height: int, ext: string}
     */
    public static function encode(UploadedFile $file, string $field, int $maxSide = self::MAX_SIDE): array
    {
        $raw = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($raw);
        $src = $info !== false && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            && $info[0] * $info[1] <= 40_000_000 && function_exists('imagecreatefromstring') && self::fits($info) ? @imagecreatefromstring($raw) : false;
        if ($src === false) {
            throw ValidationException::withMessages([$field => __('forumwright::messages.picture_invalid')]);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        unset($src);
        // Phones store which way is up as an EXIF flag that GD ignores: turn it, now that it's small.
        $exif = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? @exif_read_data($file->getRealPath()) : false;
        $dst = match (is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1) {
            3 => imagerotate($dst, 180, 0) ?: $dst,
            6 => imagerotate($dst, -90, 0) ?: $dst,
            8 => imagerotate($dst, 90, 0) ?: $dst,
            default => $dst,
        };
        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($dst, null, 82);
        if (! $webp) {
            imagejpeg($dst, null, 85);
        }

        return ['bytes' => (string) ob_get_clean(), 'width' => imagesx($dst), 'height' => imagesy($dst), 'ext' => $webp ? 'webp' : 'jpg'];
    }
}
