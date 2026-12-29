<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Mail\Faces;
use Forumwright\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * A member's picture as emails show it: a small PNG, because many mail programs can't open the WebP the site uses. Made when
 * somebody first opens an email with it, never while one goes out, and kept. Gone with the picture itself.
 */
final class MailFaceController
{
    private const SIZE = 112;

    public function __invoke(Request $request, int $user, Faces $faces): Response
    {
        abort_unless($request->hasValidSignature(false) && $faces->open(), 404);
        $member = User::query()->find($user);
        $avatar = $member?->avatar_path;
        abort_unless($member !== null && is_string($avatar) && Faces::shows($member), 404);
        $kept = Storage::disk('local')->path(Faces::kept($avatar));
        $png = is_file($kept) ? (string) file_get_contents($kept) : '';
        if ($png === '') {
            $png = self::small((string) Storage::disk('public')->get($avatar));
            abort_if($png === null, 404);
            File::ensureDirectoryExists(dirname($kept));
            File::replace($kept, $png); // whole or not at all: many can open the same email at once
        }

        return new Response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private static function small(string $raw): ?string
    {
        $is = $raw !== '' && function_exists('imagecreatefromstring') ? @getimagesizefromstring($raw) : false;
        $face = $is !== false && $is[0] * $is[1] <= 4_000_000 ? @imagecreatefromstring($raw) : false;
        if ($face === false) {
            return null;
        }
        $small = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $face, 0, 0, 0, 0, self::SIZE, self::SIZE, imagesx($face), imagesy($face));
        ob_start();
        imagepng($small, null, 6);

        return (string) ob_get_clean();
    }
}
