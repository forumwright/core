<?php

namespace Forumwright\Groups;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\AuditLog;
use Forumwright\Access\HasPermissionScope;
use Forumwright\Access\NotYet;
use Forumwright\Content\InlineImages;
use Forumwright\Content\RichText;
use Forumwright\Courses\Courses;
use Forumwright\Embeds\Embeds;
use Forumwright\Federation\Publisher;
use Forumwright\Federation\RecallPosts;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\Refiled;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\TagMoves;
use Forumwright\Helper\Announced;
use Forumwright\Helper\Helper;
use Forumwright\Links\LinkPreviews;
use Forumwright\Live\Live;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\PostImage;
use Forumwright\Models\Prefix;
use Forumwright\Models\Reply;
use Forumwright\Models\Report;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Forumwright\Moderation\SpamGuard;
use Forumwright\Networks\Networks;
use Forumwright\Networks\Outsiders;
use Forumwright\Notifications\Mentions;
use Forumwright\Notifications\Notifier;
use Forumwright\Privacy\CoreData;
use Forumwright\Privacy\PersonalData;
use Forumwright\Reactions\Reactions;
use Forumwright\Support\InTurn;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Posts, replies and votes, with every rule in one place:
 *   - members post where "Start threads and reply" allows it in that group; links and pictures follow
 *     "Post links" and "Upload pictures" there too (so a group can Block here or Allow here);
 *   - replies nest two levels: replying to a reply attaches to its top-level parent;
 *   - locked posts take no replies; hidden ones are visible only to moderators;
 *   - one vote per member per thing (a unique row), counters move only when a row really changed.
 */
final class Posting
{
    /** Why something is hidden, in the site's own words: a moderator who types one of these means something else. */
    public const OWN_REASONS = [Post::BY_AUTHOR, ModQueue::HELD, Helper::FOLDED];

    public const MAX_BODY = 20000;

    public function __construct(
        private readonly Connection $db,
        private readonly AccessResolver $access,
        private readonly GroupAccess $groups,
        private readonly PostImages $images,
        private readonly AuditLog $log,
        private readonly PostAccess $posts,
        private readonly Notifier $notifier,
        private readonly Mentions $mentions,
        private readonly InlineImages $inline,
        private readonly LinkPreviews $previews,
        private readonly Embeds $embeds,
        private readonly Live $live,
        private readonly SpamGuard $spam,
        private readonly Publisher $federation,
        private readonly TagAccess $tags,
        private readonly Reactions $reactions,
        private readonly TagMoves $moves,
    ) {}

    /** Most tags a discussion can carry: one main tag and three more. */
    public const MAX_TAGS = 4;

    /**
     * @param  list<UploadedFile>  $photos
     * @param  string  $poll  the words of a poll that will hang on it (Polls::words): checked like its own
     */
    public function post(User $user, Group $group, string $kind, ?string $title, string $body, ?string $flair = null, array $photos = [], string $poll = ''): Post
    {
        if (! $this->groups->canPost($user, $group)) {
            throw new AuthorizationException(__('forumwright::groups.cannot_post'));
        }
        $kind = $kind === Post::THREAD ? Post::THREAD : Post::SHARE;
        $title = $title !== null ? trim($title) : null;
        if ($kind === Post::THREAD && ($title === null || mb_strlen($title) < 4)) {
            throw ValidationException::withMessages(['title' => __('forumwright::groups.title_needed')]);
        }
        $body = $this->mentions->link(RichText::written($body));
        $this->checkText($user, $group, $body, $photos, allowEmpty: $kind === Post::SHARE && $photos !== []);
        $this->checkPoll($user, $group, $poll);
        if (count($photos) > PostImages::MAX_PER_POST) {
            throw ValidationException::withMessages(['photos' => __('forumwright::groups.too_many_photos', ['max' => PostImages::MAX_PER_POST])]);
        }
        $this->limit($user, 'post', SpamGuard::known($user) ? 20 : 6, 3600);

        $stored = $this->images->storeAll($group->id, $photos);

        $post = $this->db->transaction(function () use ($user, $group, $kind, $title, $body, $flair, $stored) {
            InTurn::hold('groups', $group->id);
            $post = Post::query()->create([
                'group_id' => $group->id, 'user_id' => $user->id, 'kind' => $kind,
                'title' => $kind === Post::THREAD ? mb_substr((string) $title, 0, 160) : null,
                'body' => trim($body), 'flair' => in_array($flair, Post::FLAIRS, true) ? $flair : null,
            ]);
            $post->forceFill(['hot_rank' => Post::hotRank(0, $post->created_at), 'last_reply_at' => $post->created_at])->save();
            foreach ($stored as $i => $img) {
                PostImage::query()->create(['post_id' => $post->id, 'path' => $img['path'], 'width' => $img['width'], 'height' => $img['height'], 'position' => $i]);
            }
            $this->db->table('groups')->where('id', $group->id)->update([
                'posts_count' => $this->db->raw($this->db->getQueryGrammar()->wrap('posts_count').' + 1'),
                'last_post_at' => now(),
            ]);

            return $post;
        }, InTurn::TRIES);
        $this->inline->attach($body, $user, $post);
        if (! $this->held($post, $user, $body, $title, poll: $poll)) {
            $this->db->afterCommit(fn () => $this->announce($post)); // one that waits for a moderator is announced by release()
        }

        return $post;
    }

    /**
     * Start a discussion in the open forum: a thread with a main tag (who can see and reply follows it), up to
     * three more tags, and an optional prefix the member may use there.
     *
     * @param  list<int>  $moreTagIds
     * @param  list<UploadedFile>  $photos
     * @param  list<string>  $keepFrom  networks they left off for this one
     */
    public function discuss(User $user, Tag $primary, array $moreTagIds, string $title, string $body, ?Prefix $prefix = null, array $photos = [], array $keepFrom = [], string $poll = ''): Post
    {
        if (! $this->tags->canStart($user, $primary)) {
            throw new AuthorizationException(__('forumwright::discussions.cannot_start'));
        }
        $title = trim($title);
        if (mb_strlen($title) < 4) {
            throw ValidationException::withMessages(['title' => __('forumwright::groups.title_needed')]);
        }
        $more = Tag::query()->whereIn('id', array_values(array_unique(array_map('intval', $moreTagIds))))->where('id', '!=', $primary->id)->get()
            ->filter(fn (Tag $t) => $this->tags->canStart($user, $t))->take(self::MAX_TAGS - 1);
        // The automatic "Solved" is put there by a best answer only, as when a discussion is edited (prefixChoices).
        if ($prefix !== null && ($prefix->marks_solved || ! $prefix->allowsTag($primary->id) || ($prefix->staff_only && ! $this->tags->canModerate($user, $primary)))) {
            throw ValidationException::withMessages(['prefix' => __('forumwright::discussions.prefix_not_here')]);
        }
        $body = $this->mentions->link(RichText::written($body));
        $this->checkText($user, $primary, $body, $photos);
        $this->checkPoll($user, $primary, $poll);
        if (count($photos) > PostImages::MAX_PER_POST) {
            throw ValidationException::withMessages(['photos' => __('forumwright::groups.too_many_photos', ['max' => PostImages::MAX_PER_POST])]);
        }
        $this->limit($user, 'post', SpamGuard::known($user) ? 20 : 6, 3600);
        $stored = $this->images->storeAll(0, $photos);

        return $this->storeDiscussion($user, $primary, $more, $title, $body, $prefix, $stored, ['kept_from' => Networks::pack($keepFrom)], poll: $poll);
    }

    /**
     * A discussion someone started on another network, by the member mirrored from them. Like importReply(): the tag
     * was checked as one a guest can read, and it goes through the same spam check and notifications as anyone's.
     */
    public function importDiscussion(User $mirror, Tag $primary, string $title, string $html, string $fedObject, string $via, bool $hold = false): Post
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        return $this->letIn($this->storeDiscussion($mirror, $primary, collect(), $title === '' ? '…' : $title, $this->mentions->link($html), null, [], self::from($fedObject, $via), $hold));
    }

    /**
     * @param  Collection<int, Tag>  $more
     * @param  list<array{path: string, width: int, height: int}>  $stored
     * @param  array<string, string|null>  $extra
     */
    private function storeDiscussion(User $user, Tag $primary, Collection $more, string $title, string $body, ?Prefix $prefix, array $stored, array $extra, bool $hold = false, string $poll = ''): Post
    {
        $post = $this->db->transaction(function () use ($user, $primary, $more, $title, $body, $prefix, $stored, $extra) {
            InTurn::hold('tags', $primary->id, ...$more->pluck('id')->all());
            $post = Post::query()->create([
                'group_id' => null, 'user_id' => $user->id, 'kind' => Post::THREAD,
                'title' => mb_substr($title, 0, 160), 'body' => trim($body), 'prefix_id' => $prefix?->id,
            ]);
            $post->forceFill($extra + ['hot_rank' => Post::hotRank(0, $post->created_at), 'last_reply_at' => $post->created_at, 'main_tag_id' => $primary->id])->save();
            $post->tags()->attach([$primary->id => ['is_primary' => true]] + $more->mapWithKeys(fn (Tag $t) => [$t->id => ['is_primary' => false]])->all());
            foreach ($stored as $i => $img) {
                PostImage::query()->create(['post_id' => $post->id, 'path' => $img['path'], 'width' => $img['width'], 'height' => $img['height'], 'position' => $i]);
            }
            $this->db->table('tags')->whereIn('id', [$primary->id, ...$more->pluck('id')->all()])->update([
                'discussions_count' => $this->db->raw($this->db->getQueryGrammar()->wrap('discussions_count').' + 1'),
                'last_posted_at' => now(),
            ]);

            return $post;
        }, InTurn::TRIES);
        $this->inline->attach($body, $user, $post);
        if (! $this->held($post, $user, $body, $title, $hold, $poll)) {
            $this->db->afterCommit(fn () => $this->announce($post)); // one that waits for a moderator is announced by release()
        }

        return $post;
    }

    /** @param list<string> $keepFrom networks they left off for this one */
    public function reply(User $user, Post $post, string $body, ?int $parentId = null, array $keepFrom = []): Reply
    {
        if (! $this->posts->canReply($user, $post)) {
            throw new AuthorizationException(__('forumwright::groups.cannot_post'));
        }
        if ($post->locked_at !== null || $post->hidden_at !== null) {
            throw new AuthorizationException(__('forumwright::groups.locked'));
        }
        if (! app(Courses::class)->threadOpens($user, $post)) { // under a lesson: for whoever may open the lesson now
            throw new AuthorizationException(__('forumwright::groups.cannot_post'));
        }
        $body = $this->mentions->link(RichText::written($body));
        $this->checkText($user, $this->posts->place($post, 'post.links'), $body, []);
        $this->limit($user, 'reply', SpamGuard::known($user) ? 30 : 10, 60);

        return $this->storeReply($user, $post, $body, $parentId, ['kept_from' => Networks::pack($keepFrom)]);
    }

    /**
     * A reply that came from another network, by the member mirrored from its author. The thread was
     * checked as one a guest can read; it goes through the same spam check and notifications as anyone's.
     * $hold: it waits for a moderator whatever the spam check says.
     */
    public function importReply(User $mirror, Post $post, string $html, ?int $parentId, string $fedObject, string $via = 'fediverse', bool $hold = false): Reply
    {
        return $this->letIn($this->storeReply($mirror, $post, $this->mentions->link($html), $parentId, self::from($fedObject, $via), $hold));
    }

    /**
     * From another network and not held: remember that with the person.
     *
     * @template T of Post|Reply
     *
     * @param  T  $subject
     * @return T
     */
    private function letIn(Post|Reply $subject): Post|Reply
    {
        if ($subject->via !== null && $subject->hidden_at === null) {
            Outsiders::letIn((int) $subject->user_id);
        }

        return $subject;
    }

    /**
     * An answer by the AI helper (Helper\Helper decides whether there is one). It has no permissions of its own and isn't a new
     * member who might be spamming, so neither is asked; it never goes on to another network.
     */
    public function fromHelper(User $helper, Post $post, string $html, ?int $parentId): Reply
    {
        return $this->storeReply($helper, $post, $html, $parentId, ['kept_from' => Networks::pack(array_keys(Networks::ALL))], checked: true);
    }

    /** @return array{fed_object: string, fed_object_hash: string, via: string} */
    private static function from(string $fedObject, string $via): array
    {
        return ['fed_object' => $fedObject, 'fed_object_hash' => hash('sha256', $fedObject), 'via' => $via];
    }

    /**
     * Its author changed it where they wrote it. The spam check reads it again: what was fine can be edited into
     * spam, and then it waits for a moderator like a new one.
     */
    public function importEdit(User $mirror, Post|Reply $subject, string $html, ?string $title = null, ?Carbon $at = null): void
    {
        if ($subject->user_id !== $mirror->id || $subject->fed_object === null || $subject->hidden_reason === 'deleted by author') {
            return;
        }
        $changes = ['body' => trim($this->mentions->link($html))];
        if ($subject instanceof Post && $title !== null && trim($title) !== '') {
            $changes['title'] = mb_substr(trim($title), 0, 160);
        }
        $subject->forceFill($changes);
        if (! $subject->isDirty()) {
            return;
        }
        $subject->forceFill(['edited_at' => $at ?? now(), 'edited_by' => $mirror->id])->save();
        $this->reactions->edited($subject);
        if ($subject->hidden_at === null && $this->held($subject, $mirror, $subject->body, $subject instanceof Post ? $subject->title : null) && $subject instanceof Reply) {
            $this->uncount($subject); // release() counts it again
        }
    }

    /** Its author deleted it where they wrote it: the words go here too, and its place in the conversation stays. */
    public function importDelete(Post|Reply $subject): void
    {
        if ($subject->fed_object !== null && $subject->user_id !== null && ($author = $subject->author) !== null) {
            $this->takeBack($author, $subject);
        }
    }

    /** A reply that goes back to waiting doesn't count in its thread. */
    private function uncount(Reply $reply): void
    {
        $dec = fn (string $col) => $this->db->raw('CASE WHEN '.($c = $this->db->getQueryGrammar()->wrap($col)).' > 0 THEN '.$c.' - 1 ELSE 0 END');
        $this->db->table('posts')->where('id', $reply->post_id)->update(['replies_count' => $dec('replies_count')]);
        if ($reply->parent_id !== null) {
            $this->db->table('replies')->where('id', $reply->parent_id)->update(['children_count' => $dec('children_count')]);
        }
    }

    /** @param array<string, string|null> $extra */
    private function storeReply(User $user, Post $post, string $body, ?int $parentId, array $extra = [], bool $hold = false, bool $checked = false): Reply
    {
        // Two levels: a reply to a reply attaches to its top-level parent.
        if ($parentId !== null) {
            $parent = Reply::query()->whereKey($parentId)->where('post_id', $post->id)->first();
            $parentId = $parent === null ? null : ($parent->parent_id ?? $parent->id);
        }

        $held = false;
        $reply = $this->db->transaction(function () use ($user, $post, $body, $parentId, $extra, $hold, $checked, &$held) {
            InTurn::hold('posts', $post->id);
            InTurn::hold('replies', $parentId);
            $reply = Reply::query()->create(['post_id' => $post->id, 'user_id' => $user->id, 'parent_id' => $parentId, 'body' => trim($body)]);
            if (array_filter($extra) !== []) {
                $reply->forceFill($extra)->save();
            }
            if (! ($held = ! $checked && $this->held($reply, $user, $reply->body, hold: $hold))) {
                $this->count($reply); // one that waits for a moderator is counted and announced by release()
            }

            return $reply;
        }, InTurn::TRIES);

        $this->inline->attach($reply->body, $user, $post, $reply->id);
        if (! $held) {
            $this->db->afterCommit(fn () => $this->announce($reply)); // at once, unless the caller has more to save with it
        }

        return $reply;
    }

    /** A reply people can see: it counts in its thread, which moves up. held_at says one hasn't been counted yet. */
    private function count(Reply $reply): void
    {
        if ($reply->parent_id !== null) {
            $this->db->table('replies')->where('id', $reply->parent_id)->increment('children_count');
        }
        $this->db->table('posts')->where('id', $reply->post_id)->update([
            'replies_count' => $this->db->raw($this->db->getQueryGrammar()->wrap('replies_count').' + 1'),
            'last_reply_at' => now(),
        ]);
        $this->rerank($reply->post_id);
    }

    /**
     * Everything a new post or reply sets off once people can see it: notifications, link previews, open pages and
     * other servers. Who is told is worked out now, so blocks, mutes and groups left while it waited all count.
     */
    private function announce(Post|Reply $subject): void
    {
        $post = $subject instanceof Post ? $subject : $subject->post()->firstOrFail();
        $author = $subject->author;
        $told = [];
        if ($author !== null && $author->anonymized_at === null) {
            if ($subject instanceof Reply) {
                // Tell the person answered: the parent reply's author for a reply to a reply, else the post's author.
                $parentAuthor = $subject->parent_id === null ? null : Reply::query()->whereKey($subject->parent_id)->value('user_id');
                if ($parentAuthor !== null) {
                    $this->notifier->notify((int) $parentAuthor, 'reply_to_reply', $author, $post, $subject->parent_id);
                }
                if ($parentAuthor === null || (int) $parentAuthor !== $post->user_id) {
                    $this->notifier->notify($post->user_id, 'reply', $author, $post);
                }
                $told = array_values(array_filter([(int) $parentAuthor, (int) $post->user_id]));
            }
            $this->mentions->notify($subject->body, $author, $post, $subject instanceof Reply ? $subject->id : null, $told);
        }
        if ($this->embeds->trustsWriterOf($subject)) {
            $this->previews->queue($subject->body);
        }
        if ($subject instanceof Post) {
            $this->live->posted($post);
            $this->federation->published($post);
        } else {
            $this->live->replied($post);
            $this->federation->replied($subject); // nothing for one that came from another server
        }
        event(new Announced($subject));
    }

    /**
     * Let out a post or reply that waited for a moderator, as if it was posted now: its date and place are those of
     * the approval (days later it isn't buried under what came since), then it is announced. False if it wasn't
     * waiting. The update only matches one still waiting, so two moderators at once announce it once.
     *
     * $queue: only one still in the queue, not one a moderator has removed since.
     */
    public function release(Post|Reply $subject, bool $queue = false): bool
    {
        $now = now();
        $waited = (int) ($subject->created_at?->diffInSeconds($now, true) ?? 0);

        return $this->db->transaction(function () use ($subject, $queue, $now, $waited): bool {
            InTurn::hold('posts', $subject instanceof Reply ? $subject->post_id : $subject->id);
            $won = $subject->newQuery()->whereKey($subject->id)->where(fn ($q) => $q->where('hidden_reason', ModQueue::HELD)->when(! $queue, fn ($q) => $q->orWhere(fn ($q) => $q->whereNotNull('held_at')->where('hidden_reason', '!=', 'deleted by author'))))
                ->update(['hidden_at' => null, 'hidden_reason' => null, 'held_at' => null, 'created_at' => $now, 'edited_at' => $subject->edited_at === null ? null : $now]);
            if ($won === 0) {
                return false;
            }
            $this->letIn($subject->refresh());
            if ($subject instanceof Reply) {
                $this->count($subject);
            } else {
                $this->db->table('posts')->where('id', $subject->id)->update(['last_reply_at' => $now]);
                $this->rerank($subject->id);
                $this->db->table('groups')->where('id', $subject->group_id)->update(['last_post_at' => $now]);
                $this->db->table('tags')->whereIn('id', $subject->tags()->pluck('tags.id')->all())->update(['last_posted_at' => $now]);
                // A poll stays open as long as its author asked for.
                foreach ($this->db->table('polls')->where('post_id', $subject->id)->whereNotNull('ends_at')->get(['id', 'ends_at']) as $poll) {
                    $this->db->table('polls')->where('id', $poll->id)->update(['ends_at' => Carbon::parse($poll->ends_at)->addSeconds($waited)]);
                }
            }
            $this->db->afterCommit(fn () => $this->announce($subject->refresh()));

            return true;
        });
    }

    /** The spam check holds a new member's post or reply for a moderator when it looks like spam (recorded). */
    private function held(Post|Reply $subject, User $author, string $body, ?string $title = null, bool $hold = false, string $poll = ''): bool
    {
        $why = $this->spam->holdReason($author, $body, $title, $poll) ?? ($hold ? 'first_outside' : null);
        if ($why === null) {
            return false;
        }
        $subject->forceFill(['hidden_at' => now(), 'hidden_reason' => ModQueue::HELD, 'held_at' => now()])->save();
        $this->log->record(null, 'mod.held', $subject instanceof Post ? 'post' : 'reply', $subject->id, ['reason' => 'spam', 'note' => __('forumwright::moderation.held_'.$why)]);

        return true;
    }

    /** Toggle the member's upvote. Returns whether they now have one. */
    public function vote(User $user, Post|Reply $subject): bool
    {
        $type = $subject instanceof Post ? 'post' : 'reply';
        $post = $subject instanceof Post ? $subject : $subject->post()->firstOrFail();
        // Only what's shown, as with reactions: nothing that waits for a moderator, was taken down or taken back, or stands under a lesson that isn't open for them.
        if ($subject->hidden_at !== null || ! $this->posts->canRead($user, $post) || ! app(Courses::class)->threadOpens($user, $post) || ! $user->hasVerifiedEmail() || ! $this->access->can($user, 'post.create', $this->posts->place($post, 'post.create'))) {
            throw new AuthorizationException;
        }
        $this->limit($user, 'vote', 120, 60);
        $table = $type === 'post' ? 'posts' : 'replies';

        $added = $this->db->transaction(function () use ($user, $subject, $type, $table, $post) {
            InTurn::hold($table, $subject->id);
            // Looked for first: deleting one that isn't there blocks its place in the list, also for votes on something else.
            $mine = $this->db->table('votes')->where(['subject_type' => $type, 'subject_id' => $subject->id, 'user_id' => $user->id])->value('id');
            $removed = $mine === null ? 0 : $this->db->table('votes')->where('id', $mine)->delete();
            $col = $this->db->getQueryGrammar()->wrap('score');
            if ($removed > 0) {
                $this->db->table($table)->where('id', $subject->id)->update(['score' => $this->db->raw("CASE WHEN {$col} > 0 THEN {$col} - 1 ELSE 0 END")]);
            } else {
                $this->db->table('votes')->insert(['subject_type' => $type, 'subject_id' => $subject->id, 'user_id' => $user->id, 'created_at' => now()]);
                $this->db->table($table)->where('id', $subject->id)->increment('score');
            }
            if ($type === 'post') {
                $this->rerank($post->id);
            }

            return $removed === 0;
        }, InTurn::TRIES);
        if ($added) {
            $this->notifier->notify($subject->user_id, 'vote', $user, $post, $subject instanceof Reply ? $subject->id : null);
        }

        return $added;
    }

    /** The post's author, or a moderator, marks the reply that answered it (or clears it with null). */
    public function markSolved(User $user, Post $post, ?Reply $reply): void
    {
        if ($post->user_id !== $user->id && ! $this->posts->canModerate($user, $post)) {
            throw new AuthorizationException;
        }
        if ($reply !== null && ($reply->post_id !== $post->id || $reply->hidden_at !== null)) { // only one that's shown: not held, taken down or taken back
            throw new AuthorizationException;
        }
        $post->forceFill(['solved_reply_id' => $reply?->id])->save();
        if ($post->isDiscussion() && ($solved = Prefix::query()->where('marks_solved', true)->first()) !== null) {
            if ($reply !== null) {
                $post->forceFill(['prefix_id' => $solved->id])->save();
            } elseif ($post->prefix_id === $solved->id) {
                $post->forceFill(['prefix_id' => null])->save();
            }
        }
        if ($reply !== null && $reply->user_id !== null) {
            $this->notifier->notify($reply->user_id, 'best_answer', $user, $post, $reply->id);
        }
    }

    public function pin(User $moderator, Post $post, bool $pinned): void
    {
        $this->moderate($moderator, $post, $pinned ? 'post.pin' : 'post.unpin', fn () => $post->forceFill(['pinned_at' => $pinned ? now() : null])->save());
    }

    public function lock(User $moderator, Post $post, bool $locked): void
    {
        $this->moderate($moderator, $post, $locked ? 'post.lock' : 'post.unlock', fn () => $post->forceFill(['locked_at' => $locked ? now() : null])->save());
    }

    public function hide(User $moderator, Post|Reply $subject, ?string $reason): void
    {
        if ($subject->hidden_reason === 'deleted by author') {
            throw new AuthorizationException; // there's nothing left to show
        }
        // Some reasons are the site's own words for something else. A moderator who types one gets it in quotation marks.
        if ($reason !== null && in_array(preg_replace('/[^a-z]+/', '', Str::lower(Str::ascii($reason))), preg_replace('/[^a-z]+/', '', self::OWN_REASONS), true)) {
            $reason = '“'.$reason.'”';
        }
        $post = $subject instanceof Post ? $subject : $subject->post()->firstOrFail();
        $this->moderate($moderator, $post, $reason === null ? 'content.unhide' : 'content.hide', function () use ($subject, $reason) {
            if ($reason === null && $this->release($subject)) {
                return; // it was still waiting: this is its approval
            }
            $subject->forceFill(['hidden_at' => $reason === null ? null : now(), 'hidden_reason' => $reason === null ? null : mb_substr($reason, 0, 255)])->save();
        }, $subject instanceof Reply ? ['reply' => $subject->id, 'reason' => $reason] : ['reason' => $reason]);
        if ($reason !== null) {
            $this->federation->removed($subject, (int) $subject->user_id); // gone from other servers too
        }
    }

    /**
     * Edit a post or reply: its author (while it's up, and the thread isn't locked), or a moderator of its place.
     * The same cleaning and spam checks as posting; a moderator's edit of someone else's words is logged.
     * $prefix: false leaves a discussion's prefix as it is, null takes it off, an id sets one of prefixChoices().
     * $pictures: null leaves a post's pictures alone.
     *
     * @param  list<int>|null  $tags  a discussion's tags, the main one first; null leaves them as they are
     */
    public function edit(User $user, Post|Reply $subject, string $body, ?string $title = null, int|false|null $prefix = false, ?array $tags = null, ?PictureChanges $pictures = null): void
    {
        $post = $subject instanceof Post ? $subject : $subject->post()->firstOrFail();
        $mod = $this->posts->canModerate($user, $post);
        $own = $subject->user_id === $user->id && $subject->hidden_at === null && $post->locked_at === null && $this->posts->canEditOwn($user, $post);
        if (! $own && ! $mod) {
            throw new AuthorizationException;
        }
        $room = self::room($subject);
        if (strlen($body) > RichText::READS) {
            throw self::tooLong($room);
        }
        $body = $this->mentions->link(RichText::written($body, (string) $subject->body));
        $pictures = $subject instanceof Post ? $pictures : null;
        $added = $pictures->added ?? [];
        $keeps = fn (): bool => $subject instanceof Post && PostImage::query()->where('post_id', $subject->id)->whereNotIn('id', $pictures->remove ?? [])->exists();
        $bare = RichText::plain($body) === '' && InlineImages::found($body) === [];
        $needsOne = fn () => ValidationException::withMessages(['photos' => __('forumwright::groups.words_or_picture')]);
        $pictured = $added !== [] || $keeps();
        if ($bare && ! $pictured && ($pictures->remove ?? []) !== []) {
            throw $needsOne();
        }
        $this->checkText($user, $this->posts->place($post, 'post.links'), $body, $added, $pictured, $room);
        $changes = ['body' => trim($body)];
        $filed = null;
        if ($subject instanceof Post && $post->isDiscussion()) {
            $filed = $tags === null ? null : $this->filed($user, $post, $tags, $mod);
            $main = $filed[0] ?? $post->primaryTag();
            $title = trim((string) $title);
            if (mb_strlen($title) < 4 || mb_strlen($title) > 160) {
                throw ValidationException::withMessages(['title' => __('forumwright::groups.title_needed')]);
            }
            $changes['title'] = $title;
            // The automatic "Solved" prefix stays until the best answer is unmarked.
            $current = $post->prefix_id ? Prefix::query()->find($post->prefix_id) : null;
            if ($prefix !== false && ! ($current->marks_solved ?? false) && $prefix !== $post->prefix_id) {
                if ($prefix !== null && ! $this->prefixChoices($user, $post, $main)->contains('id', $prefix)) {
                    throw ValidationException::withMessages(['prefix' => __('forumwright::discussions.prefix_not_here')]);
                }
                $changes['prefix_id'] = $prefix;
            }
            if (! array_key_exists('prefix_id', $changes) && $current !== null && ! $current->marks_solved && $main !== null && $main->id !== $post->main_tag_id && ! $current->allowsTag($main->id)) {
                $changes['prefix_id'] = null; // it isn't used in the tag this moves to
            }
        }
        // What's public is never held for a change: answers may stand below it, and letting it in again would tell everybody
        // about it once more. So the change isn't taken. A new reply with the same words waits for the team.
        if ($subject->user_id === $user->id && ! $mod && $this->spam->changeReason($user, (string) $subject->body, $changes['body'],
            $subject instanceof Post ? $subject->title : null, $subject instanceof Post ? $changes['title'] ?? $subject->title : null) !== null) {
            $reply = $post->hidden_at === null && $this->posts->canReply($user, $post) ? ' '.__('forumwright::moderation.change_as_reply') : '';
            throw ValidationException::withMessages(['body' => __('forumwright::moderation.change_not_taken').$reply]);
        }
        $subject->forceFill($changes);
        if ($tags === null || $subject->isDirty()) { // other tags alone don't make it "edited"
            $subject->forceFill(['edited_at' => now(), 'edited_by' => $user->id]);
        }
        $words = $subject->isDirty();
        $reads = $subject->isDirty(['body', 'title']); // what other networks show of it, its pictures too
        if ($added !== []) {
            $this->limit($user, 'pictures', 20, 3600);
        }
        $stored = $this->images->storeAll((int) $post->group_id, $added);
        $gone = [];
        try {
            $this->db->transaction(function () use ($user, $subject, $filed, $pictures, $stored, $keeps, $bare, $needsOne, &$words, &$reads, &$gone): void {
                if ($subject instanceof Post && $filed !== null && (int) Post::query()->whereKey($subject->id)->lockForUpdate()->value('main_tag_id') !== (int) $subject->main_tag_id) {
                    throw ValidationException::withMessages(['tags' => __('forumwright::discussions.moved_meanwhile')]);
                }
                if ($subject instanceof Post && $pictures !== null) {
                    ['changed' => $changed, 'files' => $gone] = $this->images->change($subject, $pictures, $stored);
                    if ($gone !== [] && $bare && ! $keeps()) {
                        throw $needsOne(); // someone else took the other one off meanwhile
                    }
                    if ($changed) {
                        $words = $reads = true;
                        $subject->forceFill(['edited_at' => now(), 'edited_by' => $user->id]);
                    }
                }
                $subject->save();
                if ($subject instanceof Post && $filed !== null) {
                    $this->file($user, $subject, ...$filed);
                }
            });
        } catch (\Throwable $e) {
            $this->images->drop(array_column($stored, 'path'));
            throw $e;
        }
        $this->db->afterCommit(fn () => $this->images->drop($gone));
        if (! $words) {
            return;
        }
        $this->reactions->edited($subject);
        $this->inline->attach($subject->body, $user, $post, $subject instanceof Reply ? $subject->id : null);
        if ($subject->user_id !== $user->id) {
            $this->log->record($user, 'content.edit', 'post', $post->id, $subject instanceof Reply ? ['reply' => $subject->id] : []);
        }
        if ($reads && $subject->hidden_at === null) {
            $this->federation->edited($subject);
        }
    }

    /**
     * The prefixes this person may put on this discussion: allowed in its main tag, staff-only ones for its moderators,
     * never the automatic "Solved" one.
     *
     * @param  Tag|null  $under  the main tag it's getting
     * @return Collection<int, Prefix>
     */
    public function prefixChoices(User $user, Post $post, ?Tag $under = null): Collection
    {
        $primary = $under ?? $post->primaryTag();
        if (! $post->isDiscussion() || $primary === null) {
            return collect();
        }

        return $this->prefixesUnder($user, collect([$primary]))->pluck('prefix')->values();
    }

    /**
     * The same for several main tags at once, in one query: each prefix with the tags it goes with.
     *
     * @param  Collection<int, Tag>  $tags
     * @return Collection<int, array{prefix: Prefix, tags: non-empty-list<int>}> by the prefix's id
     */
    public function prefixesUnder(User $user, Collection $tags): Collection
    {
        $mod = $tags->filter(fn (Tag $t) => $this->tags->canModerate($user, $t))->pluck('id')->all();
        $out = [];
        foreach (Prefix::query()->where('marks_solved', false)->orderBy('position')->orderBy('label')->get() as $p) {
            $under = array_values($tags->filter(fn (Tag $t) => $p->allowsTag($t->id) && (! $p->staff_only || in_array($t->id, $mod, true)))->map(fn (Tag $t) => $t->id)->all());
            if ($under !== []) {
                $out[$p->id] = ['prefix' => $p, 'tags' => $under];
            }
        }

        return collect($out);
    }

    /**
     * The tags this person may put on this discussion: those they may start one in, and the ones it has that they can see.
     *
     * @return Collection<int, Tag>
     */
    public function tagChoices(User $user, Post $post): Collection
    {
        $has = $post->tags->modelKeys();

        return $this->tags->visible($user)->filter(fn (Tag $t) => in_array($t->id, $has, true) || $this->tags->canStart($user, $t));
    }

    /**
     * Whether its author may give it another main tag. Not out of a place guests can't read once others have answered:
     * they answered for the people there. A moderator can.
     */
    public function mayMove(Post $post, bool $mod): bool
    {
        $old = $post->primaryTag();

        return $mod || ($old !== null && $this->tags->canView(null, $old))
            || ! Reply::query()->where('post_id', $post->id)->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $post->user_id))->exists();
    }

    /**
     * The tags as they were picked, checked: a new one has to be one they may start discussions in, and one they can't
     * see stays as it is.
     *
     * @param  list<int>  $ids
     * @return array{Tag, Collection<int, Tag>} the main one, and the others
     */
    private function filed(User $user, Post $post, array $ids, bool $mod): array
    {
        $old = $post->primaryTag();
        $all = $this->tags->all();
        if ($old !== null && ! $this->tags->canView($user, $old)) {
            return [$old, $post->tags->except([$old->id])->toBase()]; // a moderator put their discussion where they can't see: it stays there
        }
        $main = $all->get($ids[0] ?? 0);
        if ($main === null || ! $this->tags->canView($user, $main)) {
            throw ValidationException::withMessages(['tags' => __('forumwright::discussions.pick_tag')]);
        }
        if ($main->id !== $old?->id) {
            if (! $this->tags->canStart($user, $main)) {
                throw ValidationException::withMessages(['tags' => __('forumwright::discussions.cannot_start')]);
            }
            if (! $this->mayMove($post, $mod)) {
                throw ValidationException::withMessages(['tags' => __('forumwright::discussions.cannot_move')]);
            }
        }
        $has = $post->tags->modelKeys();
        $more = $this->tagChoices($user, $post)->only(array_slice($ids, 1))->except([$main->id])->take(self::MAX_TAGS - 1);
        $unseen = $all->only($has)->except([$main->id])->reject(fn (Tag $t) => $this->tags->canView($user, $t));

        return [$main, $more->union($unseen)];
    }

    /** @param Collection<int, Tag> $more */
    private function file(User $user, Post $post, Tag $main, Collection $more): void
    {
        $from = $post->primaryTag();
        $had = $this->db->table('post_tag')->where('post_id', $post->id)->pluck('tag_id')->map(fn ($id) => (int) $id)->all();
        $now = [$main->id, ...$more->pluck('id')->all()];
        [$new, $gone] = [array_diff($now, $had), array_diff($had, $now)];
        if ($new === [] && $gone === [] && $main->id === $post->main_tag_id) {
            return;
        }
        $this->moves->recount(array_fill_keys($new, 1) + array_fill_keys($gone, -1), $post->last_reply_at ?? $post->created_at);
        $post->tags()->sync([$main->id => ['is_primary' => true]] + $more->map(fn () => ['is_primary' => false])->all());
        $post->unsetRelation('tags');
        event(new Refiled($post));
        if ($main->id === $post->main_tag_id) {
            return;
        }
        $post->timestamps = false;
        // Pinned there is for that place's moderators to say.
        $post->forceFill(['main_tag_id' => $main->id] + ($post->pinned_at !== null && ! $this->tags->canModerate($user, $main) ? ['pinned_at' => null] : []))->save();
        $post->timestamps = true;
        $this->log->record($user, 'discussion.move', 'post', $post->id, ['from' => $from?->id, 'from_name' => $from?->name, 'to' => $main->id, 'to_name' => $main->name]);
        if (! $this->tags->canView(null, $main)) {
            RecallPosts::soon(); // what guests can't read any more comes back from other networks
        }
    }

    /**
     * A moderator removes a post or reply for good: a reply with its answers, or a whole thread with its replies.
     * Counts, best answers, votes, reports and pictures go with it; other servers are told.
     */
    public function purge(User $moderator, Post|Reply $subject): void
    {
        $post = $subject instanceof Post ? $subject : $subject->post()->firstOrFail();
        if (! $this->posts->canModerate($moderator, $post)) {
            throw new AuthorizationException;
        }
        $authorId = (int) $subject->user_id;
        $dec = fn (string $col, int $n) => $this->db->raw('CASE WHEN '.$this->db->getQueryGrammar()->wrap($col).' > '.$n.' THEN '.$this->db->getQueryGrammar()->wrap($col).' - '.$n.' ELSE 0 END');
        $files = [];
        $this->db->transaction(function () use ($subject, $post, $dec, &$files) {
            if ($subject instanceof Reply) {
                $rows = Reply::query()->where('id', $subject->id)->orWhere('parent_id', $subject->id)->get(['id', 'held_at']);
                $ids = $rows->pluck('id')->all();
                $counted = $rows->whereNull('held_at')->count(); // one that was never approved never counted
                $postIds = [];
            } else {
                $ids = Reply::query()->where('post_id', $post->id)->pluck('id')->all();
                $postIds = [$post->id];
            }
            foreach (['votes', 'reports'] as $t) {
                $this->db->table($t)->where('subject_type', 'reply')->whereIn('subject_id', $ids)->delete();
                $this->db->table($t)->where('subject_type', 'post')->whereIn('subject_id', $postIds)->delete();
            }
            $this->reactions->forget('reply', $ids);
            $this->reactions->forget('post', $postIds);
            foreach (['reply' => $ids, 'post' => $postIds] as $type => $gone) {
                foreach (array_chunk($gone, 200) as $some) {
                    app(PersonalData::class)->tellPostsRemoved($type, $some); // whoever keeps a copy of their words
                }
            }
            $files = $this->db->table('inline_images')->whereIn('reply_id', $ids)->when($postIds !== [], fn ($q) => $q->orWhereIn('post_id', $postIds))->pluck('path')->all();
            if ($subject instanceof Reply) {
                $this->db->table('posts')->where('id', $post->id)->update(['replies_count' => $dec('replies_count', $counted)]);
                $this->db->table('posts')->where('id', $post->id)->whereIn('solved_reply_id', $ids)->update(['solved_reply_id' => null]);
                if ($subject->parent_id !== null && $subject->held_at === null) {
                    $this->db->table('replies')->where('id', $subject->parent_id)->update(['children_count' => $dec('children_count', 1)]);
                }
                $subject->delete();
                $this->rerank($post->id);
            } else {
                $files = [...$files, ...PostImage::query()->where('post_id', $post->id)->pluck('path')->all()];
                if ($post->group_id !== null) {
                    $this->db->table('groups')->where('id', $post->group_id)->update(['posts_count' => $dec('posts_count', 1)]);
                }
                $tagIds = $this->db->table('post_tag')->where('post_id', $post->id)->pluck('tag_id')->all();
                if ($tagIds !== []) {
                    $this->db->table('tags')->whereIn('id', $tagIds)->update(['discussions_count' => $dec('discussions_count', 1)]);
                }
                $post->delete();
            }
        });
        if ($files !== []) {
            Storage::disk('local')->delete($files);
        }
        // Nothing else says afterwards whose it was, or where: who may see this line depends on that.
        $this->log->record($moderator, 'content.purge', 'post', $post->id, ($subject instanceof Reply ? ['reply' => $subject->id] : [])
            + ($post->group_id !== null ? ['group' => $post->group_id] : ['tag' => $post->main_tag_id]), $authorId);
        $this->federation->removed($subject, $authorId);
    }

    /** Authors take back their own words: the text goes, the place in the conversation stays. */
    public function deleteOwn(User $user, Post|Reply $subject): void
    {
        if ($subject->user_id !== $user->id || ! $this->posts->canEditOwn($user, $subject instanceof Post ? $subject : $subject->post()->firstOrFail())) {
            throw new AuthorizationException;
        }
        $this->takeBack($user, $subject);
    }

    private function takeBack(User $user, Post|Reply $subject): void
    {
        // A reply that was never approved stays uncounted (held_at).
        $subject->forceFill(['body' => '', 'hidden_at' => now(), 'hidden_reason' => 'deleted by author'] + ($subject instanceof Post ? ['held_at' => null] : []))->save();
        CoreData::emptyPosts($subject instanceof Post ? 'post' : 'reply', [(int) $subject->id]);
        $this->federation->removed($subject, $user->id);
    }

    public function report(User $reporter, Post|Reply $subject, string $reason): Report
    {
        $post = $subject instanceof Post ? $subject : $subject->post()->firstOrFail();
        if ($subject->user_id === $reporter->id || ! $this->posts->canRead($reporter, $post) || ! $this->posts->canReport($reporter, $post)) {
            throw new AuthorizationException;
        }
        $this->limit($reporter, 'report', 20, 3600);

        return Report::query()->firstOrCreate(
            ['reporter_id' => $reporter->id, 'subject_type' => $subject instanceof Post ? 'post' : 'reply', 'subject_id' => $subject->id],
            ['subject_user_id' => $subject->user_id, 'reason' => in_array($reason, Report::REASONS, true) ? $reason : 'other'],
        );
    }

    /** Hot decays with time: refresh recent posts' rank (hourly). */
    public function refreshHot(int $days = 14): int
    {
        $n = 0;
        Post::query()->where('created_at', '>=', now()->subDays($days))->whereNull('hidden_at')
            ->select(['id', 'score', 'created_at'])->chunkById(500, function ($posts) use (&$n) {
                foreach ($posts as $p) {
                    $this->db->table('posts')->where('id', $p->id)->update(['hot_rank' => Post::hotRank($p->score, $p->created_at)]);
                    $n++;
                }
            });

        return $n;
    }

    private function rerank(int $postId): void
    {
        $p = $this->db->table('posts')->where('id', $postId)->first(['score', 'created_at']);
        if ($p !== null) {
            $this->db->table('posts')->where('id', $postId)->update(['hot_rank' => Post::hotRank((int) $p->score, Carbon::parse($p->created_at))]);
        }
    }

    /** @param array<string, mixed> $details */
    private function moderate(User $moderator, Post $post, string $action, \Closure $do, array $details = []): void
    {
        if (! $this->posts->canModerate($moderator, $post)) {
            throw new AuthorizationException;
        }
        $do();
        $this->log->record($moderator, $action, 'post', $post->id, $details);
    }

    /** How long this may be when it's edited. What came from an old forum may be longer than anyone can write here, and stays editable. */
    public static function room(Post|Reply $subject): int
    {
        $body = (string) $subject->body;

        return match (true) {
            strlen($body) > RichText::FITS => RichText::READS, // its column has room for it
            mb_strlen($body) > self::MAX_BODY * 2, mb_strlen(RichText::plain($body)) > self::MAX_BODY => RichText::FITS,
            default => self::MAX_BODY,
        };
    }

    private static function tooLong(int $room): ValidationException
    {
        return ValidationException::withMessages(['body' => __('forumwright::messages.too_long', ['max' => number_format($room)])]);
    }

    /** An address in a poll's question or options is a link like one in the post: for whoever may post links there. */
    private function checkPoll(User $user, ?HasPermissionScope $place, string $poll): void
    {
        if ($poll !== '' && RichText::hasLink(RichText::fromPlainText($poll)) && ! $this->access->can($user, 'post.links', $place)) {
            throw ValidationException::withMessages(['pollQuestion' => __('forumwright::messages.no_links')]);
        }
    }

    /** @param list<UploadedFile> $photos */
    private function checkText(User $user, ?HasPermissionScope $place, string $body, array $photos, bool $allowEmpty = false, int $room = self::MAX_BODY): void
    {
        $text = RichText::plain($body);
        $pictures = InlineImages::found($body);
        if ($text === '' && $pictures === [] && ! $allowEmpty) {
            throw ValidationException::withMessages(['body' => __('forumwright::groups.empty')]);
        }
        if (strlen($body) > max($room, RichText::FITS) || ($room === self::MAX_BODY && (mb_strlen($body) > $room * 2 || mb_strlen($text) > $room))) {
            throw self::tooLong($room);
        }
        if (RichText::hasLink($body) && ! $this->access->can($user, 'post.links', $place)) {
            throw ValidationException::withMessages(['body' => app(NotYet::class)->say($user, 'post.links', $place)]);
        }
        if (($photos !== [] || $pictures !== []) && ! $this->access->can($user, 'upload.create', $place)) {
            throw ValidationException::withMessages([$photos !== [] ? 'photos' : 'body' => app(NotYet::class)->say($user, 'upload.create', $place)]);
        }
        InlineImages::check($body);
    }

    private function limit(User $user, string $what, int $max, int $seconds): void
    {
        $key = "groups:{$what}:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw ValidationException::withMessages(['body' => __('forumwright::messages.slow_down', ['seconds' => RateLimiter::availableIn($key)])]);
        }
        RateLimiter::hit($key, $seconds);
    }
}
