<?php

namespace Forumwright\Federation;

use Forumwright\Content\RichText;
use Forumwright\Door\Door;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Posting;
use Forumwright\Members\Anonymizer;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Networks\Outsiders;
use Forumwright\Settings\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * What arrives in an inbox (checked first: signature, sender's server allowed). Follow (saved, Accepted), Undo
 * Follow, Create (a reply to one of ours, on a thread a guest can see: it becomes a reply here; a post that mentions
 * the community: a discussion, if the owner wants those; both from their mirrored member, through the same spam check as anyone's), Update (their reply changes, or goes when it isn't for everyone any
 * more) and Delete (it goes). Everything else is accepted and
 * ignored, and so is anything not addressed to the public. At most 30 replies an hour from one server, and 300 from all of them. Ported from ernestdefoe/federation, adapted.
 */
final class Inbox
{
    private const REPLIES_PER_SERVER = 30;

    /** From all of them together, an hour: one person can have as many servers as they like. */
    private const REPLIES_IN_ALL = 300;

    private const STARTS_IN_ALL = 30;

    private const EDITS_PER_SERVER = 120;

    /** Discussions: an hour from one server, and a day from one person, so one of them can't shut out the rest. */
    private const STARTS_PER_SERVER = 10;

    private const STARTS_PER_PERSON = 3;

    private const NOTES = ['Note', 'Article', 'Page'];

    /** The three ways servers write "everyone". */
    private const EVERYONE = [Documents::PUBLIC, 'as:Public', 'Public'];

    public function __construct(
        private readonly Verifier $verifier,
        private readonly Remote $remote,
        private readonly Fed $fed,
        private readonly PostAccess $access,
        private readonly Posting $posting,
        private readonly BlueskyStatus $bluesky,
        private readonly SentNotes $sent,
        private readonly Documents $docs,
        private readonly Settings $settings,
        private readonly TagAccess $tags,
        private readonly GroupAccess $groups,
    ) {}

    /**
     * Whether an activity is for us at all. Asked at the door, before it's queued: words meant for a few people are
     * never kept here, not even in a job, and nobody is looked up for them. The Bluesky bridge writes to our
     * accounts in private, and those are for us.
     */
    public static function wants(mixed $activity): bool
    {
        return is_array($activity) && match ($activity['type'] ?? null) {
            'Follow', 'Undo', 'Delete' => true,
            'Create' => ($activity['actor'] ?? null) === Bluesky::BRIDGE || self::public($activity, $activity['object'] ?? null),
            'Update' => is_array($activity['object'] ?? null) && in_array($activity['object']['type'] ?? null, self::NOTES, true),
            default => false,
        };
    }

    /**
     * What of it may wait in the queue: all, or only which note it is once that isn't for everyone any more (then
     * it goes here, and we don't need to know what it says now). Null: nothing, it isn't for us.
     */
    public static function keep(string $body): ?string
    {
        $activity = json_decode($body, true);
        if (! self::wants($activity)) {
            return null;
        }
        if ($activity['type'] !== 'Update' || self::public($activity, $activity['object'])) {
            return $body;
        }

        return (string) json_encode(['type' => 'Update', 'actor' => $activity['actor'] ?? null, 'object' => ['type' => 'Note', 'id' => $activity['object']['id'] ?? null]]);
    }

    /** What still counts while the community is closed: what they take back or change of theirs, and what the Bluesky bridge says. Nothing new comes in. */
    public static function whileClosed(string $body): bool
    {
        $activity = json_decode($body, true);

        return is_array($activity) && (in_array($activity['type'] ?? null, ['Delete', 'Undo', 'Update'], true) || ($activity['actor'] ?? null) === Bluesky::BRIDGE);
    }

    /** Addressed to everyone, listed (to) or not (cc). No address, or one we can't read, is private. */
    private static function public(mixed ...$things): bool
    {
        foreach ($things as $thing) {
            if (! self::everyone($thing)) {
                return false;
            }
        }

        return true;
    }

    private static function everyone(mixed $thing): bool
    {
        foreach (is_array($thing) ? [$thing['to'] ?? null, $thing['cc'] ?? null] : [] as $names) {
            $names = is_string($names) ? [$names] : $names;
            if (is_array($names) && array_is_list($names) && array_intersect(self::EVERYONE, array_filter($names, 'is_string')) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array{0: string, 1: int}|null  $owner  the actor it was sent to
     * @param  string|null  $digest  of the body as it arrived, when only part of it was kept
     */
    public function process(string $method, string $target, array $headers, string $body, ?array $owner, int $receivedAt, ?string $digest = null): void
    {
        if (! $this->fed->enabled()) {
            return;
        }
        $activity = json_decode($body, true);
        if (! self::wants($activity)) {
            return; // queued before the door asked
        }
        if (app(Door::class)->closed() && ! self::whileClosed($body)) {
            return; // it closed while this waited its turn
        }
        $signedBy = $this->verifier->verify($method, $target, $headers, $body, $receivedAt, $digest);
        if ($signedBy === null || ! $this->fed->allows($signedBy)) {
            return;
        }
        $actor = is_string($activity['actor'] ?? null) ? $activity['actor'] : '';
        if (strcasecmp(strtok($actor, '#') ?: '', strtok($signedBy, '#') ?: '') !== 0) {
            return; // signed by someone other than who it claims to be from
        }
        match ($activity['type'] ?? null) {
            'Follow' => $this->follow($activity, $actor),
            'Undo' => $this->undo($activity, $actor),
            'Create' => $actor === Bluesky::BRIDGE ? $this->fromBridge($activity, $owner) : $this->create($activity, $actor),
            'Update' => $this->edit($activity, $actor),
            'Delete' => $this->delete($activity, $actor),
            default => null,
        };
    }

    /** @param array<string, mixed> $activity */
    private function follow(array $activity, string $actorUri): void
    {
        $owner = $this->fed->ownerOf(is_string($activity['object'] ?? null) ? $activity['object'] : '');
        if ($owner === null || ! $this->followable($owner) || ($remote = $this->remote->actor($actorUri)) === null) {
            return;
        }
        DB::table('fed_followers')->insertOrIgnore(['owner_type' => $owner[0], 'owner_id' => $owner[1], 'remote_actor_id' => $remote->id, 'created_at' => now()]);
        $this->sent->reached($owner[0], $owner[1], (string) ($remote->shared_inbox ?: $remote->inbox));
        $local = match ($owner[0]) {
            'user' => $this->fed->base().'/ap/users/'.$owner[1],
            'group' => $this->fed->base().'/ap/groups/'.$owner[1],
            default => $this->fed->siteUrl(),
        };
        Deliver::dispatch($owner, [$remote->inbox], ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $local.'#accept/'.bin2hex(random_bytes(8)), 'type' => 'Accept', 'actor' => $local, 'object' => $activity]);
    }

    /** @param array<string, mixed> $activity */
    private function undo(array $activity, string $actorUri): void
    {
        $inner = $activity['object'] ?? null;
        if (! is_array($inner) || ($inner['type'] ?? null) !== 'Follow') {
            return;
        }
        $owner = $this->fed->ownerOf(is_string($inner['object'] ?? null) ? $inner['object'] : '');
        $remoteId = DB::table('fed_remote_actors')->where('uri_hash', hash('sha256', $actorUri))->value('id');
        if ($owner !== null && $remoteId !== null) {
            DB::table('fed_followers')->where(['owner_type' => $owner[0], 'owner_id' => $owner[1], 'remote_actor_id' => $remoteId])->delete();
        }
    }

    /** @param array<string, mixed> $activity */
    private function create(array $activity, string $actorUri): void
    {
        $obj = $activity['object'] ?? null;
        if (! is_array($obj) || ! in_array($obj['type'] ?? null, self::NOTES, true) || RichText::tooLong($obj['content'] ?? null)) {
            return;
        }
        if (($objectId = self::idOf($obj, $actorUri)) === null) {
            return;
        }
        if (DB::table('replies')->where('fed_object_hash', $hash = hash('sha256', $objectId))->exists() || DB::table('posts')->where('fed_object_hash', $hash)->exists()) {
            return;
        }
        $html = RichText::clean(is_string($obj['content'] ?? null) ? $obj['content'] : '');
        if (($obj['inReplyTo'] ?? null) === null) {
            $this->start($activity, $obj, $html, $objectId, $actorUri);

            return;
        }
        [$post, $parentId] = $this->answering(is_string($obj['inReplyTo']) ? $obj['inReplyTo'] : '');
        if ($post === null || $post->locked_at !== null || ! ($post->via === null ? $this->access->canRead(null, $post) : $this->docs->open($post, held: true)) || ! $this->access->openToReply($post)) {
            return; // only threads a guest can read (or could, once a moderator says yes to one that began there) and where a new member may answer
        }
        if (RichText::plain($html) === '' || $this->tooMany('replies', $actorUri, self::REPLIES_PER_SERVER) || $this->tooMany('replies', '', self::REPLIES_IN_ALL) || ($member = $this->person($actorUri)) === null) {
            return;
        }
        try {
            $this->posting->importReply($member, $post, $html, $parentId, $objectId, self::network($actorUri));
        } catch (Throwable) {
            // refused (too long, rate limit): dropped, as a refusal to a person would be
        }
    }

    /**
     * Someone mentions the community in a post of their own: it's a discussion here, under the tag the owner picked.
     *
     * @param  array<string, mixed>  $activity
     * @param  array<string, mixed>  $obj
     */
    private function start(array $activity, array $obj, string $html, string $objectId, string $actorUri): void
    {
        $id = (int) $this->settings->get('federation.mention_tag', 0);
        if ($id === 0 || ! $this->mentionsUs($activity, $obj)) {
            return;
        }
        $title = $this->title($obj, $html);
        $tag = Tag::query()->find($id);
        // Who counts first: one person who writes too much must not use up what their server may send, nor one server what all may.
        if ($title === '' || $tag === null || ! $this->tags->canView(null, $tag) || ! $this->tags->openToStart($tag)
            || $this->tooMany('starts', $actorUri, self::STARTS_PER_PERSON, person: true) || $this->tooMany('starts', $actorUri, self::STARTS_PER_SERVER) || $this->tooMany('starts', '', self::STARTS_IN_ALL)
            || ($member = $this->person($actorUri)) === null) {
            return;
        }
        try {
            $this->posting->importDiscussion($member, $tag, $title, $html, $objectId, self::network($actorUri), $this->settings->get('federation.mention_hold', true) && ! Outsiders::approved($member));
        } catch (Throwable) {
            // refused, as above
        }
    }

    /**
     * Named in it (Mastodon and the bridge), or sent to it as to a group (Lemmy).
     *
     * @param  array<string, mixed>  $activity
     * @param  array<string, mixed>  $obj
     */
    private function mentionsUs(array $activity, array $obj): bool
    {
        $names = [];
        foreach ([$activity, $obj] as $a) {
            foreach (['to', 'cc', 'audience'] as $k) {
                array_push($names, ...(is_array($a[$k] ?? null) ? array_values($a[$k]) : [$a[$k] ?? null]));
            }
            foreach (is_array($a['tag'] ?? null) ? (array_is_list($a['tag']) ? $a['tag'] : [$a['tag']]) : [] as $tag) {
                $names[] = is_array($tag) && ($tag['type'] ?? null) === 'Mention' ? $tag['href'] ?? null : null;
            }
        }

        return in_array($this->fed->siteUrl(), $names, true);
    }

    /**
     * What a discussion that began elsewhere is called: its own title, what its author warns about, or how it begins.
     *
     * @param  array<string, mixed>  $obj
     */
    private function title(array $obj, string $html): string
    {
        $us = '~@'.preg_quote($this->fed->communityName(), '~').'(@'.preg_quote($this->fed->host(), '~').')?(?![\w@-])(?!\.\w)~iu';
        $lines = array_values(array_filter(array_map(fn (string $l) => trim((string) preg_replace($us, '', RichText::plain($l)), " \n:,"), preg_split('~</(?:p|h[1-6]|li|blockquote|pre)>|<br\s*/?>~i', $html) ?: [])));
        if ($lines === []) {
            return ''; // only our name: nothing to talk about
        }
        foreach (['name', 'summary'] as $k) {
            if (is_string($obj[$k] ?? null) && ($own = trim(RichText::plain($obj[$k]))) !== '') {
                return Str::limit($own, 150);
            }
        }
        $line = $lines[0];
        if (mb_strlen($line) > 100 && preg_match('~^.{12,99}?[.!?…](?=\s)~u', $line, $m)) {
            $line = $m[0];
        }

        return rtrim(Str::limit($line, 100, '…', preserveWords: true));
    }

    /** Their member here. Null: we can't reach them, they were blocked, or they were erased here (nothing new comes in under an account that's gone). */
    private function person(string $actorUri): ?User
    {
        $remote = $this->remote->actor($actorUri);
        $member = $remote === null || $remote->blocked_at !== null ? null : $this->remote->mirror($remote);

        return $member?->anonymized_at === null ? $member : null;
    }

    private static function network(string $actorUri): string
    {
        return strcasecmp((string) parse_url($actorUri, PHP_URL_HOST), Bluesky::DOMAIN) === 0 ? 'bluesky' : 'fediverse';
    }

    /**
     * They changed something that's here. Not for everyone any more, or no words left: it goes, as if they had deleted it.
     *
     * @param  array<string, mixed>  $activity
     */
    private function edit(array $activity, string $actorUri): void
    {
        $obj = $activity['object'];
        if (($id = self::idOf($obj, $actorUri)) === null || ($subject = $this->theirs($id, $actorUri)) === null) {
            return;
        }
        $public = self::public($activity, $obj);
        if ($public && RichText::tooLong($obj['content'] ?? null)) {
            return; // what we have stays
        }
        $html = $public ? RichText::clean(is_string($obj['content'] ?? null) ? $obj['content'] : '') : '';
        if (RichText::plain($html) === '') {
            $this->posting->importDelete($subject);

            return;
        }
        $at = is_string($obj['updated'] ?? null) ? rescue(fn () => Carbon::parse($obj['updated'])->setTimezone((string) config('app.timezone'))->min(now()), null, false) : null;
        if (($at !== null && $subject->edited_at?->gt($at)) || $this->tooMany('edits', $actorUri, self::EDITS_PER_SERVER)) {
            return; // an older edit that arrives late never replaces a newer one
        }
        // Its own title follows, and so does one we made from the words, unless a moderator gave it a better one.
        $made = $subject instanceof Post && ($this->title([], (string) $subject->body) === $subject->title || is_string($obj['name'] ?? null) || is_string($obj['summary'] ?? null));
        $this->posting->importEdit($subject->author, $subject, $html, $made ? $this->title($obj, $html) : null, $at);
    }

    /** What this person wrote there that's here, and not deleted. */
    private function theirs(string $objectId, string $actorUri): Post|Reply|null
    {
        $member = DB::table('fed_remote_actors')->where('uri_hash', hash('sha256', $actorUri))->value('user_id');
        if ($member === null) {
            return null;
        }
        foreach ([Reply::class, Post::class] as $class) {
            $s = $class::query()->with('author')->where('fed_object_hash', hash('sha256', $objectId))->where('user_id', $member)->first();
            if ($s !== null) {
                return $s->hidden_reason === 'deleted by author' ? null : $s;
            }
        }

        return null;
    }

    /**
     * The id of a note, if it's from the same server as whoever sent it.
     *
     * @param  array<string, mixed>  $object
     */
    private static function idOf(array $object, string $actorUri): ?string
    {
        $id = is_string($object['id'] ?? null) ? $object['id'] : '';

        return $id !== '' && strlen($id) <= 500 && str_starts_with($id, 'https://') && strcasecmp((string) parse_url($id, PHP_URL_HOST), (string) parse_url($actorUri, PHP_URL_HOST)) === 0 ? $id : null;
    }

    /** One more of these from their server this hour (from everyone: no address; from this person: today): whether that's too many. */
    private function tooMany(string $what, string $actorUri, int $most, bool $person = false): bool
    {
        $seconds = $person ? 86400 : 3600;
        $bucket = 'fed:'.$what.':'.($person ? hash('sha256', $actorUri) : strtolower((string) parse_url($actorUri, PHP_URL_HOST))).':'.intdiv(time(), $seconds);
        Cache::add($bucket, 0, $seconds);

        $n = (int) Cache::increment($bucket);
        if ($actorUri === '' && $n === $most + 1) { // once an hour: why the rest is missing
            Log::notice('Forumwright: more came in from other servers this hour than we take, so the rest was left out.', ['what' => $what, 'most' => $most]);
        }

        return $n > $most;
    }

    /**
     * A message from the Bluesky bridge to one of our accounts: why it couldn't bridge them, usually. Kept for them to read.
     *
     * @param  array<string, mixed>  $activity
     * @param  array{0: string, 1: int}|null  $owner
     */
    private function fromBridge(array $activity, ?array $owner): void
    {
        $obj = $activity['object'] ?? null;
        $text = is_string($obj['content'] ?? null) && ! RichText::tooLong($obj['content']) ? RichText::plain(RichText::clean($obj['content'])) : '';
        $to = [...(array) ($obj['to'] ?? $activity['to'] ?? []), ...(array) ($obj['cc'] ?? $activity['cc'] ?? [])];
        if (array_intersect(self::EVERYONE, array_filter($to, 'is_string')) !== []) {
            return; // its own public posts, not a word to one of us
        }
        foreach ($to as $uri) {
            $owner = is_string($uri) ? ($this->fed->ownerOf($uri) ?? $owner) : $owner;
        }
        if ($text !== '' && $owner !== null && in_array($owner[0], ['user', 'site'], true)) {
            $this->bluesky->told($owner[1], $text);
        }
    }

    /** @param array<string, mixed> $activity */
    private function delete(array $activity, string $actorUri): void
    {
        $id = is_string($activity['object'] ?? null) ? $activity['object'] : (is_string($activity['object']['id'] ?? null) ? $activity['object']['id'] : '');
        if ($id === '') {
            return;
        }
        $remote = DB::table('fed_remote_actors')->where('uri_hash', hash('sha256', $actorUri))->first();
        if ($id === $actorUri) { // the account itself is gone there: here too, words included
            $member = $remote?->user_id ? User::query()->find($remote->user_id) : null;
            $member !== null ? app(Anonymizer::class)->anonymize($member, true, 'server') : DB::table('fed_remote_actors')->where('id', $remote->id ?? 0)->delete();

            return;
        }
        if (($subject = $this->theirs($id, $actorUri)) !== null) {
            $this->posting->importDelete($subject);
        }
    }

    /** @param array{0: string, 1: int} $owner */
    private function followable(array $owner): bool
    {
        return match ($owner[0]) {
            'user' => ($u = User::query()->find($owner[1])) !== null && $this->fed->shares($u),
            'group' => ($g = Group::query()->find($owner[1])) !== null && $this->groups->canView(null, $g),
            'site' => true,
            default => false,
        };
    }

    /** @return array{0: ?Post, 1: ?int} the post a reply answers, and the reply it answers (if any) */
    private function answering(string $inReplyTo): array
    {
        $p = preg_quote($this->fed->base(), '~');
        if (preg_match('~^'.$p.'/ap/notes/[pc]/(\d+)$~', $inReplyTo, $m)) {
            return [Post::query()->find((int) $m[1]), null];
        }
        if (preg_match('~^'.$p.'/ap/notes/[ra]/(\d+)$~', $inReplyTo, $m) && ($r = Reply::query()->find((int) $m[1]))) {
            return [$r->post, $r->parent_id ?? $r->id];
        }
        // A reply to a reply that itself came from elsewhere.
        if ($inReplyTo !== '' && ($r = Reply::query()->where('fed_object_hash', hash('sha256', $inReplyTo))->first())) {
            return [$r->post, $r->parent_id ?? $r->id];
        }

        // Or to a discussion that began there.
        return [$inReplyTo === '' ? null : Post::query()->where('fed_object_hash', hash('sha256', $inReplyTo))->whereIn('via', ['fediverse', 'bluesky'])->first(), null];
    }
}
