<?php

namespace Forumwright\Helper;

use Forumwright\Content\RichText;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\Posting;
use Forumwright\Knowledge\Articles;
use Forumwright\Models\HelperLook;
use Forumwright\Models\Post;
use Forumwright\Models\Prefix;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The AI helper: a member of the community that answers new posts in the places the owner picked.
 *
 *   new post → free rules → a small check → our own search → one call to write → our code decides
 *
 * It answers only when it's sure and can show where it read it. Otherwise it asks for one detail, or brings in a person.
 * Everything here runs in the queue except posted() and what staff and members press.
 */
final class Helper
{
    /** hidden_reason of an answer whose source can't be opened by everyone anymore. */
    public const FOLDED = 'ai source gone';

    /** A post nobody answered while it was stopped is still looked at within this many hours. */
    private const LATER_HOURS = 24;

    public function __construct(
        private readonly Connection $db,
        private readonly Setup $setup,
        private readonly Client $client,
        private readonly Money $money,
        private readonly Finder $finder,
        private readonly Owners $owners,
        private readonly PostAccess $access,
        private readonly Articles $articles,
        private readonly TagAccess $tags,
        private readonly Posting $posting,
        private readonly Account $account,
    ) {}

    // --- a new post -------------------------------------------------------------------------------------------

    /** Someone wrote something. One row and one job, and only where the helper answers; the rest waits for the queue. */
    public function posted(Post|Reply $subject): void
    {
        if (! $this->setup->on() || $subject->user_id === null || $this->setup->is($subject->user_id)) {
            return;
        }
        $post = $subject instanceof Post ? $subject : Post::query()->with(['tags', 'group'])->find($subject->post_id);
        if ($post === null || ! $this->setup->answersIn($post->main_tag_id) || $this->account->trouble() !== null) {
            return;
        }
        // An answer that waits for staff is for how things were: it goes when staff answer themselves, or its reader writes more.
        // And where a person was asked for, staff who write have taken it.
        $open = $subject instanceof Reply ? HelperLook::query()->with('reply')->where('post_id', $post->id)->whereIn('did', [HelperLook::WAITING, HelperLook::PERSON])->whereNull('handled_by')->get() : collect();
        $staff = $open->isNotEmpty() && $this->access->canModerate($subject->author, $post);
        foreach ($open as $look) {
            $theirs = ($look->reply_id === null ? $post->user_id : $look->reply?->user_id) === $subject->user_id;
            if ($look->did === HelperLook::WAITING && ($theirs || $staff)) {
                $this->close($look, HelperLook::DROPPED, $theirs ? 'newer' : 'staff_here', [HelperLook::WAITING]);
            } elseif ($look->did === HelperLook::PERSON && $staff && ! $theirs) {
                $this->db->table('helper_looks')->where('id', $look->id)->whereNull('handled_by')->update(['handled_by' => $subject->user_id]);
            }
        }
        $this->queue(($subject instanceof Post ? 'p' : 'r').$subject->id, $post->id, $subject instanceof Reply ? $subject->id : null, $this->setup->number('wait') * 60);
    }

    private function queue(string $subject, int $post, ?int $reply, int $seconds): void
    {
        if ($this->db->table('helper_looks')->insertOrIgnore(['subject' => $subject, 'post_id' => $post, 'reply_id' => $reply, 'did' => HelperLook::NEW, 'created_at' => now()]) > 0) {
            LookAt::dispatch((int) $this->db->table('helper_looks')->where('subject', $subject)->value('id'))->delay($seconds)->afterCommit();
        }
    }

    /**
     * Switched on, and its account can post.
     *
     * @phpstan-impure
     */
    private function ready(): bool
    {
        return $this->setup->on() && $this->account->trouble() === null;
    }

    public function look(int $id): void
    {
        // Whoever changes the row has the job: one run twice does nothing the second time.
        $mine = $this->db->table('helper_looks')->where(['id' => $id, 'did' => HelperLook::NEW])->whereNull('started_at')->update(['started_at' => now()]) > 0;
        $look = $mine ? HelperLook::query()->find($id) : null;
        if ($look === null) {
            return;
        }
        if (! $this->ready()) {
            $this->close($look, HelperLook::ALONE, 'off');

            return;
        }
        $lock = Cache::lock('helper-post-'.$look->post_id, 120);
        if (! $lock->get()) {
            $this->again($look, 30); // it's writing in this discussion right now

            return;
        }
        try {
            $this->work($look);
        } catch (Stopped $e) {
            match ($e->limit) {
                'minute' => $this->again($look, 60),
                'member_day' => $this->close($look, HelperLook::ALONE, 'member_day'),
                default => $this->close($look, HelperLook::STOPPED, $e->limit),
            };
        } catch (Trouble $e) {
            // Lost: it may have been paid for. Refused: it would be again. Neither is tried twice.
            in_array($e->kind, [Trouble::LOST, Trouble::REFUSED], true) ? $this->person($look, Situation::of($look, $this->setup, $this->access), $e->kind) : $this->close($look, HelperLook::STOPPED, $e->kind);
        } catch (Throwable $e) {
            $this->close($look, HelperLook::ALONE, 'error');
            throw $e;
        } finally {
            $lock->release();
        }
    }

    private function again(HelperLook $look, int $seconds): void
    {
        $this->db->table('helper_looks')->where('id', $look->id)->update(['started_at' => null]);
        LookAt::dispatch($look->id)->delay($seconds);
    }

    private function work(HelperLook $look): void
    {
        $now = Situation::of($look, $this->setup, $this->access);
        $why = $now === null ? 'closed' : $now->why();
        if ($now === null || ($why !== null && $why !== 'often')) {
            $this->close($look, HelperLook::ALONE, (string) $why);

            return;
        }
        if ($this->setup->paused() !== null) {
            $this->close($look, HelperLook::STOPPED, 'paused');

            return;
        }
        if ($now->author !== null && $this->money->usedUp($now->author->id)) {
            $this->close($look, HelperLook::ALONE, 'member_day');

            return;
        }
        ['is' => $is, 'asks' => $asks, 'words' => $words] = $this->check($look, $now);
        $alone = match (true) {
            $now->mentioned => null,
            $is === 'idea', $is === 'nothing' => $is,
            ! $asks && $now->author?->id !== $now->post->user_id => 'aside',
            default => null,
        };
        if ($alone !== null) {
            $this->close($look, HelperLook::ALONE, $alone);

            return;
        }
        $again = $is === 'again' && $now->answers() > 0;
        if ($why === 'often' || ($again && $now->answers() > 1)) {
            $this->person($look, $now, $why ?? 'twice');

            return;
        }
        $offered = $this->offer($now, $words.' '.$now->thread->title.' '.$now->said(), $again);
        if ($offered === []) {
            $this->person($look, $now, $again ? 'nothing_new' : 'nothing_found');

            return;
        }
        // Read again right before the words go out: someone may have opted out, or staff may have answered.
        $this->setup->again();
        $now = $this->ready() ? Situation::of($look, $this->setup, $this->access) : null;
        if ($now === null || ($why = $now->why()) !== null) {
            $this->close($look, HelperLook::ALONE, $why ?? 'closed');

            return;
        }
        $rules = Prompts::write($this->setup->name(), $this->setup->get('voice'));
        $said = $this->client->ask(new Ask('write', $this->setup->model(), $rules, Prompts::material([
            'discussion' => ['title' => $now->thread->title, 'posts' => $now->thread->material()],
            'new' => ['by' => $now->thread->by($now->author?->id), 'text' => mb_substr($now->said(), -3000), 'says_an_answer_did_not_help' => $again],
            'tried' => $now->own->where('kind', 'answer')->map(fn (object $r): string => $now->thread->text($r->reply_id))->reject(fn (string $t): bool => in_array($t, ['', Thread::NOT_IN], true))->values()->all(),
            'sources' => array_map(fn (int $n, array $o): array => ['number' => $n, 'title' => $o['title'], 'heading' => $o['source']['heading'], 'text' => $o['text'], 'commands' => $o['commands']], array_keys($offered), $offered),
        ]), Prompts::writeForm(), 3000, 25, $now->author?->id, $look->id));
        $sources = array_map(fn (array $o): array => $o['source'], $offered);
        $draft = Draft::from($said->form, $offered, $now->said(), $rules, mayAsk: ! $now->lastWasNoAnswer());
        $look->note = ['problem' => $draft->problem, 'missing' => $draft->missing, 'checked' => $this->checked($sources)] + (array) $look->note;

        // It took a while: is all of it still so?
        $this->setup->again();
        $now = $this->ready() ? Situation::of($look, $this->setup, $this->access) : null;
        if ($now === null || ($why = $now->why()) !== null) {
            $this->close($look, HelperLook::ALONE, $why ?? 'closed');
        } elseif ($draft->kind === 'person' || ! $this->open($draft->sources, $now)) {
            $this->person($look, $now, $draft->kind === 'person' ? $draft->why : 'source_gone');
        } else {
            $look->answer = ['kind' => $draft->kind, 'html' => $draft->html, 'sources' => $draft->sources];
            if ($this->setup->get('mode') !== Setup::POST) {
                if ($this->close($look, HelperLook::WAITING, null)) {
                    $this->owners->needed($look, $now->post, 'helper_waiting');
                }
            } else {
                $this->publish($look, $now->post, [HelperLook::NEW]);
            }
        }
    }

    /**
     * What kind of post it is, from the cheapest model. When that fails, it counts as a question.
     *
     * @return array{is: string, asks: bool, words: string}
     */
    private function check(HelperLook $look, Situation $now): array
    {
        if ($now->again()) {
            return ['is' => 'again', 'asks' => true, 'words' => ''];
        }
        $saved = $look->note['check'] ?? null; // it waited for the limit since: not paid for twice
        if ($saved !== null) {
            return $saved;
        }
        $company = $this->setup->company();
        $form = null;
        try {
            $form = $this->client->ask(new Ask('check', Companies::ALL[$company]['check'], Prompts::check(), Prompts::material([
                'guides' => (string) config('app.locale'),
                'discussion' => ['title' => $now->thread->title, 'posts' => $now->thread->material(2500)],
                'new' => ['by' => $now->thread->by($now->author?->id), 'text' => mb_substr($now->said(), -2000)],
            ]), Prompts::checkForm(), in_array($company, ['google', 'mistral'], true) ? 1500 : 400, 8, $now->author?->id, $look->id))->form;
        } catch (Trouble $e) {
            if (in_array($e->kind, [Trouble::KEY, Trouble::UNREADABLE, Trouble::CREDIT, Trouble::DOWN], true)) {
                throw $e; // the other call would end the same way
            }
        }
        $is = $form['is'] ?? null;
        $out = [
            'is' => in_array($is, ['problem', 'question', 'again', 'idea', 'nothing'], true) ? $is : 'question',
            'asks' => is_bool($form['asks'] ?? null) ? $form['asks'] : true,
            'words' => is_string($form['words'] ?? null) ? mb_substr($form['words'], 0, 200) : '',
        ];
        $look->note = ['check' => $out] + (array) $look->note;
        $look->save();

        return $out;
    }

    /**
     * What it may answer from, numbered. After "that didn't work" only what it hasn't used here yet.
     *
     * @return array<int, array{title: string, text: string, commands: bool, source: array{n: int, type: string, id: int, anchor: string|null, heading: string}}>
     */
    private function offer(Situation $now, string $words, bool $again): array
    {
        // Sections that come last in search: only with a word the member wrote, or where the owner said they count.
        $tag = $this->tags->all()->get($now->post->main_tag_id ?? 0);
        $without = $this->articles->last($now->asked(), $tag === null ? [] : [$tag->id, ...array_map(fn (Tag $up): int => $up->id, $this->tags->up($tag))]);
        $also = $this->setup->get('discussions') === true ? $this->finder->discussions($words, $now->reader(), $now->post->id) : [];
        $used = $again ? $this->db->table('helper_sources')->whereIn('reply_id', $now->own->pluck('reply_id')->all() ?: [0])->get(['source_type', 'source_id', 'anchor'])
            ->map(fn (object $s): string => $s->source_type.$s->source_id.$s->anchor)->all() : [];
        $out = [];
        $n = 0;
        foreach ([...$this->finder->guides($words, $now->reader(), $without, 6 - count($also)), ...$also] as $passage) {
            foreach ($passage->parts as $part) {
                $anchor = str_contains($part['url'], '#') ? mb_substr(explode('#', $part['url'], 2)[1], 0, 80) : null;
                if (! in_array($passage->type.$passage->id.$anchor, $used, true) && $part['text'] !== '') {
                    $out[++$n] = ['title' => $passage->title, 'text' => $part['text'], 'commands' => $passage->commands, 'source' => ['n' => $n, 'type' => $passage->type, 'id' => $passage->id, 'anchor' => $anchor, 'heading' => mb_substr($part['heading'], 0, 200)]];
                }
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array{type: string, id: int}>  $sources
     * @return list<array{type: string, id: int}>
     */
    private function checked(array $sources): array
    {
        return array_values(collect($sources)->map(fn (array $s): array => ['type' => $s['type'], 'id' => $s['id']])->unique(fn (array $s): string => $s['type'].$s['id'])->all());
    }

    /**
     * Whether everyone here may open every source right now.
     *
     * @param  list<array{type: string, id: int}>  $sources
     */
    private function open(array $sources, Situation $now): bool
    {
        $of = fn (string $type): array => array_column(array_filter($sources, fn (array $s): bool => $s['type'] === $type), 'id');

        return $this->closed($of(Passage::ARTICLE), $of(Passage::REPLY), $now->reader()) === [[], []];
    }

    /**
     * The ones among these that this reader can't open.
     *
     * @param  list<int>  $articles
     * @param  list<int>  $replies
     * @return array{list<int>, list<int>}
     */
    private function closed(array $articles, array $replies, ?User $reader): array
    {
        $in = $articles === [] ? [] : $this->articles->readable($reader)->whereIn('id', $articles)->pluck('id')->all();
        $rows = $replies === [] ? collect() : Reply::query()->whereIn('id', $replies)->whereNull('hidden_at')->pluck('post_id', 'id');
        $posts = $this->access->known($reader, array_values($rows->unique()->all()))->whereNull('hidden_at');

        return [array_values(array_unique(array_diff($articles, $in))), array_values(array_unique(array_diff($replies, $rows->filter(fn (int $p): bool => $posts->has($p))->keys()->all())))];
    }

    // --- what comes of it -------------------------------------------------------------------------------------

    /**
     * Writes down what became of it, once: false when someone else did that first.
     *
     * @param  list<string>  $from
     */
    private function close(HelperLook $look, string $did, ?string $why, array $from = [HelperLook::NEW]): bool
    {
        $changes = ['did' => $did, 'why' => $why, 'note' => json_encode($look->note), 'answer' => $did === HelperLook::WAITING ? json_encode($look->answer) : null];
        $won = $this->db->table('helper_looks')->where('id', $look->id)->whereIn('did', $from)->update($changes) > 0;
        $look->refresh();

        return $won;
    }

    /** Staff are told. In the discussion it says so once, and only where it posts by itself. */
    private function person(HelperLook $look, ?Situation $now, string $why): void
    {
        if ($now === null || ! $this->close($look, HelperLook::PERSON, $why)) {
            return;
        }
        if ($this->setup->get('mode') === Setup::POST && ! $now->lastWasNoAnswer() && $now->own->count() < $this->setup->thread()) {
            $look->answer = ['kind' => 'person', 'html' => '<p>'.e(__('forumwright::helper.person')).'</p>', 'sources' => []];
            $this->publish($look, $now->post, [HelperLook::PERSON]);
        }
        $this->owners->needed($look, $now->post, 'helper_person');
    }

    /** @param list<string> $from */
    private function publish(HelperLook $look, Post $post, array $from, ?User $by = null): ?Reply
    {
        $answer = $look->answer;
        $user = $this->account->get();
        if ($answer === null || $user === null || $this->account->trouble() !== null) {
            return null;
        }

        return $this->db->transaction(function () use ($look, $post, $from, $by, $answer, $user): ?Reply {
            // The discussion's row keeps two from posting at once, so the most it may post here holds.
            $this->db->table('posts')->where('id', $post->id)->lockForUpdate()->value('id');
            $did = ['answer' => HelperLook::ANSWERED, 'ask' => HelperLook::ASKED][$answer['kind']] ?? HelperLook::PERSON;
            if ($this->db->table('helper_replies')->where('post_id', $post->id)->count() >= $this->setup->thread()
                || $this->db->table('helper_looks')->where('id', $look->id)->whereIn('did', $from)->lockForUpdate()->value('id') === null) {
                return null;
            }
            $this->db->table('helper_looks')->where('id', $look->id)->update(['did' => $did, 'why' => $did === HelperLook::PERSON ? $look->why : null, 'answer' => null, 'note' => json_encode($look->note)] + ($by === null ? [] : ['handled_by' => $by->id]));
            $reply = $this->posting->fromHelper($user, $post, $answer['html'], $look->reply_id);
            $this->db->table('helper_replies')->insert(['reply_id' => $reply->id, 'post_id' => $post->id, 'look_id' => $look->id, 'to_reply_id' => $look->reply_id, 'kind' => $answer['kind'], 'created_at' => now()]);
            $this->db->table('helper_sources')->insert(array_map(fn (array $s): array => ['reply_id' => $reply->id, 'number' => $s['n'], 'source_type' => $s['type'], 'source_id' => $s['id'], 'anchor' => $s['anchor'], 'heading' => $s['heading']], $answer['sources']));
            $look->refresh();

            return $reply;
        });
    }

    // --- staff ------------------------------------------------------------------------------------------------

    /** Staff post the answer that waits, as it is or with their changes. Null: it's no longer waiting, or can't be posted now. */
    public function approve(User $by, HelperLook $look, ?string $html = null): ?Reply
    {
        $post = $this->staff($by, $look->post_id);
        $now = Situation::of($look, $this->setup, $this->access);
        if ($look->did !== HelperLook::WAITING || $look->answer === null || $now === null) {
            return null;
        }
        if (in_array($why = $now->why(), ['closed', 'place', 'optout', 'outside', 'often'], true) || ! $this->open($look->answer['sources'], $now)) {
            $this->close($look, HelperLook::DROPPED, $why ?? 'source_gone', [HelperLook::WAITING]);

            return null;
        }
        if ($html !== null) {
            // A mention would tell somebody in the helper's name.
            $html = (string) preg_replace('~<a\b[^>]*href="[^"]*/(?:@|&#64;)[^"]*"[^>]*>(.*?)</a>~is', '$1', RichText::written($html));
            if (RichText::plain($html) === '') {
                return null;
            }
            $html = (string) preg_replace('~<(pre|code)\b.*?</\1>(*SKIP)(*FAIL)|(?<=[\s>])\[(\d{1,2})\]~s', RichText::NUMBER.'[$2]', $html); // numbers they typed themselves
            $look->answer = ['html' => $html] + $look->answer;
        }

        return $this->publish($look, $post, [HelperLook::WAITING], $by);
    }

    public function discard(User $by, HelperLook $look): void
    {
        $this->staff($by, $look->post_id);
        if ($this->close($look, HelperLook::DROPPED, 'discarded', [HelperLook::WAITING])) {
            $look->forceFill(['handled_by' => $by->id])->save();
        }
    }

    /** "I'll take it": the first one has it. */
    public function take(User $by, HelperLook $look): bool
    {
        $this->staff($by, $look->post_id);

        return $this->db->table('helper_looks')->where(['id' => $look->id, 'did' => HelperLook::PERSON])->whereNull('handled_by')->update(['handled_by' => $by->id]) > 0;
    }

    /** Staff silence it in one discussion, or let it back in. */
    public function quiet(User $by, Post $post, bool $quiet): void
    {
        $this->staff($by, $post->id);
        $quiet ? $this->db->table('helper_quiet')->insertOrIgnore(['post_id' => $post->id, 'set_by' => $by->id, 'created_at' => now()])
            : $this->db->table('helper_quiet')->where('post_id', $post->id)->delete();
        if ($quiet) {
            foreach (HelperLook::query()->where(['post_id' => $post->id, 'did' => HelperLook::WAITING])->get() as $look) {
                $this->close($look, HelperLook::DROPPED, 'quiet', [HelperLook::WAITING]);
            }

            return;
        }
        // It stayed out because it had asked for a person: that no longer holds it back.
        foreach (HelperLook::query()->where(['post_id' => $post->id, 'did' => HelperLook::PERSON])->get() as $look) {
            $look->forceFill(['note' => ['back' => true] + (array) $look->note, 'handled_by' => $look->handled_by ?? $by->id])->save();
        }
    }

    private function staff(User $by, int $post): Post
    {
        $post = Post::query()->with(['tags', 'group'])->findOrFail($post);
        if (! $this->access->canModerate($by, $post)) {
            throw new AuthorizationException;
        }

        return $post;
    }

    // --- members ----------------------------------------------------------------------------------------------

    /**
     * Under an answer: helped, not, person. Anyone who can read it may say so once (and change their mind); only the one it
     * answered, or who started the discussion, sets something off with it.
     */
    public function said(User $user, Reply $reply, string $what): void
    {
        $row = $this->db->table('helper_replies')->where('reply_id', $reply->id)->first();
        $post = Post::query()->with(['tags', 'group'])->find($reply->post_id);
        if ($row === null || $post === null || $reply->hidden_at !== null || ! in_array($what, ['helped', 'not', 'person'], true) || ! $user->hasVerifiedEmail() || ! $this->access->canRead($user, $post)) {
            throw new AuthorizationException;
        }
        $this->db->table('helper_feedback')->upsert([['reply_id' => $reply->id, 'user_id' => $user->id, 'said' => $what, 'created_at' => now()]], ['reply_id', 'user_id'], ['said']);
        $to = $row->to_reply_id === null ? $post->user_id : (int) Reply::query()->whereKey($row->to_reply_id)->value('user_id');
        if (! in_array($user->id, [$to, $post->user_id], true)) {
            return;
        }
        if ($what === 'helped') {
            if ($post->user_id === $user->id && $post->solved_reply_id === null && $post->locked_at === null && $row->kind === 'answer') {
                $this->posting->markSolved($user, $post, $reply);
            }
        } elseif ($what === 'not' && $this->ready()) {
            $this->queue('n'.$reply->id, $post->id, $row->to_reply_id === null ? null : (int) $row->to_reply_id, 0);
        } elseif ($what === 'person') {
            $new = ['subject' => 'a'.$reply->id, 'post_id' => $post->id, 'reply_id' => $row->to_reply_id, 'did' => HelperLook::PERSON, 'why' => 'member_asked', 'created_at' => now()];
            if ($this->db->table('helper_looks')->insertOrIgnore($new) > 0) {
                $this->owners->needed(HelperLook::query()->where('subject', 'a'.$reply->id)->firstOrFail(), $post, 'helper_person');
            }
        }
    }

    // --- every ten minutes ------------------------------------------------------------------------------------

    public function sweep(): void
    {
        // A run that stopped halfway may have paid for a call: not again. One whose job got lost starts anew.
        $this->db->table('helper_looks')->where('did', HelperLook::NEW)->where('started_at', '<', now()->subMinutes(10))->update(['did' => HelperLook::ALONE, 'why' => 'error']);
        if ($this->setup->accountNews($this->setup->on() && $this->account->trouble() !== null)) {
            $this->owners->tell('account');
        }
        if ($this->ready()) {
            if ($this->setup->paused() === null) {
                $this->db->table('helper_looks')->whereIn('id', $this->db->table('helper_looks')->where('did', HelperLook::STOPPED)->where('created_at', '>', now()->subHours(self::LATER_HOURS))->orderByDesc('id')->limit(10)->pluck('id')->all())
                    ->update(['did' => HelperLook::NEW, 'why' => null, 'started_at' => null, 'created_at' => $this->db->raw($this->db->getQueryGrammar()->wrap('created_at'))]);
            }
            foreach ($this->db->table('helper_looks')->where('did', HelperLook::NEW)->whereNull('started_at')->where('created_at', '<', now()->subMinutes(15 + $this->setup->number('wait')))->orderByDesc('id')->limit(10)->pluck('id') as $id) {
                LookAt::dispatch((int) $id);
            }
        }
        $this->sources();
        $this->db->table('helper_looks')->where('created_at', '<', now()->subDays(90))->delete();
        $this->db->table('helper_counts')->where('day', '<', now()->subDays(2)->toDateString())->delete();
        $this->db->table('helper_calls')->where('created_at', '<', now()->subMonths(13))->delete();
        $this->db->table('helper_months')->where('month', '<', now()->subMonths(13)->format('Y-m'))->delete();
    }

    /**
     * Answers whose source isn't open to everyone anymore go out of view, and staff hear about it.
     *
     * @param  list<int>|null  $ids  only these; null: all of them
     */
    public function sources(?string $type = null, ?array $ids = null): void
    {
        $this->db->table('helper_sources')->when($type !== null, fn ($q) => $q->where('source_type', $type)->whereIn('source_id', $ids ?? []))->select(['source_type', 'source_id'])->distinct()->get()->chunk(500)->each(function (Collection $some): void {
            $of = fn (string $t): array => array_values($some->where('source_type', $t)->pluck('source_id')->map(intval(...))->all());
            foreach (array_combine([Passage::ARTICLE, Passage::REPLY], $this->closed($of(Passage::ARTICLE), $of(Passage::REPLY), null)) as $kind => $gone) {
                $from = fn () => $this->db->table('helper_sources')->where('source_type', $kind)->whereIn('source_id', $gone ?: [0]);
                foreach (Reply::query()->with('post')->whereIn('id', $from()->distinct()->pluck('reply_id')->all())->whereNull('hidden_at')->get() as $reply) {
                    $this->fold($reply);
                }
                $from()->delete(); // so staff can show the answer again, and it stays
            }
        });
    }

    private function fold(Reply $reply): void
    {
        $look = HelperLook::query()->whereIn('id', $this->db->table('helper_replies')->where('reply_id', $reply->id)->select('look_id'))->first();
        $reply->forceFill(['hidden_at' => now(), 'hidden_reason' => self::FOLDED])->save();
        if ($reply->post !== null && $reply->post->solved_reply_id === $reply->id) { // nobody can see what solved it
            $prefix = Prefix::query()->whereKey($reply->post->prefix_id)->where('marks_solved', true)->exists();
            $reply->post->forceFill(['solved_reply_id' => null] + ($prefix ? ['prefix_id' => null] : []))->save();
        }
        if ($look !== null && $reply->post !== null) {
            $look->forceFill(['did' => HelperLook::PERSON, 'why' => 'source_gone', 'handled_by' => null])->save();
            $this->owners->needed($look, $reply->post, 'helper_person');
        }
    }
}
