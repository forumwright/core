<?php

namespace Forumwright\Moderation;

use Forumwright\Content\RichText;
use Forumwright\Links\LinkPreviews;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Spam protection without a CAPTCHA, in layers. It learns from moderators: what they remove as spam (its link
 * domains and its exact words) makes a new member's post that carries the same thing wait for review. It also
 * holds a new member's post with many links, or the same text again and again. (Members below trust level 1
 * can't post links at all.) Trusted members and the team are never held.
 */
final class SpamGuard
{
    /** Below this trust level (or younger than a day) a member's posts are checked. */
    public const TRUSTED_LEVEL = 2;

    public const NEW_MEMBER_LINKS = 3;

    /** Days somebody is new when they change something. Level 2 is given by hand, so most who've been here for years are below it. */
    public const NEW_FOR = 30;

    /** A moderator removed this as spam: remember its domains and its words. */
    public function learn(?User $moderator, Post|Reply $subject): void
    {
        $body = $subject instanceof Post ? self::withPoll((string) $subject->body, self::polls([(int) $subject->id])[(int) $subject->id] ?? '') : (string) $subject->body;
        foreach (self::domains($body) as $domain) {
            $this->signal('domain', $domain, $moderator);
        }
        $text = self::fingerprint($body, $subject instanceof Post ? $subject->title : null);
        if ($text !== null) {
            $this->signal('text', $text, $moderator);
        }
    }

    /**
     * Why a new member's post should wait for a moderator, or null to let it through.
     *
     * @param  string  $poll  the words of a poll that will hang on it (Polls::words): read with the post's own
     */
    public function holdReason(User $author, string $html, ?string $title = null, string $poll = ''): ?string
    {
        if (! self::checks($author)) {
            return null;
        }
        $html = self::withPoll($html, $poll);
        $domains = self::domains($html);
        if ($domains !== [] && DB::table('spam_signals')->where('kind', 'domain')->whereIn('value', $domains)->exists()) {
            return 'learned_domain';
        }
        $text = self::fingerprint($html, $title);
        if ($text !== null && DB::table('spam_signals')->where('kind', 'text')->where('value', $text)->exists()) {
            return 'learned_text';
        }
        if (count(LinkPreviews::urls($html)) + count(self::extraLinks($html)) >= self::NEW_MEMBER_LINKS) {
            return 'many_links';
        }
        if ($text !== null && $this->repeats($author, $text, $poll === '' ? 3 : 2)) { // its poll isn't saved yet, so this one isn't counted
            return 'repeated';
        }

        return null;
    }

    /** A post's words with its poll's question and options under them. An address in a poll is a link here. */
    private static function withPoll(string $html, string $poll): string
    {
        return $poll === '' ? $html : $html.RichText::clean(RichText::fromPlainText($poll));
    }

    /**
     * @param  list<int>  $postIds
     * @return array<int, string> post id => its poll's words (Polls::words), for those that have one
     */
    private static function polls(array $postIds): array
    {
        $out = [];
        foreach ($postIds === [] ? [] : DB::table('polls')->join('poll_options', 'poll_options.poll_id', '=', 'polls.id')->whereIn('polls.post_id', $postIds)
            ->orderBy('poll_options.position')->get(['polls.post_id', 'polls.question', 'poll_options.text']) as $row) {
            $out[(int) $row->post_id] = ($out[(int) $row->post_id] ?? $row->question)."\n".$row->text;
        }

        return $out;
    }

    /** New members. Never somebody who decides on what waits here: they'd only let their own post in. Their rights are asked last. */
    public static function checks(User $author): bool
    {
        return ($author->trust_level < self::TRUSTED_LEVEL || $author->created_at === null || $author->created_at->gt(now()->subDay()))
            && ! ModQueue::may($author, 'post');
    }

    /** Trusted by hand, or one of the team: they may write more in an hour than somebody new. */
    public static function known(User $user): bool
    {
        return $user->trust_level >= self::TRUSTED_LEVEL || ModQueue::may($user, 'post');
    }

    /**
     * The same for a change to something that's public already, and only for what the change brings: whoever corrects a comma
     * in a post with links that was let in is left alone. And so is whoever has been here for a while and adds a link to their
     * list: for them only what's known as spam counts.
     */
    public function changeReason(User $author, string $was, string $is, ?string $titleWas = null, ?string $titleIs = null): ?string
    {
        if (! self::checks($author)) {
            return null;
        }
        $domains = array_values(array_diff(self::domains($is), self::domains($was)));
        if ($domains !== [] && DB::table('spam_signals')->where('kind', 'domain')->whereIn('value', $domains)->exists()) {
            return 'learned_domain';
        }
        $text = self::fingerprint($is, $titleIs);
        if ($text === self::fingerprint($was, $titleWas)) {
            $text = null;
        }
        if ($text !== null && DB::table('spam_signals')->where('kind', 'text')->where('value', $text)->exists()) {
            return 'learned_text';
        }
        if ($author->created_at?->lt(now()->subDays(self::NEW_FOR))) {
            return null;
        }
        [$links, $more] = [LinkPreviews::urls($is), count(self::extraLinks($is))];
        $new = array_diff($links, LinkPreviews::urls($was)) !== [] || $more > count(self::extraLinks($was));
        if ($new && count($links) + $more >= self::NEW_MEMBER_LINKS) {
            return 'many_links';
        }

        return $text !== null && $this->repeats($author, $text, 2) ? 'repeated' : null; // not saved yet: two others are enough
    }

    /** @return list<string> the outside link domains in a body, without "www." */
    public static function domains(string $html): array
    {
        $out = [];
        foreach (LinkPreviews::urls($html) as $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = (string) preg_replace('/^www\./', '', $host);
            if ($host !== '' && ! in_array($host, $out, true)) {
                $out[] = $host;
            }
        }

        return $out;
    }

    /** Short or link-only posts aren't fingerprinted (too easy to match by chance). */
    private static function fingerprint(string $html, ?string $title): ?string
    {
        $plain = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', ($title ?? '').' '.RichText::plain($html))));

        return mb_strlen($plain) < 40 ? null : hash('sha256', $plain);
    }

    /**
     * Links beyond the first few the preview list looks at.
     *
     * @return list<string>
     */
    private static function extraLinks(string $html): array
    {
        preg_match_all('~<a href="https?://~i', $html, $m);

        return array_slice($m[0], LinkPreviews::LINKS_PER_BODY);
    }

    private function repeats(User $author, string $text, int $times = 3): bool
    {
        $posts = DB::table('posts')->where('user_id', $author->id)->where('created_at', '>=', now()->subHour())->orderByDesc('id')->limit(5)->get(['id', 'title', 'body', 'has_poll']);
        $polls = self::polls($posts->where('has_poll', true)->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $recent = $posts->each(fn (object $p) => $p->body = self::withPoll((string) $p->body, $polls[(int) $p->id] ?? ''))
            ->concat(DB::table('replies')->where('user_id', $author->id)->where('created_at', '>=', now()->subHour())->orderByDesc('id')->limit(5)->get(['body']));
        $same = $recent->filter(fn ($r) => self::fingerprint((string) $r->body, $r->title ?? null) === $text)->count();

        return $same >= $times; // this one (already saved) and two more in the hour
    }

    private function signal(string $kind, string $value, ?User $moderator): void
    {
        $value = mb_substr($value, 0, 191);
        $updated = DB::table('spam_signals')->where('kind', $kind)->where('value', $value)->increment('hits', 1, ['updated_at' => now()]);
        if ($updated === 0) {
            DB::table('spam_signals')->insertOrIgnore(['kind' => $kind, 'value' => $value, 'hits' => 1, 'learned_from' => $moderator?->id, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
