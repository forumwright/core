<?php

namespace Forumwright\Content;

use Closure;
use Forumwright\Groups\PostImages;
use Forumwright\Members\Pictures;
use Forumwright\Models\KbArticle;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pictures inside a post or reply's text. An upload is re-encoded (EXIF and location gone), kept on the private
 * disk under a random name, and belongs to its uploader until a post or reply takes it; from then on it's seen by
 * exactly who can see that post. Only our own pictures can be in a body: no images from other sites (they track).
 */
final class InlineImages
{
    public const MAX_PER_BODY = 10;

    public const MAX_UNPOSTED = 40;

    /** An inline picture's address: /i/{id}/{token}. */
    public const SRC = '~^/i/(\d+)/([A-Za-z0-9]{24})$~';

    public function __construct(private readonly PictureAccess $access) {}

    /** @return array{src: string, width: int, height: int} */
    public function store(User $user, UploadedFile $file): array
    {
        $img = PostImages::encode($file, 'picture');
        $token = Str::random(24);
        $path = 'inline/'.$user->id.'/'.Str::lower(Str::random(24)).'.'.$img['ext'];
        Pictures::keep('local', $path, $img['bytes'], 'picture');
        $id = DB::table('inline_images')->insertGetId([
            'user_id' => $user->id, 'token' => $token, 'path' => $path,
            'width' => $img['width'], 'height' => $img['height'], 'bytes' => strlen($img['bytes']), 'created_at' => now(),
        ]);

        return ['src' => '/i/'.$id.'/'.$token, 'width' => $img['width'], 'height' => $img['height']];
    }

    /** @return list<array{0: int, 1: string}> the [id, token] of every inline picture in a body */
    public static function found(string $html): array
    {
        preg_match_all('~<img\b[^>]*>~', $html, $tags);
        preg_match_all('~\s(?:src|data-dark)="/i/(\d+)/([A-Za-z0-9]{24})"~', implode('', $tags[0]), $m, PREG_SET_ORDER);

        return array_map(fn ($x) => [(int) $x[1], $x[2]], $m);
    }

    /** The post or reply now owns the pictures its author uploaded for it (never someone else's). */
    public function attach(string $html, User $author, Post $post, ?int $replyId = null): void
    {
        $found = self::found($html);
        if ($found === []) {
            return;
        }
        DB::table('inline_images')->where('user_id', $author->id)->whereNull('post_id')->whereNull('article_id')
            ->where(self::anyOf($found))->update(['post_id' => $post->id, 'reply_id' => $replyId]);
    }

    /**
     * An article's pictures are its own: the ones this writer just uploaded become the article's, and one that belongs to
     * another article or a post is copied, so it follows this article's section and stays when the other one goes. Only
     * pictures the writer can see are copied. The article keeps the ones an older version still shows.
     *
     * @return string the text, showing the article's own pictures
     */
    public function forArticle(string $html, User $writer, KbArticle $article): string
    {
        $found = self::found($html);
        if ($found === []) {
            return $html;
        }
        DB::table('inline_images')->where('user_id', $writer->id)->whereNull('post_id')->whereNull('article_id')->where(self::anyOf($found))->update(['article_id' => $article->id]);
        // The page someone writes on still shows the first address after a copy was made: the same copy again, not a new one.
        $copies = DB::table('inline_images')->where('article_id', $article->id)->whereIn('copy_of', array_column($found, 0))->get(['id', 'token', 'copy_of'])->keyBy('copy_of');
        $others = DB::table('inline_images')->where(fn (Builder $q) => $q->whereNull('article_id')->orWhere('article_id', '!=', $article->id))->where(self::anyOf($found))->get()->keyBy('id');
        $new = [];
        foreach ($found as [$id, $token]) {
            $copy = $copies->get($id) ?? ($others->has($id) ? $this->copy($others->get($id), $writer, $article) : null);
            if ($copy !== null) {
                $copies->put($id, $copy);
                $new['"/i/'.$id.'/'.$token.'"'] = '"/i/'.$copy->id.'/'.$copy->token.'"';
            }
        }

        return strtr($html, $new);
    }

    /**
     * The pictures someone made leave these articles, files and all: part of erasing an account with its posts.
     *
     * @param  list<int>  $articles
     */
    public function takeFrom(array $articles, int $userId): void
    {
        $rows = DB::table('inline_images')->whereIn('article_id', $articles)->where('user_id', $userId)->get(['id', 'path', 'article_id']);
        foreach ($rows->groupBy('article_id') as $id => $pictures) {
            $article = DB::table('kb_articles')->where('id', $id)->first(['body', 'summary']);
            if ($article?->body !== null) {
                $its = '="/i/(?:'.$pictures->pluck('id')->implode('|').')/';
                DB::table('kb_articles')->where('id', $id)->update(KbArticle::text((string) preg_replace(['~<img[^>]*\ssrc'.$its.'[^>]*>~', '~(<img[^>]*) data-dark'.$its.'[^"]*" data-dark-size="[^"]*"~'], ['', '$1'], (string) $article->body), $article->summary));
            }
        }
        DB::table('inline_images')->whereIn('id', $rows->pluck('id')->all())->delete();
        DB::afterCommit(fn () => Storage::disk('local')->delete($rows->pluck('path')->all()));
    }

    /** @return object{id: int, token: string}|null still whoever's picture it was, so it goes when they ask for that */
    private function copy(object $row, User $writer, KbArticle $article): ?object
    {
        $disk = Storage::disk('local');
        $path = 'inline/'.($row->user_id ?? 0).'/'.Str::lower(Str::random(24)).'.'.pathinfo((string) $row->path, PATHINFO_EXTENSION);
        if (! $this->access->canSee($writer, $row) || ! $disk->exists((string) $row->path) || ! $disk->copy((string) $row->path, $path)) {
            return null;
        }
        $token = Str::random(24);

        return (object) ['token' => $token, 'id' => DB::table('inline_images')->insertGetId([
            'user_id' => $row->user_id, 'article_id' => $article->id, 'copy_of' => $row->id, 'token' => $token, 'path' => $path,
            'width' => $row->width, 'height' => $row->height, 'bytes' => $row->bytes, 'created_at' => now(),
        ])];
    }

    /**
     * @param  list<array{0: int, 1: string}>  $found
     * @return Closure(Builder): void
     */
    private static function anyOf(array $found): Closure
    {
        return function (Builder $q) use ($found): void {
            foreach ($found as [$id, $token]) {
                $q->orWhere(fn (Builder $w) => $w->where('id', $id)->where('token', $token));
            }
        };
    }

    /** Uploads nobody posted, older than a day: gone, files and all. */
    public function prune(): int
    {
        $old = DB::table('inline_images')->whereNull('post_id')->whereNull('article_id')->where('created_at', '<', now()->subDay())->get(['id', 'path']);
        // Emails waiting for their member to confirm them can hold pictures for longer than a day.
        $waiting = DB::table('mail_waiting')->pluck('body')->flatMap(fn ($b) => array_column(self::found((string) $b), 0))->all();
        $old = $old->reject(fn ($row) => in_array((int) $row->id, $waiting, true));
        foreach ($old as $row) {
            Storage::disk('local')->delete((string) $row->path);
        }
        DB::table('inline_images')->whereIn('id', $old->pluck('id')->all())->delete();

        return $old->count();
    }

    /** Refuses a body with too many pictures. */
    public static function check(string $html): void
    {
        if (count(self::found($html)) > self::MAX_PER_BODY) {
            throw ValidationException::withMessages(['body' => __('forumwright::groups.too_many_photos', ['max' => self::MAX_PER_BODY])]);
        }
    }
}
