<?php

namespace Forumwright\Members;

use Forumwright\Content\RichText;
use Forumwright\Models\User;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Mutes: what a member chose not to see. People, tags, threads and groups leave their lists and feed (one query
 * for the whole set, then plain "not in" conditions); muted words fold a post or reply away instead, so nothing
 * vanishes without a word. Muted people and threads send them no notifications.
 *
 * For extensions too: this stays as it is within a major version.
 */
final class Mutes
{
    public const KINDS = ['person', 'word', 'tag', 'thread', 'group'];

    public const MAX_WORDS = 100;

    /** @var array<int, array<string, list<string>>> per member, for this request */
    private array $loaded = [];

    public function __construct(private readonly MuteTargets $targets) {}

    /** @return array<string, list<string>> kind => values */
    public function of(?User $user): array
    {
        if ($user === null) {
            return array_fill_keys(self::KINDS, []);
        }

        return $this->loaded[$user->id] ??= array_merge(array_fill_keys(self::KINDS, []), DB::table('member_mutes')->where('user_id', $user->id)
            ->orderBy('id')->get(['kind', 'value'])->groupBy('kind')->map(fn ($rows) => $rows->pluck('value')->map(fn ($v) => (string) $v)->all())->all());
    }

    public function has(?User $user, string $kind, string|int $value): bool
    {
        return in_array((string) $value, $this->of($user)[$kind] ?? [], true);
    }

    public function mute(User $user, string $kind, string|int $value): void
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);
        $value = $kind === 'word' ? self::normalWord((string) $value) : (string) (int) $value;
        if ($value === '' || $value === '0') {
            throw ValidationException::withMessages(['value' => __('forumwright::members.mute_word_invalid')]);
        }
        if ($kind === 'person' && (int) $value === $user->id) {
            return;
        }
        if ($kind === 'word' && count($this->of($user)['word']) >= self::MAX_WORDS) {
            throw ValidationException::withMessages(['value' => __('forumwright::members.mute_word_limit', ['max' => self::MAX_WORDS])]);
        }
        // Something closed to them answers like a number that was never used.
        abort_unless($kind === 'word' || $this->targets->seenBy($user, $kind, [(int) $value])->isNotEmpty(), 404);
        DB::table('member_mutes')->insertOrIgnore(['user_id' => $user->id, 'kind' => $kind, 'value' => $value, 'created_at' => now()]);
        unset($this->loaded[$user->id]);
    }

    public function unmute(User $user, string $kind, string|int $value): void
    {
        DB::table('member_mutes')->where(['user_id' => $user->id, 'kind' => $kind, 'value' => $kind === 'word' ? self::normalWord((string) $value) : (string) $value])->delete();
        unset($this->loaded[$user->id]);
    }

    /**
     * Leaves out posts by muted people and in muted threads, tags and groups ($places false: on a group's or
     * tag's own page, which they opened on purpose, only people and threads).
     *
     * @template T of Builder|QueryBuilder
     *
     * @param  T  $posts  a query on posts
     * @return T
     */
    public function hidePosts(Builder|QueryBuilder $posts, ?User $user, string $table = 'posts', bool $places = true): Builder|QueryBuilder
    {
        $m = $this->of($user);
        if ($m['person'] !== []) {
            $posts->where(fn ($q) => $q->whereNull($table.'.user_id')->orWhereNotIn($table.'.user_id', array_map('intval', $m['person'])));
        }
        if ($m['thread'] !== []) {
            $posts->whereNotIn($table.'.id', array_map('intval', $m['thread']));
        }
        if ($places && $m['group'] !== []) {
            $posts->where(fn ($q) => $q->whereNull($table.'.group_id')->orWhereNotIn($table.'.group_id', array_map('intval', $m['group'])));
        }
        if ($places && $m['tag'] !== []) {
            $posts->whereNotIn($table.'.id', DB::table('post_tag')->select('post_id')->whereIn('tag_id', array_map('intval', $m['tag'])));
        }

        return $posts;
    }

    /** The muted word a text mentions (whole words, any case), or null. */
    public function wordIn(?User $user, ?string $title, ?string $html = null): ?string
    {
        $words = $this->of($user)['word'];
        if ($words === []) {
            return null;
        }
        $text = mb_strtolower(trim(($title ?? '').' '.($html !== null ? RichText::plain($html) : '')));
        foreach ($words as $w) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($w, '/').'(?![\p{L}\p{N}])/u', $text)) {
                return $w;
            }
        }

        return null;
    }

    private static function normalWord(string $w): string
    {
        $w = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $w)));

        return mb_strlen($w) < 2 || mb_strlen($w) > 40 ? '' : $w;
    }
}
