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
 * can't post links at all.) Trusted members are never held.
 */
final class SpamGuard
{
    /** Below this trust level (or younger than a day) a member's posts are checked. */
    public const TRUSTED_LEVEL = 2;

    public const NEW_MEMBER_LINKS = 3;

    /** A moderator removed this as spam: remember its domains and its words. */
    public function learn(?User $moderator, Post|Reply $subject): void
    {
        foreach (self::domains($subject->body) as $domain) {
            $this->signal('domain', $domain, $moderator);
        }
        $text = self::fingerprint($subject->body, $subject instanceof Post ? $subject->title : null);
        if ($text !== null) {
            $this->signal('text', $text, $moderator);
        }
    }

    /** Why a new member's post should wait for a moderator, or null to let it through. */
    public function holdReason(User $author, string $html, ?string $title = null): ?string
    {
        if (! self::checks($author)) {
            return null;
        }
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
        if ($text !== null && $this->repeats($author, $text)) {
            return 'repeated';
        }

        return null;
    }

    public static function checks(User $author): bool
    {
        return $author->trust_level < self::TRUSTED_LEVEL || $author->created_at === null || $author->created_at->gt(now()->subDay());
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

    private function repeats(User $author, string $text): bool
    {
        $recent = DB::table('posts')->where('user_id', $author->id)->where('created_at', '>=', now()->subHour())->orderByDesc('id')->limit(5)->get(['title', 'body'])
            ->concat(DB::table('replies')->where('user_id', $author->id)->where('created_at', '>=', now()->subHour())->orderByDesc('id')->limit(5)->get(['body']));
        $same = $recent->filter(fn ($r) => self::fingerprint((string) $r->body, $r->title ?? null) === $text)->count();

        return $same >= 3; // this one (already saved) and two more in the hour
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
