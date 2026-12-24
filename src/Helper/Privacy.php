<?php

namespace Forumwright\Helper;

use Forumwright\Members\ExportingAccount;
use Forumwright\Models\HelperLook;
use Forumwright\Models\User;
use Forumwright\Privacy\PersonalData;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** What the AI helper keeps that has to do with a member: what an erase does with it, and what's in their download. */
final class Privacy
{
    public const FILE = 'ai_helper.json';

    public static function declare(PersonalData $d): void
    {
        $d->table('helper_looks', ['handled_by' => PersonalData::CLEAR])
            ->table('helper_feedback', ['user_id' => PersonalData::DELETE])
            ->table('helper_counts', ['user_id' => PersonalData::DELETE])
            ->table('helper_quiet', ['set_by' => PersonalData::CLEAR])
            ->notAbout('Which replies are the AI helper’s, and the pages each was made from. They go with the discussion.', 'helper_replies', 'helper_sources')
            ->notAbout('What a call to the AI company cost. It doesn’t say about whom.', 'helper_calls', 'helper_months')
            ->user(['ai_posts' => [true]])
            ->inDownload(self::FILE, 'helper_looks', 'helper_replies', 'helper_sources', 'helper_feedback', 'helper_counts', 'users.ai_posts')
            ->notInDownload('A choice staff made about a discussion.', 'helper_quiet')
            // What was noted for staff about their question goes, and an answer to it that still waits, whether their posts stay or not.
            ->during(function (User $u): void {
                self::theirs((int) $u->id)->where('did', HelperLook::WAITING)->update(['did' => HelperLook::DROPPED, 'why' => 'closed']);
                self::theirs((int) $u->id)->update(['note' => null, 'answer' => null]);
            })
            ->postsRemoved(function (string $type, array $ids): void {
                if ($type === 'reply') {
                    app(Helper::class)->sources(Passage::REPLY, $ids);
                }
            });
    }

    /** The looks at what this member wrote. */
    private static function theirs(int $user): Builder
    {
        return DB::table('helper_looks')->where(fn (Builder $q) => $q->whereIn('reply_id', fn (Builder $s) => $s->from('replies')->select('id')->where('user_id', $user))
            ->orWhere(fn (Builder $w) => $w->whereNull('reply_id')->whereIn('post_id', fn (Builder $s) => $s->from('posts')->select('id')->where('user_id', $user))));
    }

    public function handle(ExportingAccount $e): void
    {
        $id = (int) $e->user->id;
        $looks = self::theirs($id)->orderBy('id')->get(['id', 'post_id', 'reply_id', 'did', 'why', 'note', 'created_at']);
        $sources = $answers = [];
        $replies = DB::table('helper_replies')->whereIn('look_id', $looks->pluck('id')->all())->orderBy('reply_id')->get();
        foreach (DB::table('helper_sources')->whereIn('reply_id', $replies->pluck('reply_id')->all())->orderBy('number')->get() as $s) {
            $sources[$s->reply_id][] = ['type' => $s->source_type, 'number' => $s->source_id, 'part' => $s->heading, 'address' => $s->anchor];
        }
        foreach ($replies as $r) {
            $answers[$r->look_id][] = ['reply' => $r->reply_id, 'kind' => $r->kind, 'when' => $r->created_at, 'made_from' => $sources[$r->reply_id] ?? []];
        }
        $looked = [];
        foreach ($looks as $l) {
            $note = (array) json_decode((string) $l->note, true);
            $looked[] = ['in_post' => $l->post_id, 'your_reply' => $l->reply_id, 'did' => $l->did, 'because' => $l->why, 'noted_for_staff' => array_filter([$note['problem'] ?? null, $note['missing'] ?? null]), 'when' => $l->created_at, 'answers' => $answers[$l->id] ?? []];
        }
        $e->zip->addFromString(self::FILE, json_encode([
            'ai_may_read_your_posts' => $e->user->ai_posts,
            'looked_at' => $looked,
            'what_you_said_about_answers' => DB::table('helper_feedback')->where('user_id', $id)->orderBy('id')->get(['reply_id as reply', 'said', 'created_at as when']),
            'sent_per_day' => DB::table('helper_counts')->where('user_id', $id)->orderBy('day')->get(['day', 'checks as to_sort_your_posts', 'writes as to_write_an_answer']),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
