<?php

namespace Forumwright\Helper;

use Forumwright\Content\RichText;
use Forumwright\Door\Door;
use Forumwright\Forum\PostAccess;
use Forumwright\Models\HelperLook;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Notifications\Mentions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where things stand for one new post, read fresh: who wrote it, what they said since the helper last answered, and
 * whether the helper has any business here. All of it without AI, and asked again right before it posts.
 */
final class Situation
{
    /** Shorter than this and there's nothing to answer, unless there's a picture or a link in it. */
    private const SHORT = 15;

    /** The member it would answer. */
    public readonly ?User $author;

    /** The reply it would answer; null: the post that started the discussion. */
    public readonly ?Reply $reply;

    public readonly Thread $thread;

    /** @var list<int> what the member wrote since the helper's last post, oldest first (0: the post itself) */
    public readonly array $mine;

    public readonly bool $mentioned;

    /** @var Collection<int, object{reply_id: int, kind: string}> the helper's own posts here */
    public readonly Collection $own;

    private function __construct(public readonly HelperLook $look, public readonly Post $post, private readonly Setup $setup, private readonly PostAccess $access)
    {
        $this->thread = new Thread($post, $setup, $access);
        $this->own = $this->thread->own();
        $this->reply = $look->reply_id === null ? null : $this->thread->replies->firstWhere('id', $look->reply_id);
        $this->author = $look->reply_id === null ? $post->author : $this->reply?->author;
        $last = (int) $this->own->max('reply_id');
        $mine = $this->author === null || $this->again() ? collect() : $this->thread->replies->where('user_id', $this->author->id)->where('id', '>', $last)->pluck('id');
        if ($this->author !== null && $this->author->id === $post->user_id && $last === 0) {
            $mine->prepend(0);
        }
        $this->mine = array_values($mine->all());
        $handle = (string) app(Account::class)->get()?->handle;
        $this->mentioned = $handle !== '' && in_array($handle, app(Mentions::class)->handles($this->bodies()), true);
    }

    /** Null when the post is gone. */
    public static function of(HelperLook $look, Setup $setup, PostAccess $access): ?self
    {
        $post = Post::query()->with(['author.assignedRoles', 'tags', 'group'])->find($look->post_id);

        return $post === null ? null : new self($look, $post, $setup, $access);
    }

    /** "It didn't help" was pressed, not written. */
    public function again(): bool
    {
        return str_starts_with($this->look->subject, 'n');
    }

    private function bodies(): string
    {
        return implode("\n", array_map(fn (int $id): string => (string) ($id === 0 ? $this->post->body : $this->thread->replies->firstWhere('id', $id)?->body), $this->mine));
    }

    /** What the member said, as it may be sent. */
    public function said(): string
    {
        if ($this->again()) {
            return $this->thread->text((int) $this->look->reply_id);
        }

        return implode("\n", array_map($this->thread->text(...), $this->mine));
    }

    /**
     * The title, the first post and everything this member wrote here, as it may be sent: a word they used once counts in the
     * whole discussion. Not what they quoted, and not the notes in brackets we put in place of something. The words that stand
     * for names ("Staff", "a member") stay in.
     */
    public function asked(): string
    {
        $theirs = $this->thread->replies->where('user_id', $this->author->id ?? 0)->pluck('id')->all();
        $texts = array_filter(array_map($this->thread->text(...), [0, ...$theirs]), fn (string $t): bool => $t !== Thread::NOT_IN);

        return (string) preg_replace('/^> .*$|\[(?:picture|email address|key|password|a quote that was left out)\]/m', '', implode("\n", [$this->thread->title, ...$texts]));
    }

    /** Whoever everyone in the discussion can open pages like: a guest, or any member where the community is closed. What they can't open, it stays out of. */
    public function reader(): ?User
    {
        return app(Door::class)->everyone();
    }

    /** Why it stays out of this one, or null when it may go on. */
    public function why(): ?string
    {
        $post = $this->post;
        $said = $this->look->reply_id === null ? $post : $this->reply;

        return match (true) {
            $said === null, $post->hidden_at !== null, $post->locked_at !== null, $post->solved_reply_id !== null => 'closed',
            app(Door::class)->waiting(), ! $this->setup->answersIn($post->main_tag_id), ! $this->access->canRead($this->reader(), $post) => 'place',
            $this->author === null, $this->author->anonymized_at !== null, $this->author->isSuspended(), $this->setup->is($this->author) => 'closed',
            $this->outside($said, $this->author), $this->outside($post, $post->author) => 'outside',
            ! Thread::takesPart($this->author, $said, $this->setup), ! Thread::takesPart($post->author, $post, $this->setup) => 'optout',
            $this->thread->tooLong => 'too_long',
            $this->quiet() => 'quiet',
            $this->newer() => 'newer',
            ! $this->mentioned && $this->thread->isStaff($this->author->id) => 'staff',
            ! $this->mentioned && $this->staffHere() => 'staff_here',
            ! $this->mentioned && $this->personAsked() => 'person_asked',
            ! $this->mentioned && ! $this->again() && $this->short() => 'short',
            $this->own->count() >= $this->setup->thread() => 'often', // last: it still tells staff
            default => null,
        };
    }

    private function outside(Post|Reply $words, ?User $by): bool
    {
        return $this->setup->get('outside') !== true && ($words->via !== null || $words->fed_object !== null || ($by !== null && ! $by->isFromHere()));
    }

    private function quiet(): bool
    {
        return DB::table('helper_quiet')->where('post_id', $this->post->id)->exists();
    }

    /** The same member wrote more: that one gets the look, with all of it read. */
    private function newer(): bool
    {
        return HelperLook::query()->where('post_id', $this->post->id)->where('id', '>', $this->look->id)->where('did', HelperLook::NEW)
            ->whereHas('reply', fn ($q) => $q->where('user_id', $this->author?->id)->whereNull('hidden_at'))->exists();
    }

    /** Staff wrote here since the helper's last post, or started the discussion. */
    private function staffHere(): bool
    {
        $last = (int) $this->own->max('reply_id');

        return ($last === 0 && $this->thread->isStaff($this->post->user_id))
            || $this->thread->replies->contains(fn (Reply $r): bool => $r->id > $last && $this->thread->isStaff($r->user_id));
    }

    private function personAsked(): bool
    {
        return HelperLook::query()->where('post_id', $this->post->id)->where('id', '!=', $this->look->id)->where('did', HelperLook::PERSON)->get(['id', 'note'])
            ->contains(fn (HelperLook $l): bool => ! ($l->note['back'] ?? false)); // staff can let it back in
    }

    private function short(): bool
    {
        $bodies = $this->bodies();

        return ! str_contains($bodies, '<img') && ! RichText::hasLink($bodies) && ! in_array(0, $this->mine, true)
            && preg_match_all('/[\p{L}\p{N}]/u', RichText::plain($bodies)) < self::SHORT;
    }

    /** Its last post here was a question, or said that a person will look: it doesn't post another of those. */
    public function lastWasNoAnswer(): bool
    {
        return in_array($this->own->last()?->kind, ['ask', 'person'], true);
    }

    public function answers(): int
    {
        return $this->own->where('kind', 'answer')->count();
    }
}
