<?php

namespace Forumwright\Helper;

use Forumwright\Forum\PostAccess;
use Forumwright\Models\HelperLook;
use Forumwright\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use stdClass;

/** What the owner sees of the helper's work: how many posts, what they cost, and what became of each one. */
final class Report
{
    public const ANSWERED = [HelperLook::ANSWERED, HelperLook::ASKED];

    public const ALONE = [HelperLook::ALONE, HelperLook::DROPPED, HelperLook::STOPPED];

    /** Why, in the owner's words. What isn't here is the state itself. */
    private const WHY = [
        'closed' => 'Closed, solved or gone by then', 'place' => 'Not a place everyone can open', 'optout' => 'The member keeps posts out of AI', 'outside' => 'From another network',
        'too_long' => 'The discussion is too long to read whole', 'quiet' => 'Staff keep it quiet there', 'newer' => 'The member wrote more, and it read that instead', 'staff' => 'Written by staff',
        'staff_here' => 'Staff were already helping', 'person_asked' => 'A person was asked already', 'short' => 'Only a few words', 'idea' => 'An idea, no question', 'nothing' => 'Only thanks or chat',
        'aside' => 'Not a question to answer', 'member_day' => 'This member’s limit for the day', 'off' => 'It was switched off', 'paused' => 'It was paused', 'month' => 'The monthly limit was reached',
        'hour' => 'The limit per hour was reached', 'error' => 'Something went wrong here', 'discarded' => 'Staff discarded the answer', 'member_asked' => 'The member asked for a person',
        'often' => 'It has posted enough there', 'twice' => 'Two answers didn’t help', 'nothing_found' => 'No guide covers it', 'nothing_new' => 'The guides say nothing more',
        'unsure' => 'It wasn’t sure', 'source_gone' => 'A page it used isn’t open to everyone anymore', 'no_source' => 'It couldn’t show where that’s written', 'command' => 'A command that isn’t in the guides',
        'link' => 'An address that isn’t in the guides', 'language' => 'The answer was in another language', 'rules' => 'The answer broke one of its rules', 'broken' => 'The answer came back broken',
        Trouble::KEY => 'The key was refused', Trouble::UNREADABLE => 'The key can’t be read', Trouble::CREDIT => 'No credit left there', Trouble::BUSY => 'The company was too busy',
        Trouble::DOWN => 'The company couldn’t be reached', Trouble::LOST => 'The answer didn’t come in time', Trouble::REFUSED => 'The company didn’t accept it',
    ];

    public function __construct(private readonly Connection $db, private readonly PostAccess $access) {}

    /** @return array{answered: int, person: int, waiting: int, alone: int, all: int} new posts this month, by what became of them */
    public function month(): array
    {
        // Only posts: "It didn't help" and "Ask a person" are looks too, about a post that's counted already.
        $did = $this->db->table('helper_looks')->where('created_at', '>=', now()->startOfMonth())->where('did', '!=', HelperLook::NEW)
            ->where(fn ($q) => $q->where('subject', 'like', 'p%')->orWhere('subject', 'like', 'r%'))->groupBy('did')->selectRaw('did, count(*) as n')->pluck('n', 'did');
        $of = fn (string ...$states): int => (int) $did->only($states)->sum();
        $out = ['answered' => $of(...self::ANSWERED), 'person' => $of(HelperLook::PERSON), 'waiting' => $of(HelperLook::WAITING), 'alone' => $of(...self::ALONE)];

        return $out + ['all' => array_sum($out)];
    }

    /** @return array<int, int> what each day of this month cost so far, in millionths of a dollar, by its number */
    public function days(): array
    {
        $g = $this->db->getQueryGrammar();
        $day = 'date('.$g->wrap('created_at').')';
        $rows = $this->db->table('helper_calls')->where('created_at', '>=', now()->startOfMonth())->groupByRaw($day)
            ->selectRaw($day.' as d, sum(coalesce('.$g->wrap('spent').', '.$g->wrap('held').')) as n')->pluck('n', 'd');
        $out = array_fill(1, (int) now()->day, 0);
        foreach ($rows as $d => $n) {
            $out[(int) substr((string) $d, 8, 2)] = (int) $n;
        }

        return $out;
    }

    /** Posts it couldn't look at since then, because it was stopped. */
    public function missed(int $since): int
    {
        return $this->db->table('helper_looks')->where('did', HelperLook::STOPPED)->where('created_at', '>=', now()->setTimestamp($since))->count();
    }

    public function answersToday(): int
    {
        return $this->db->table('helper_looks')->whereIn('did', self::ANSWERED)->where('created_at', '>=', now()->startOfDay())->count();
    }

    /** When something didn't fit the month's limit for the first time, or now when the limit was set below what is spent; null: all fits. */
    public function limitReached(int $limit): ?int
    {
        $month = $this->db->table('helper_months')->where('month', now()->format('Y-m'))->first(['counted', 'stopped_at']);

        return match (true) {
            $month === null => null,
            $month->stopped_at !== null => (int) strtotime((string) $month->stopped_at),
            default => $limit > 0 && (int) $month->counted >= $limit ? now()->getTimestamp() : null,
        };
    }

    /** @return array<int, int> new posts in the last seven days, by main tag. Counted every ten minutes at most. */
    public function week(): array
    {
        return Cache::remember('fw:helper:week', 600, function (): array {
            $since = now()->subDays(7);
            $out = $this->db->table('posts')->where('created_at', '>=', $since)->whereNotNull('main_tag_id')->groupBy('main_tag_id')->selectRaw('main_tag_id, count(*) as n')->pluck('n', 'main_tag_id')->map(fn ($n) => (int) $n)->all();
            foreach ($this->db->table('replies')->join('posts', 'posts.id', '=', 'replies.post_id')->where('replies.created_at', '>=', $since)->whereNotNull('posts.main_tag_id')
                ->groupBy('posts.main_tag_id')->select('posts.main_tag_id')->selectRaw('count(*) as n')->pluck('n', 'main_tag_id') as $tag => $n) {
                $out[$tag] = ($out[$tag] ?? 0) + (int) $n;
            }

            return $out;
        });
    }

    /**
     * The latest posts it looked at. A title or a name shows only to someone who may open that discussion, and never of a
     * post by a member who keeps theirs out of it.
     *
     * @param  list<string>|null  $did
     * @return list<array{id: int, is: string, state: string, title: string, url: string|null, by: string|null, at: string, why: string}>
     */
    public function log(User $viewer, ?array $did, int $most): array
    {
        $looks = HelperLook::query()->with(['reply:id,user_id,post_id', 'reply.author:id,display_name'])->when($did === null, fn ($q) => $q->where('did', '!=', HelperLook::NEW), fn ($q) => $q->whereIn('did', $did))
            ->orderByDesc('id')->limit($most)->get();
        $posts = $this->access->known($viewer, array_values($looks->pluck('post_id')->unique()->all()))->load('author:id,display_name');
        $ids = $looks->whereIn('did', self::ANSWERED)->pluck('id')->all();
        $made = $ids === [] ? collect() : $this->db->table('helper_replies')->whereIn('look_id', $ids)->get(['reply_id', 'look_id', 'kind'])->keyBy('look_id');
        $sources = $made->isEmpty() ? collect() : $this->db->table('helper_sources')->whereIn('reply_id', $made->pluck('reply_id')->all())->get(['reply_id', 'source_type', 'source_id'])->groupBy('reply_id');
        $helped = $made->isEmpty() ? collect() : $this->db->table('helper_feedback')->whereIn('reply_id', $made->pluck('reply_id')->all())->where('said', 'helped')->distinct()->pluck('reply_id')->flip();
        $out = [];
        foreach ($looks as $look) {
            $post = $posts->get($look->post_id);
            $secret = $look->why === 'optout';
            $by = $look->reply_id === null ? $post?->author : $look->reply?->author;
            $reply = $made->get($look->id);
            $out[] = [
                'id' => $look->id,
                'is' => match (true) {
                    in_array($look->did, self::ANSWERED, true) => 'answered', $look->did === HelperLook::PERSON => 'person', $look->did === HelperLook::WAITING => 'waiting', default => 'alone',
                },
                'state' => match ($look->did) {
                    HelperLook::ANSWERED => 'Answered', HelperLook::ASKED => 'Asked for a detail', HelperLook::PERSON => 'To a person', HelperLook::WAITING => 'Waiting for you', default => 'Left alone',
                },
                'title' => match (true) {
                    $secret => 'A post it didn’t read', $post === null => 'A post you can’t open', default => ($look->reply_id === null ? '' : 'Re: ').$post->title,
                },
                'url' => $secret || $post === null ? null : $post->url().(($at = $reply->reply_id ?? $look->reply_id) === null ? '' : '?reply='.$at.'#r'.$at),
                'by' => $secret || $post === null ? null : $by?->display_name,
                'at' => (string) $look->created_at?->diffForHumans(),
                'why' => $reply === null ? (self::WHY[$look->why] ?? ($look->did === HelperLook::WAITING ? 'It’s in the discussion, only for staff' : ''))
                    : $this->from($sources->get($reply->reply_id), str_starts_with($look->subject, 'n') || ($look->note['check']['is'] ?? '') === 'again', $helped->has($reply->reply_id)),
            ];
        }

        return $out;
    }

    /** @param Collection<int, stdClass>|null $sources */
    private function from(?Collection $sources, bool $again, bool $helped): string
    {
        $pages = $sources?->unique(fn (object $s): string => $s->source_type.$s->source_id);
        $guides = $pages?->where('source_type', Passage::ARTICLE)->count() ?? 0;
        $talks = ($pages?->count() ?? 0) - $guides;
        $from = implode(' and ', array_filter([$guides === 0 ? '' : $guides.' '.($guides === 1 ? 'guide' : 'guides'), $talks === 0 ? '' : $talks.' '.($talks === 1 ? 'reply' : 'replies')]));

        return implode(' · ', array_filter([$from === '' ? '' : 'From '.$from, $again ? 'second try' : '', $helped ? 'helped' : '']));
    }
}
