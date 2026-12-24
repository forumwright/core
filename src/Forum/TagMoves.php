<?php

namespace Forumwright\Forum;

use Forumwright\Access\AuditLog;
use Forumwright\Federation\RecallPosts;
use Forumwright\Import\ImportedAreas;
use Forumwright\Mail\Inbound\MailIn;
use Forumwright\Models\Post;
use Forumwright\Models\Prefix;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Deleting a tag that has discussions: they move to another one first, a batch at a time, from the cron line. Which are
 * left is read from the discussions themselves, so a run that was killed carries on where it was. The tag takes no new
 * discussions meanwhile (TagAccess::canStart), and goes once it's empty.
 */
final class TagMoves
{
    private const BATCH = 100;

    /** The most seconds one run takes: on shared hosting the cron line does everything. */
    private const SECONDS = 20;

    public function __construct(
        private readonly Connection $db,
        private readonly TagAccess $tags,
        private readonly TagPermissions $permissions,
        private readonly AuditLog $log,
        private readonly MailIn $mail,
    ) {}

    /** The discussions this tag decides about; those that only carry it as an extra one just lose it. */
    public function count(Tag $tag): int
    {
        return Post::query()->where('main_tag_id', $tag->id)->count();
    }

    /**
     * Where its discussions can go: tags this person can see that aren't going themselves.
     *
     * @return Collection<int, Tag>
     */
    public function places(User $by, Tag $tag): Collection
    {
        return $this->tags->visible($by)->reject(fn (Tag $t) => $t->id === $tag->id || $t->moving_to !== null);
    }

    /** Whether discussions of another tag are on their way into this one. */
    public function awaits(Tag $tag): bool
    {
        return $this->tags->all()->contains('moving_to', $tag->id);
    }

    /**
     * Deletes a tag, and with discussions in it, starts moving them.
     *
     * @return bool whether it's gone already: a small one is, the others follow from the cron line
     */
    public function delete(User $by, Tag $tag, ?Tag $to): bool
    {
        if (! $this->permissions->mayTouch($by, $tag)) {
            throw new AuthorizationException(__('forumwright::access.tag_unseen'));
        }
        $this->tags->flush();
        $places = $this->places($by, $tag);
        $n = $this->db->transaction(function () use ($by, $tag, $to, $places): int {
            // Both held: neither can be deleted, or sent somewhere else, by someone doing this at the same moment.
            $held = Tag::query()->whereKey(array_filter([$tag->id, $to?->id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $held->get($tag->id);
            if ($from === null || $from->moving_to !== null || Tag::query()->where('moving_to', $tag->id)->exists()) {
                throw ValidationException::withMessages(['to' => __('forumwright::access.tag_busy')]);
            }
            $n = $this->count($from);
            $there = $to === null ? null : $held->get($to->id);
            if ($n > 0 && ($there === null || $there->moving_to !== null || ! $places->has($there->id))) {
                throw ValidationException::withMessages(['to' => __('forumwright::access.tag_move_pick')]);
            }
            $this->log->record($by, 'tag.delete', 'tag', $from->id, ['name' => $from->name] + ($n > 0 ? ['discussions' => $n, 'to' => $there->id, 'to_name' => $there->name] : []));
            if ($n === 0) {
                $this->remove($from);
            } else {
                $from->forceFill(['moving_to' => $there->id])->save();
            }

            return $n;
        });
        $this->tags->flush();
        if ($n === 0) {
            return true;
        }
        if ($this->mail->current()['start_tag'] === $tag->id) {
            $this->mail->save(['start_tag' => $to->id]); // discussions started by email go along
        }
        $tag->refresh();
        $this->step($tag);

        return $this->finish($tag);
    }

    /** From the cron line. */
    public function run(): void
    {
        $until = microtime(true) + self::SECONDS;
        foreach (Tag::query()->whereNotNull('moving_to')->orderBy('id')->get() as $tag) {
            try {
                while (microtime(true) < $until) {
                    if (! $this->step($tag) && ($this->finish($tag) || $tag->refresh()->moving_to === null)) {
                        break;
                    }
                }
            } catch (Throwable $e) {
                report($e); // the others still get their turn, and this one is tried again
            }
        }
    }

    /** One batch. False when there was nothing left to move. */
    private function step(Tag $tag): bool
    {
        $this->tags->flush();
        $to = $this->tags->all()->get((int) $tag->moving_to);
        $ids = $to === null ? [] : $this->left($tag);
        if ($to === null || $ids === []) {
            return false;
        }
        $this->db->transaction(function () use ($tag, $to, $ids): void {
            $prefixes = Prefix::query()->get()->keyBy('id');
            $posts = Post::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->where('main_tag_id', $tag->id); // not one that was moved by hand just now
            foreach ($posts as $post) {
                $prefix = $prefixes->get((int) $post->prefix_id);
                $post->timestamps = false;
                $post->forceFill(['main_tag_id' => $to->id] + ($prefix !== null && ! $prefix->marks_solved && ! $prefix->allowsTag($to->id) ? ['prefix_id' => null] : []))->save(); // one by one: search listens to it
            }
            $moved = $posts->modelKeys();
            $drop = fn (int $id) => $this->db->table('post_tag')->where('tag_id', $id)->whereIn('post_id', $moved)->delete();
            $this->recount([$tag->id => -$drop($tag->id), $to->id => count($moved) - $drop($to->id)], $posts->max('last_reply_at')); // some had it as an extra tag
            $this->db->table('post_tag')->insert(array_map(fn (int $id) => ['post_id' => $id, 'tag_id' => $to->id, 'is_primary' => true], $moved));
        }, 3);
        if (! $this->tags->canView(null, $to)) {
            RecallPosts::soon(); // each batch: what guests can't read any more doesn't wait elsewhere for the last one
        }

        return true;
    }

    /** @return list<int> the next of its discussions */
    private function left(Tag $tag): array
    {
        return Post::query()->where('main_tag_id', $tag->id)->limit(self::BATCH)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** Empty: the tag goes. One that was started just before it closed is found here, and moves next time. */
    private function finish(Tag $tag): bool
    {
        return $this->db->transaction(function () use ($tag): bool {
            $tag = Tag::query()->lockForUpdate()->find($tag->id);
            if ($tag === null) {
                return true;
            }
            if ($tag->moving_to === null || $this->left($tag) !== []) {
                return false;
            }
            // Emails that wait for a moderator or for their sender go to the new tag too: with the old one they would be deleted.
            $this->db->table('mail_waiting')->where('tag_id', $tag->id)->update(['tag_id' => $tag->moving_to]);
            $this->log->record(null, 'tag.deleted', 'tag', $tag->id, ['name' => $tag->name, 'to' => $tag->moving_to]);
            $this->remove($tag);

            return true;
        });
    }

    /** An import run again makes a tag of its own for that area, with who could read it there; its old one is gone. */
    private function remove(Tag $tag): void
    {
        $this->db->table('import_map')->where('target_id', $tag->id)->whereIn('kind', ['tag', ImportedAreas::OPEN, ImportedAreas::CLOSED, ImportedAreas::CHECKED])->delete();
        $tag->delete();
        $this->tags->flush();
    }

    /**
     * So many discussions more or fewer in each tag. Always in the same order, so two changes at once don't lock each other out.
     *
     * @param  array<int, int>  $by  tag id => how many
     */
    public function recount(array $by, mixed $latest): void
    {
        $count = $this->db->getQueryGrammar()->wrap('discussions_count');
        ksort($by);
        foreach ($by as $tag => $n) {
            $less = -$n;
            $this->db->table('tags')->where('id', $tag)->update(['discussions_count' => $this->db->raw($n >= 0 ? "{$count} + {$n}" : "CASE WHEN {$count} > {$less} THEN {$count} - {$less} ELSE 0 END")]);
            if ($n > 0 && $latest !== null) {
                $this->db->table('tags')->where('id', $tag)->where(fn ($q) => $q->whereNull('last_posted_at')->orWhere('last_posted_at', '<', $latest))->update(['last_posted_at' => $latest]);
            }
        }
    }
}
