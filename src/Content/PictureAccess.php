<?php

namespace Forumwright\Content;

use Forumwright\Forum\PostAccess;
use Forumwright\Knowledge\Articles;
use Forumwright\Models\KbArticle;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;

/** Who sees a picture in a text: whoever may see the post or the article it's in, and before that only its uploader. */
final class PictureAccess
{
    public function __construct(private readonly PostAccess $posts, private readonly Articles $articles) {}

    /** @param object $row a row of inline_images */
    public function canSee(?User $viewer, object $row): bool
    {
        if ($row->article_id !== null) {
            $article = $this->article((int) $row->article_id);

            return $article !== null && ($this->articles->canRead($viewer, $article) || $this->articles->canEdit($viewer, $article));
        }
        if ($row->post_id === null) {
            return $viewer !== null && $viewer->id === (int) $row->user_id;
        }
        $post = $this->post((int) $row->post_id);
        if ($post === null || ! $this->posts->canView($viewer, $post)) {
            return false;
        }
        // In a reply: one that was taken down, or is gone, shows its pictures as little as its words.
        $in = $row->reply_id ?? null;
        $reply = $in === null ? null : Reply::query()->find((int) $in, ['id', 'hidden_at']);
        $shown = $post->hidden_at === null && ($in === null || ($reply !== null && $reply->hidden_at === null));

        return $shown || $this->posts->canModerate($viewer, $post);
    }

    private function article(int $id): ?KbArticle
    {
        return once(fn () => KbArticle::query()->find($id));
    }

    private function post(int $id): ?Post
    {
        return once(fn () => Post::query()->find($id));
    }
}
