<?php

namespace Forumwright\Polls;

use Forumwright\Forum\PostAccess;
use Forumwright\Models\Poll;
use Forumwright\Models\PollOption;
use Forumwright\Models\Post;
use Forumwright\Models\User;
use Forumwright\Support\InTurn;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Polls: one per discussion or group post. Members who can read it vote (one choice, or up to max_choices), and
 * can change their vote until it ends. Counts are kept on the rows, so showing results costs no counting.
 */
final class Polls
{
    public const ENDS = ['' => null, '1d' => 1, '3d' => 3, '7d' => 7, '30d' => 30];

    public function __construct(private readonly PostAccess $posts) {}

    /**
     * A poll's question and options as they'll stand, one to a line. They go through the spam check and the right to post
     * links with the post they hang on (Posting, SpamGuard): members read them like the post's own words.
     *
     * @param  list<string>  $options
     */
    public static function words(string $question, array $options): string
    {
        return implode("\n", [mb_substr(trim($question), 0, 200), ...array_slice(self::options($options), 0, Poll::MAX_OPTIONS)]);
    }

    /**
     * @param  list<string>  $raw
     * @return list<string>
     */
    private static function options(array $raw): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim((string) $o), 0, 120), $raw), fn ($o) => $o !== '')));
    }

    /** @param array{question: string, options: list<string>, max: int, ends: string, public: bool} $d */
    public function create(Post $post, array $d): Poll
    {
        $options = self::options($d['options']);
        if (count($options) < 2) {
            throw ValidationException::withMessages(['pollOptions' => __('forumwright::polls.need_two')]);
        }

        return DB::transaction(function () use ($post, $d, $options) {
            $days = self::ENDS[$d['ends']] ?? null;
            $poll = Poll::query()->create([
                'post_id' => $post->id, 'question' => mb_substr(trim($d['question']), 0, 200),
                'max_choices' => max(1, min(count($options), $d['max'])), 'public_votes' => $d['public'],
                'ends_at' => $days ? now()->addDays($days) : null,
            ]);
            foreach (array_slice($options, 0, Poll::MAX_OPTIONS) as $i => $text) {
                PollOption::query()->create(['poll_id' => $poll->id, 'text' => $text, 'position' => $i]);
            }
            $post->forceFill(['has_poll' => true])->saveQuietly();

            return $poll;
        });
    }

    public function canVote(?User $user, Poll $poll): bool
    {
        $post = $poll->post;

        return $user !== null && $user->hasVerifiedEmail() && ! $user->isSuspended() && ! $poll->ended()
            && $post->locked_at === null && $post->hidden_at === null && $this->posts->canRead($user, $post);
    }

    /**
     * Their choice (replacing any earlier one). An empty choice takes the vote back.
     *
     * @param  list<int>  $optionIds
     */
    public function vote(User $user, Poll $poll, array $optionIds): void
    {
        if (! $this->canVote($user, $poll)) {
            throw new AuthorizationException;
        }
        $valid = $poll->options()->whereIn('id', $optionIds)->pluck('id')->all();
        if (count($valid) > $poll->max_choices) {
            throw ValidationException::withMessages(['poll' => trans_choice('forumwright::polls.too_many', $poll->max_choices, ['count' => $poll->max_choices])]);
        }
        DB::transaction(function () use ($user, $poll, $valid) {
            InTurn::hold('polls', $poll->id);
            $before = DB::table('poll_votes')->where('poll_id', $poll->id)->where('user_id', $user->id)->pluck('option_id')->all();
            $gone = array_diff($before, $valid);
            $new = array_diff($valid, $before);
            if ($gone !== []) {
                DB::table('poll_votes')->where('poll_id', $poll->id)->where('user_id', $user->id)->whereIn('option_id', $gone)->delete();
                $col = DB::getQueryGrammar()->wrap('votes_count');
                DB::table('poll_options')->whereIn('id', $gone)->update(['votes_count' => DB::raw("CASE WHEN {$col} > 0 THEN {$col} - 1 ELSE 0 END")]);
            }
            foreach ($new as $id) {
                DB::table('poll_votes')->insert(['poll_id' => $poll->id, 'option_id' => $id, 'user_id' => $user->id, 'created_at' => now()]);
            }
            if ($new !== []) {
                DB::table('poll_options')->whereIn('id', $new)->increment('votes_count');
            }
            $col = DB::getQueryGrammar()->wrap('voters_count');
            if ($before === [] && $valid !== []) {
                DB::table('polls')->where('id', $poll->id)->increment('voters_count');
            } elseif ($before !== [] && $valid === []) {
                DB::table('polls')->where('id', $poll->id)->update(['voters_count' => DB::raw("CASE WHEN {$col} > 0 THEN {$col} - 1 ELSE 0 END")]);
            }
        }, InTurn::TRIES);
    }

    /** The starter or a moderator closes it now. */
    public function end(User $user, Poll $poll): void
    {
        $post = $poll->post;
        if ($user->id !== $post->user_id && ! $this->posts->canModerate($user, $post)) {
            throw new AuthorizationException;
        }
        $poll->forceFill(['ends_at' => now()])->save();
    }

    /** @return list<int> the options this member chose */
    public function mine(?User $user, Poll $poll): array
    {
        return $user ? DB::table('poll_votes')->where('poll_id', $poll->id)->where('user_id', $user->id)->pluck('option_id')->map(fn ($id) => (int) $id)->all() : [];
    }

    /** @return Collection<int, Collection<int, User>> up to 5 voters per option, when the poll shows who voted */
    public function voters(Poll $poll): Collection
    {
        if (! $poll->public_votes) {
            return collect();
        }
        $rows = DB::table('poll_votes')->where('poll_id', $poll->id)->orderByDesc('id')->limit(200)->get(['option_id', 'user_id']);
        $people = User::query()->whereIn('id', $rows->pluck('user_id')->unique()->all())->get(['id', 'handle', 'display_name', 'avatar_path'])->keyBy('id');

        return $rows->groupBy('option_id')->map(fn ($r) => $r->take(5)->map(fn ($x) => $people->get($x->user_id))->filter()->values());
    }
}
