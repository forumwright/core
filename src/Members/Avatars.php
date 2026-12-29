<?php

namespace Forumwright\Members;

use Forumwright\Mail\Faces;
use Forumwright\Models\User;
use Forumwright\Settings\Theme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Avatars are decoded and re-encoded (center square, fixed size), never stored as uploaded: that drops
 * EXIF (location!) and anything hiding inside the file. Stored on the public disk under a random name.
 */
final class Avatars
{
    public function store(User $user, UploadedFile $file): void
    {
        $src = Pictures::read($file->getRealPath(), 'avatar');
        $size = (int) config('forumwright.avatar_size', 256);
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);

        [$bytes, $ext] = Pictures::encode($dst);

        $path = 'avatars/'.$user->id.'-'.Str::lower(Str::random(16)).'.'.$ext;
        Pictures::keep('public', $path, $bytes, 'avatar');
        $old = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();
        if ($old) {
            Storage::disk('public')->delete($old);
            Faces::forget($old);
        }
    }

    /** Two letters in a circle as a picture, for places that only take an address, like the admin's menu: nobody outside is asked to draw it. */
    public static function letters(User $user): string
    {
        $theme = app(Theme::class); // the page can't color what's inside a picture, so it's one pair that reads on light and dark
        $letters = htmlspecialchars($user->initials(), ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED | ENT_XML1);

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40"><rect width="40" height="40" fill="'.$theme->palette()['light']['accent-soft'].'"/>'
            .'<text x="20" y="20" dy=".35em" text-anchor="middle" font-family="system-ui,-apple-system,Segoe UI,Roboto,sans-serif" font-size="15" font-weight="700" fill="'.$theme->shades()[700].'">'.$letters.'</text></svg>');
    }

    public function remove(User $user): void
    {
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
            Faces::forget($user->avatar_path);
            $user->forceFill(['avatar_path' => null])->save();
        }
    }
}
