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
     * Any picture a member uploads: checked to really be a picture, re-encoded (EXIF and location gone), at most
     * $maxSide px (2000 by default) on its longest side. WebP when the server can, else JPEG.
     *
     * @param  bool  $avif  also as AVIF, if this server can and it comes out smaller
     * @return array{bytes: string, width: int, height: int, ext: string, avif?: string}
     */
    public static function encode(UploadedFile $file, string $field, int $maxSide = self::MAX_SIDE, bool $avif = false): array
    {
        $src = Pictures::open((string) file_get_contents($file->getRealPath()), $field);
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
        $dst = Pictures::upright($dst, $file->getRealPath()); // now that it's small
        ob_start();
        $webp = function_exists('imagewebp') && imagewebp($dst, null, 82);
        if (! $webp) {
            imagejpeg($dst, null, 85);
        }

        $out = ['bytes' => (string) ob_get_clean(), 'width' => imagesx($dst), 'height' => imagesy($dst), 'ext' => $webp ? 'webp' : 'jpg'];
        if ($avif && $webp && function_exists('imageavif')) {
            ob_start();
            $made = @imageavif($dst, null, 60, 6); // it may be there and still not work: GD built without an encoder
            $small = (string) ob_get_clean();
            $out += $made && $small !== '' && strlen($small) < strlen($out['bytes']) ? ['avif' => $small] : [];
        }

        return $out;
    }
}
