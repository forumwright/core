<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Content\InlineImages;
use Forumwright\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Pictures attached to an email become pictures in the post, re-encoded like any upload. */
final class MailPictures
{
    /** Logos and icons from people's signatures come along as attachments too. */
    private const TOO_SMALL = 120;

    public function __construct(private readonly InlineImages $images) {}

    /** @param list<array{name: string, type: string, bytes: string}> $files */
    public function html(User $user, array $files): string
    {
        $out = '';
        foreach (array_slice($files, 0, InlineImages::MAX_PER_BODY) as $file) {
            $size = @getimagesizefromstring($file['bytes']);
            if ($size === false || min($size[0], $size[1]) < self::TOO_SMALL) {
                continue;
            }
            $path = (string) tempnam(sys_get_temp_dir(), 'fwmail');
            try {
                file_put_contents($path, $file['bytes']);
                $img = $this->images->store($user, new UploadedFile($path, 'picture', $file['type'], test: true));
                $out .= '<p><img src="'.$img['src'].'" width="'.$img['width'].'" height="'.$img['height'].'" alt="'.e(Str::limit(ReadMail::fit(pathinfo($file['name'], PATHINFO_FILENAME)), 100, '')).'"></p>';
            } catch (ValidationException) {
                continue; // not a kind of picture this site shows
            } finally {
                @unlink($path);
            }
        }

        return $out;
    }
}
