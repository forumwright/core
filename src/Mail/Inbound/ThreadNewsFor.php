<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Content\RichText;
use Forumwright\Embeds\Embeds;
use Forumwright\Forum\PostAccess;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns a member's new notifications about one discussion into an email they can answer. Only while replying by email is
 * on, and only where they may reply; everything else stays a line in the usual email.
 */
final class ThreadNewsFor
{
    /** The kinds someone would answer. */
    public const KINDS = ['reply', 'reply_to_reply', 'mention'];

    private const SHOWN = 5;

    private const LENGTH = 1200;

    public function __construct(private readonly ReplyAddresses $addresses, private readonly PostAccess $access, private readonly Embeds $embeds) {}

    public function on(): bool
    {
        return $this->addresses->base() !== '';
    }

    /** @param Collection<int, MemberNotification> $rows about the same post */
    public function make(User $user, int $postId, Collection $rows): ?ThreadNews
    {
        $post = Post::query()->find($postId);
        if ($post === null || $post->locked_at !== null || $post->hidden_at !== null || ! $this->access->canRead($user, $post) || ! $this->access->canReply($user, $post)) {
            return null;
        }
        $actors = $rows->flatMap(fn (MemberNotification $n) => (array) $n->actors)->unique()->values()->all();
        $parents = $rows->where('kind', 'reply_to_reply')->pluck('reply_id')->filter()->all();
        $mentions = $rows->where('kind', 'mention')->pluck('reply_id')->filter()->all();
        // A row says who replied, not which replies: theirs since it was made. It's folded, so its first moment counts.
        $since = $rows->min('created_at')?->copy()->subSeconds(5);
        $replies = Reply::query()->where('post_id', $post->id)->whereNull('hidden_at')->with('author')->where(fn ($q) => $q
            ->whereIn('id', $mentions)
            ->orWhere(fn ($q) => $q->whereIn('user_id', $actors)->where('created_at', '>=', $since)
                ->where(fn ($q) => $q->whereIn('parent_id', $parents)->when($rows->contains('kind', 'reply'), fn ($q) => $q->orWhereRaw('1 = 1')))))
            ->orderBy('id')->limit(100)->get();
        $said = $replies->map(fn (Reply $r) => ['name' => $r->author->display_name ?? (string) __('forumwright::notifications.someone'), 'text' => $this->text($r->body), 'by' => $r->author, 'card' => $this->embeds->forMail($r)]);
        if ($rows->contains(fn (MemberNotification $n) => $n->kind === 'mention' && $n->reply_id === null)) {
            $said->prepend(['name' => $post->author->display_name ?? (string) __('forumwright::notifications.someone'), 'text' => $this->text($post->body), 'by' => $post->author, 'card' => $this->embeds->forMail($post)]);
        }
        if ($said->isEmpty()) {
            return null; // taken down since
        }
        // One reply: the answer goes under it. Several: into the discussion.
        $under = $said->count() === 1 ? $replies->first() : null;
        $address = $this->addresses->for($user, $post->id, $under?->id);

        return $address === null ? null : new ThreadNews($user, $post, array_values($said->take(-self::SHOWN)->all()), max(0, $said->count() - self::SHOWN), $post->url().($replies->isEmpty() ? '' : '#r'.$replies->last()->id), $address);
    }

    private function text(string $html): string
    {
        $text = RichText::plain(RichText::elsewhere($html));

        return $text === '' ? (string) __('forumwright::inbound.a_picture') : Str::limit($text, self::LENGTH);
    }
}
