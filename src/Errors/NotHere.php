<?php

namespace Forumwright\Errors;

use Forumwright\Forum\PostAccess;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Something that's there and closed to this person gets the answer of something that isn't there: the same status, page and
 * JSON, for a guest and for a member. "Not allowed" would tell them that it exists.
 */
final class NotHere
{
    /** @param class-string<Model> $model */
    public static function say(string $model, int|string $id): never
    {
        throw (new ModelNotFoundException)->setModel($model, [$id]);
    }

    /** They may not do this: said only to somebody who may know about the discussion. $asked is what the address named, when that's something else (its poll). */
    public static function orRefused(?User $me, Post|Reply $subject, ?Model $asked = null): never
    {
        $post = $subject instanceof Post ? $subject : $subject->post;
        if ($post === null || ! app(PostAccess::class)->knows($me, $post)) {
            self::say(($asked ?? $subject)::class, ($asked ?? $subject)->getKey());
        }
        abort(403);
    }
}
