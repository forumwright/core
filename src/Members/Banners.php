<?php

namespace Forumwright\Members;

use Forumwright\Models\Group;
use Forumwright\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profile and group banners: re-encoded at 1500 wide, cropped to no taller than 3:2 (the profile shows a wide strip; the
 * member picks which part with banner_focus). Public disk, random name, the old one deleted.
 */
final class Banners
{
    public const WIDTH = 1500;

    public function store(User|Group $owner, UploadedFile $file): void
    {
        $src = Pictures::read($file->getRealPath(), 'banner');
        $w = imagesx($src);
        $h = imagesy($src);
        $cropH = min($h, (int) round($w * 2 / 3)); // keep the middle when it's taller than 3:2
        $outW = min(self::WIDTH, $w);
        $outH = (int) round($cropH * $outW / $w);
        $dst = imagecreatetruecolor($outW, $outH);
        imagecopyresampled($dst, $src, 0, 0, 0, intdiv($h - $cropH, 2), $outW, $outH, $w, $cropH);
        [$bytes, $ext] = Pictures::encode($dst, 82);

        $path = 'banners/'.($owner instanceof Group ? 'g' : '').$owner->id.'-'.Str::lower(Str::random(16)).'.'.$ext;
        Pictures::keep('public', $path, $bytes, 'banner');
        $old = $owner->banner_path;
        $owner->forceFill(['banner_path' => $path])->save();
        if ($old) {
            Storage::disk('public')->delete($old);
        }
    }

    public function remove(User|Group $owner): void
    {
        if ($owner->banner_path) {
            Storage::disk('public')->delete($owner->banner_path);
            $owner->forceFill(['banner_path' => null, 'banner_focus' => 50])->save();
        }
    }
}
