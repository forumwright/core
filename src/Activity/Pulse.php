<?php

namespace Forumwright\Activity;

use Forumwright\Access\StaffOnly;
use Forumwright\Forum\TagAccess;
use Forumwright\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What's happening right now, from real activity only: which threads are live (replies coming fast), how fast,
 * the shape of the last hour, and the questions still waiting for an answer. Every query starts from the posts
 * the viewer may see, so nothing here reveals a private group or tag.
 */
final class Pulse
{
    /** A thread is live while it has had this many replies in the last WINDOW minutes. */
    public const MIN_REPLIES = 3;

    public const WINDOW = 60;

    /** The sparkline: the last hour in 5-minute steps. */
    public const BUCKETS = 12;

    public function __construct(private readonly TagAccess $tags, private readonly StaffOnly $staff) {}

    /**
     * @param  Builder<Post>  $visible  the posts the viewer may see (hidden ones already left out)
     * @return array{posts: Collection<int, Post>, counts: array<int, int>, perMinute: array<int, float>, spark: list<int>}
     */
    public function live(Builder $visible, int $limit = 3): array
    {
        $now = Carbon::now();
        $since = $now->copy()->subMinutes(self::WINDOW);
        $ids = (clone $visible)->reorder()->select('posts.id');
        $rows = DB::table('replies')->whereNull('hidden_at')->where('created_at', '>=', $since)->whereIn('post_id', $ids->toBase())
            ->groupBy('post_id')->havingRaw('count(*) >= ?', [self::MIN_REPLIES])
            ->orderByRaw('count(*) desc')->orderByDesc('post_id')->limit($limit)
            ->get(['post_id', DB::raw('count(*) as n')]);
        if ($rows->isEmpty()) {
            return ['posts' => new Collection, 'counts' => [], 'perMinute' => [], 'spark' => []];
        }
        $counts = $rows->mapWithKeys(fn ($r) => [(int) $r->post_id => (int) $r->n])->all();
        $posts = Post::query()->whereIn('id', array_keys($counts))->with('group')->get()
            ->sortByDesc(fn (Post $p) => $counts[$p->id])->values();

        // One read of the live threads' recent reply times: the rate over the last 10 minutes, and the top thread's hour.
        $times = DB::table('replies')->whereNull('hidden_at')->where('created_at', '>=', $since)->whereIn('post_id', array_keys($counts))
            ->get(['post_id', 'created_at']);
        $perMinute = [];
        $spark = array_fill(0, self::BUCKETS, 0);
        $top = (int) $posts->first()?->id;
        $step = self::WINDOW / self::BUCKETS;
        foreach ($times as $t) {
            $ago = max(0.0, (float) Carbon::parse((string) $t->created_at)->diffInSeconds($now)) / 60;
            if ($ago <= 10) {
                $perMinute[(int) $t->post_id] = ($perMinute[(int) $t->post_id] ?? 0) + 0.1;
            }
            if ((int) $t->post_id === $top) {
                $bucket = self::BUCKETS - 1 - min(self::BUCKETS - 1, (int) floor($ago / $step));
                $spark[$bucket]++;
            }
        }

        return ['posts' => $posts, 'counts' => $counts, 'perMinute' => array_map(fn ($v) => round($v, 1), $perMinute), 'spark' => $spark];
    }

    /**
     * When nothing is live: the day so far, so the box still says something true. The busiest thread of the last
     * 24 hours and its replies, and every visible reply of the day in 12 two-hour buckets (oldest first).
     *
     * @param  Builder<Post>  $visible
     * @return array{post: ?Post, count: int, today: int, spark: list<int>}
     */
    public function quiet(Builder $visible): array
    {
        $now = Carbon::now();
        $since = $now->copy()->subDay();
        $ids = (clone $visible)->reorder()->select('posts.id');
        $times = DB::table('replies')->whereNull('hidden_at')->where('created_at', '>=', $since)->whereIn('post_id', $ids->toBase())
            ->orderByDesc('id')->limit(5000)->get(['post_id', 'created_at']);
        $spark = array_fill(0, self::BUCKETS, 0);
        $per = [];
        foreach ($times as $t) {
            $ago = max(0.0, (float) Carbon::parse((string) $t->created_at)->diffInSeconds($now)) / 3600;
            $spark[self::BUCKETS - 1 - min(self::BUCKETS - 1, (int) floor($ago / 2))]++;
            $per[(int) $t->post_id] = ($per[(int) $t->post_id] ?? 0) + 1;
        }
        arsort($per);
        $topId = array_key_first($per);

        return [
            'post' => $topId !== null ? Post::query()->with('group')->find($topId) : null,
            'count' => $topId !== null ? $per[$topId] : 0,
            'today' => $times->count(),
            'spark' => $spark,
        ];
    }

    /**
     * Discussions and threads nobody has answered yet (titled, not pinned or locked), from the last two weeks, the
     * longest-waiting first. What somebody from the team started never waits. Once a tag is said to be for questions,
     * only those tags count, and no group threads.
     *
     * @param  Builder<Post>  $visible
     * @return Collection<int, Post>
     */
    public function waiting(Builder $visible, int $limit = 4): Collection
    {
        $tags = $this->tags->waiting();

        return (clone $visible)->reorder()->where('replies_count', 0)->where('created_at', '>=', Carbon::now()->subDays(14))
            ->whereNotNull('title')->where('title', '<>', '')->whereNull('pinned_at')->whereNull('locked_at')
            ->where(fn (Builder $q) => $q->whereNull('user_id')->orWhereNotIn('user_id', $this->staff->people()))
            ->when($tags !== null, fn (Builder $q) => $q->whereIn('main_tag_id', $tags ?? []))->orderBy('created_at')->limit($limit)->with('group')->get();
    }

    /**
     * The sparkline's points for an SVG 240 wide and 48 high: a line and the filled area under it.
     *
     * @param  list<int>  $spark
     */
    public static function sparkPath(array $spark, bool $area = false): string
    {
        if ($spark === []) {
            return '';
        }
        $max = max(1, max($spark));
        $n = count($spark);
        $pts = [];
        foreach ($spark as $i => $v) {
            $pts[] = round($i / max(1, $n - 1) * 240, 1).' '.round(44 - $v / $max * 38, 1);
        }
        $line = 'M'.implode(' L', $pts);

        return $area ? $line.' L240 48 L0 48Z' : $line;
    }

    /** "2h", "40m", "3d": how long a question has waited. */
    public static function age(Carbon $since): string
    {
        $m = (int) max(1, $since->diffInMinutes(Carbon::now()));

        return match (true) {
            $m < 60 => $m.'m',
            $m < 1440 => intdiv($m, 60).'h',
            default => intdiv($m, 1440).'d',
        };
    }
}
