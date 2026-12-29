<?php

namespace Forumwright\Federation;

use Forumwright\Content\RichText;
use Forumwright\Forum\PostAccess;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Forumwright\Settings\Settings;
use Forumwright\Settings\ShareImage;
use Forumwright\Settings\Theme;
use Forumwright\Support\SiteAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What we publish: actor documents (members are Person, public groups Group per FEP-1b12, the site Application),
 * objects (a discussion or group post, a reply: Notes, threaded with inReplyTo) and the activities around them.
 * Only what a guest could see is ever published. The @context, Multikey (FEP-521a) and profile rows are ported
 * from ernestdefoe/federation.
 */
final class Documents
{
    public const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    public function __construct(private readonly Fed $fed, private readonly Keys $keys, private readonly PostAccess $access) {}

    /** @return array<int, mixed> */
    public function context(): array
    {
        return [
            'https://www.w3.org/ns/activitystreams',
            'https://w3id.org/security/v1',
            [
                'Hashtag' => 'as:Hashtag', 'sensitive' => 'as:sensitive', 'manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers',
                'toot' => 'http://joinmastodon.org/ns#', 'discoverable' => 'toot:discoverable', 'indexable' => 'toot:indexable',
                'schema' => 'http://schema.org#', 'PropertyValue' => 'schema:PropertyValue', 'value' => 'schema:value',
                'Multikey' => 'https://w3id.org/security#Multikey',
                'assertionMethod' => ['@id' => 'https://w3id.org/security#assertionMethod', '@type' => '@id'],
                'publicKeyMultibase' => ['@id' => 'https://w3id.org/security#publicKeyMultibase', '@type' => 'https://w3id.org/security#multibase'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function person(User $user): array
    {
        $url = $this->fed->userUrl($user);
        $profile = SiteAddress::during(fn () => route('forumwright.profile', $user->handle));
        $pem = $this->keys->public('user', $user->id);
        $doc = [
            '@context' => $this->context(), 'id' => $url, 'type' => 'Person',
            'preferredUsername' => $user->handle, 'name' => $user->display_name,
            'summary' => $user->bio ? e(Str::limit(strip_tags((string) $user->bio), 400)) : '',
            'manuallyApprovesFollowers' => false, 'discoverable' => true, 'indexable' => true,
            'published' => $user->created_at?->toIso8601ZuluString(),
            'inbox' => $url.'/inbox', 'outbox' => $url.'/outbox', 'followers' => $url.'/followers',
            'endpoints' => ['sharedInbox' => $this->fed->base().'/ap/inbox'],
            'url' => $profile,
            'attachment' => [['type' => 'PropertyValue', 'name' => 'Profile', 'value' => '<a href="'.e($profile).'" rel="me" target="_blank">'.e($this->fed->handleOf($user)).'</a>']],
            'publicKey' => ['id' => $url.'#main-key', 'owner' => $url, 'publicKeyPem' => $pem],
            'assertionMethod' => $this->assertionMethod($url, $pem),
        ];
        if ($user->avatar_path) {
            $doc['icon'] = ['type' => 'Image', 'url' => Storage::disk('public')->url($user->avatar_path)];
        }

        return $doc;
    }

    /**
     * A member who stopped sharing (or is gone), or a group that isn't public any more: only what a server needs to
     * check the Deletes that are still going out. No name, bio or picture. Null when nothing is.
     *
     * @return array<string, mixed>|null
     */
    public function keyOnly(string $type, int $id): ?array
    {
        $waiting = DB::table('fed_notes')->where($type === 'user' ? 'author_id' : 'group_id', $id)->exists();
        if (! $waiting && ! $this->keys->needed($type, $id)) {
            return null;
        }
        $url = $this->fed->base().'/ap/'.($type === 'user' ? 'users/' : 'groups/').$id;

        return ['@context' => $this->context(), 'id' => $url, 'type' => $type === 'user' ? 'Person' : 'Group', 'inbox' => $url.'/inbox',
            'publicKey' => ['id' => $url.'#main-key', 'owner' => $url, 'publicKeyPem' => $this->keys->public($type, $id)]];
    }

    /** @return array<string, mixed> */
    public function group(Group $group): array
    {
        $url = $this->fed->groupUrl($group);
        $pem = $this->keys->public('group', $group->id);

        return [
            '@context' => $this->context(), 'id' => $url, 'type' => 'Group',
            'preferredUsername' => $group->slug, 'name' => $group->name,
            'summary' => e(Str::limit(strip_tags((string) ($group->tagline ?: $group->about)), 400)),
            'manuallyApprovesFollowers' => false, 'discoverable' => true,
            'inbox' => $url.'/inbox', 'outbox' => $url.'/outbox', 'followers' => $url.'/followers',
            'endpoints' => ['sharedInbox' => $this->fed->base().'/ap/inbox'],
            'url' => SiteAddress::during(fn () => $group->url()),
            'publicKey' => ['id' => $url.'#main-key', 'owner' => $url, 'publicKeyPem' => $pem],
            'assertionMethod' => $this->assertionMethod($url, $pem),
        ];
    }

    /** @return array<string, mixed> */
    public function site(): array
    {
        $url = $this->fed->siteUrl();
        $pem = $this->keys->public('site', 0);

        // The community itself (FEP-1b12 Group): following it brings every new public discussion and group post.
        return [
            '@context' => $this->context(), 'id' => $url, 'type' => 'Group', 'preferredUsername' => $this->fed->communityName(),
            'name' => (string) app(Settings::class)->get('site.name', config('app.name')),
            'summary' => e((string) app(Settings::class)->get('site.tagline', '')),
            'inbox' => $this->fed->base().'/ap/inbox', 'outbox' => $url.'/outbox', 'followers' => $url.'/followers',
            'endpoints' => ['sharedInbox' => $this->fed->base().'/ap/inbox'], 'url' => $this->fed->base().'/',
            'manuallyApprovesFollowers' => false, 'discoverable' => true,
            'icon' => ['type' => 'Image', 'url' => app(Theme::class)->icon(512)],
            'publicKey' => ['id' => $url.'#main-key', 'owner' => $url, 'publicKeyPem' => $pem],
            'assertionMethod' => $this->assertionMethod($url, $pem),
        ];
    }

    public function noteId(Post|Reply $s): string
    {
        return $this->fed->base().'/ap/notes/'.($s instanceof Post ? 'p' : 'r').'/'.$s->id;
    }

    /** Whether a guest can read it here now. $held: one that only waits for a moderator counts as if it was up. */
    public function open(Post|Reply $s, bool $held = false): bool
    {
        $post = $s instanceof Post ? $s : $s->post;
        $hidden = fn (Post|Reply $x) => $x->hidden_at !== null && ! ($held && $x->hidden_reason === ModQueue::HELD);

        return $post !== null && ! $hidden($s) && ! $hidden($post) && $this->access->canView(null, $post);
    }

    /**
     * Whether a post (or a reply's post) can go out: a guest could see it, nothing hidden, the author shares.
     * $held: one that only waits for a moderator still counts, for deciding whether to take it back.
     */
    public function publishable(Post|Reply $s, bool $held = false): bool
    {
        return $s->fed_object === null && $this->fed->shares($s->author) && ! ($s->keptFrom('fediverse') && $s->keptFrom('bluesky')) && $this->open($s, $held);
    }

    /** @return array<string, mixed> a Note for a discussion, group post or reply */
    public function note(Post|Reply $s): array
    {
        $post = $s instanceof Post ? $s : $s->post;
        $author = $s->author;
        $actor = $this->fed->userUrl($author);
        $html = RichText::elsewhere(RichText::clean((string) $s->body));
        $url = SiteAddress::during(fn () => $s instanceof Post ? $s->url() : $post->url().'#r'.$s->id);
        $content = ($s instanceof Post && $s->title ? '<p><strong>'.e($s->title).'</strong></p>' : '').$html
            .($s instanceof Post ? '<p><a href="'.e($url).'">'.e(Str::limit($url, 80)).'</a></p>' : '');
        $cc = [$actor.'/followers'];
        if ($post->group_id !== null && $post->group) {
            $cc[] = $this->fed->groupUrl($post->group).'/followers';
        }
        $note = [
            'id' => $this->noteId($s), 'type' => 'Note', 'attributedTo' => $actor,
            'content' => $this->absoluteLinks($content), 'url' => $url,
            'published' => $s->created_at?->toIso8601ZuluString(),
            'to' => [self::PUBLIC], 'cc' => $cc, 'sensitive' => false,
        ];
        if ($s->edited_at !== null) {
            $note['updated'] = $s->edited_at->toIso8601ZuluString();
        }
        if ($s instanceof Post && $s->title) {
            $note['name'] = $s->title;
        }
        if ($post->group_id !== null && $post->group) {
            $note['audience'] = $this->fed->groupUrl($post->group);
        }
        if ($s instanceof Reply) {
            $note['inReplyTo'] = $this->parentObject($s);
            if (($to = $this->answered($s)) !== null && $to->inbox) { // named in it, or their server tells them nothing
                $note['cc'][] = $to->uri;
                $note['tag'] = [['type' => 'Mention', 'href' => $to->uri, 'name' => '@'.$to->handle]];
            }
            $note['context'] = $this->noteId($post);
        }
        $images = $s instanceof Post ? $post->images : collect();
        if ($images->isNotEmpty()) {
            $note['attachment'] = $images->map(fn ($i) => ['type' => 'Image', 'mediaType' => 'image/webp', 'url' => SiteAddress::during(fn () => $post->imageUrl($i->id)), 'width' => $i->width, 'height' => $i->height])->values()->all();
        }

        return $note;
    }

    /** @return array<string, mixed> the community's own post about a discussion (for Bluesky): its title, link and picture */
    public function communityNote(Post $post): array
    {
        $site = $this->fed->siteUrl();
        $url = $this->shortUrl($post);
        $image = $post->images->first();

        return [
            'id' => $this->communityNoteId($post->id), 'type' => 'Note', 'attributedTo' => $site,
            'content' => '<p>'.e($post->title).'</p><p><a href="'.e($url).'">'.e($url).'</a></p>', 'url' => $url,
            'published' => $post->created_at?->toIso8601ZuluString(),
            'to' => [self::PUBLIC], 'cc' => [$site.'/followers'], 'sensitive' => false,
            'attachment' => [$image
                ? ['type' => 'Image', 'mediaType' => 'image/webp', 'url' => SiteAddress::during(fn () => $post->imageUrl($image->id)), 'width' => $image->width, 'height' => $image->height, 'name' => $post->title]
                : ['type' => 'Image', 'mediaType' => app(ShareImage::class)->type(), 'url' => SiteAddress::during(fn () => app(ShareImage::class)->url()), 'width' => ShareImage::WIDTH, 'height' => ShareImage::HEIGHT, 'name' => (string) app(Settings::class)->get('site.name', config('app.name'))]],
        ];
    }

    /** The short address (no words from the title): Bluesky allows 300 characters in all. */
    public function shortUrl(Post $post): string
    {
        return SiteAddress::during(fn () => $post->isDiscussion() ? route('forumwright.discussions.show', $post->id) : route('forumwright.posts.show', ['group' => $post->group?->slug, 'post' => $post->id]));
    }

    /** @return array<string, mixed> a member's answer as the community says it on Bluesky */
    public function communityAnswer(Reply $r, string $answers, string $content, string $url): array
    {
        $site = $this->fed->siteUrl();
        $note = ['id' => $this->answerId((int) $r->id), 'type' => 'Note', 'attributedTo' => $site, 'content' => $content, 'url' => $url, 'inReplyTo' => $answers,
            'published' => $r->created_at?->toIso8601ZuluString(), 'to' => [self::PUBLIC], 'cc' => [$site.'/followers'], 'sensitive' => false];
        if (($to = $this->answered($r)) !== null && $to->inbox) {
            $note['cc'][] = $to->uri;
            $note['tag'] = [['type' => 'Mention', 'href' => $to->uri, 'name' => '@'.$to->handle]];
        }

        return $note;
    }

    public function answerId(int $replyId): string
    {
        return $this->fed->base().'/ap/notes/a/'.$replyId;
    }

    /** @return array<string, mixed> the community likes something from elsewhere */
    public function like(string $type, int $id, int $number, string $object, string $author): array
    {
        $site = $this->fed->siteUrl();

        return ['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => $site.'#like/'.$type.'/'.$id.'/'.$number, 'type' => 'Like', 'actor' => $site, 'object' => $object, 'to' => [$author]];
    }

    /** @return array<string, mixed> */
    public function unlike(string $type, int $id, int $number, string $object, string $author): array
    {
        $like = $this->like($type, $id, $number, $object, $author);

        return ['@context' => $like['@context'], 'id' => $like['id'].'/undo', 'type' => 'Undo', 'actor' => $like['actor'], 'object' => array_diff_key($like, ['@context' => 0]), 'to' => [$author]];
    }

    /** @return array<string, mixed> */
    public function deleteCommunityNote(int $postId): array
    {
        return $this->deleteCommunity($this->communityNoteId($postId));
    }

    /** @return array<string, mixed> something the community itself said */
    public function deleteCommunity(string $id): array
    {

        return ['@context' => $this->context(), 'id' => $id.'#delete', 'type' => 'Delete', 'actor' => $this->fed->siteUrl(),
            'to' => [self::PUBLIC], 'object' => ['id' => $id, 'type' => 'Tombstone']];
    }

    public function communityNoteId(int $postId): string
    {
        return $this->fed->base().'/ap/notes/c/'.$postId;
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public function create(array $object): array
    {
        return ['@context' => $this->context(), 'id' => $object['id'].'#create', 'type' => 'Create', 'actor' => $object['attributedTo'],
            'published' => $object['published'] ?? null, 'to' => $object['to'], 'cc' => $object['cc'], 'object' => $object];
    }

    /**
     * A group (or the community) passes a post or reply on to its followers (FEP-1b12).
     *
     * @param  array<string, mixed>  $activity
     * @return array<string, mixed>
     */
    public function announce(?Group $group, array $activity): array
    {
        $url = $group ? $this->fed->groupUrl($group) : $this->fed->siteUrl();

        return ['@context' => $this->context(), 'id' => $url.'#announce/'.Str::random(16), 'type' => 'Announce', 'actor' => $url,
            'to' => [self::PUBLIC], 'cc' => [$url.'/followers'], 'object' => $activity];
    }

    /**
     * The same as a plain boost of the post. Mastodon, GoToSocial and others look for a post in an Announce and can't do
     * anything with an activity in it; Lemmy sends both for the same reason.
     *
     * @return array<string, mixed>
     */
    public function boost(?Group $group, Post $post): array
    {
        return ['published' => now()->toIso8601ZuluString(), 'object' => $this->noteId($post)] + $this->announce($group, []);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public function update(array $object): array
    {
        return ['@context' => $this->context(), 'id' => $object['id'].'#update-'.time(), 'type' => 'Update', 'actor' => $object['attributedTo'],
            'to' => $object['to'], 'cc' => $object['cc'], 'object' => $object];
    }

    /** @return array<string, mixed> */
    public function delete(Post|Reply $s, int $authorId): array
    {
        return $this->deleteNote($s instanceof Post ? 'p' : 'r', (int) $s->id, $authorId);
    }

    /** @return array<string, mixed> the account itself is gone, not only a post */
    public function deleteAccount(int $userId): array
    {
        $url = $this->fed->base().'/ap/users/'.$userId;

        return ['@context' => $this->context(), 'id' => $url.'#delete', 'type' => 'Delete', 'actor' => $url, 'to' => [self::PUBLIC], 'object' => $url];
    }

    /** @return array<string, mixed> the group itself is gone */
    public function deleteGroup(int $groupId): array
    {
        $url = $this->fed->base().'/ap/groups/'.$groupId;

        return ['@context' => $this->context(), 'id' => $url.'#delete', 'type' => 'Delete', 'actor' => $url, 'to' => [self::PUBLIC], 'object' => $url];
    }

    /** @return array<string, mixed> for one that may be gone here already */
    public function deleteNote(string $type, int $id, int $authorId): array
    {
        $note = $this->fed->base().'/ap/notes/'.$type.'/'.$id;

        return ['@context' => $this->context(), 'id' => $note.'#delete', 'type' => 'Delete', 'actor' => $this->fed->base().'/ap/users/'.$authorId,
            'to' => [self::PUBLIC], 'object' => ['id' => $note, 'type' => 'Tombstone']];
    }

    /**
     * A group (0: the community) passes a Delete on to its followers, as it did the post (FEP-1b12); the group itself may be gone.
     *
     * @param  array<string, mixed>  $activity
     * @return array<string, mixed>
     */
    public function announceAs(int $groupId, array $activity): array
    {
        return $this->announce($groupId === 0 ? null : (new Group)->forceFill(['id' => $groupId]), $activity);
    }

    /** Who a reply answers, if they're elsewhere: whoever wrote the reply above it, or the post. */
    public function answered(Reply $r): ?object
    {
        $author = $r->parent_id === null ? $r->post->user_id : Reply::query()->whereKey($r->parent_id)->value('user_id');

        return $author === null ? null : DB::table('users')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'users.fed_remote_actor_id')
            ->where('users.id', $author)->whereNull('users.anonymized_at')->first(['fed_remote_actors.uri', 'fed_remote_actors.handle', 'fed_remote_actors.inbox', 'fed_remote_actors.shared_inbox']);
    }

    /** What a reply answers: the reply above it, or the post; if that came from elsewhere, its own id there. */
    private function parentObject(Reply $r): string
    {
        if ($r->parent_id !== null) {
            $parent = Reply::query()->find($r->parent_id, ['id', 'fed_object']);
            if ($parent !== null) {
                return $parent->fed_object ?? $this->noteId($parent);
            }
        }

        return $r->post->fed_object ?? $this->noteId($r->post);
    }

    /** Our own links in a body are relative (/@handle, /i/…): elsewhere they need the site's address. */
    private function absoluteLinks(string $html): string
    {
        return (string) preg_replace('~(href|src)="/(?!/)~', '$1="'.$this->fed->base().'/', $html);
    }

    /** @return list<array<string, string>> */
    private function assertionMethod(string $owner, string $pem): array
    {
        $mb = $this->multibase($pem);

        return $mb === '' ? [] : [['id' => $owner.'#main-key-multikey', 'type' => 'Multikey', 'controller' => $owner, 'publicKeyMultibase' => $mb]];
    }

    /** An RSA public key as a FEP-521a multibase Multikey (multicodec rsa-pub, base58btc). */
    private function multibase(string $pem): string
    {
        $pub = openssl_pkey_get_public($pem);
        $d = $pub ? openssl_pkey_get_details($pub) : false;
        if (! $d || ! isset($d['rsa']['n'], $d['rsa']['e'])) {
            return '';
        }
        $int = function (string $b): string {
            $b = ltrim($b, "\x00") ?: "\x00";
            if (ord($b[0]) & 0x80) {
                $b = "\x00".$b;
            }

            return "\x02".self::len(strlen($b)).$b;
        };
        $body = $int($d['rsa']['n']).$int($d['rsa']['e']);

        return 'z'.self::base58("\x85\x24\x30".self::len(strlen($body)).$body);
    }

    private static function len(int $n): string
    {
        if ($n < 0x80) {
            return chr($n);
        }
        $out = '';
        while ($n > 0) {
            $out = chr($n & 0xFF).$out;
            $n >>= 8;
        }

        return chr(0x80 | strlen($out)).$out;
    }

    private static function base58(string $data): string
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $bytes = array_values(unpack('C*', $data) ?: []);
        $len = count($bytes);
        $zeros = 0;
        while ($zeros < $len && $bytes[$zeros] === 0) {
            $zeros++;
        }
        $out = '';
        $start = $zeros;
        while ($start < $len) {
            $rem = 0;
            for ($i = $start; $i < $len; $i++) {
                $acc = ($rem << 8) + $bytes[$i];
                $bytes[$i] = intdiv($acc, 58);
                $rem = $acc % 58;
            }
            $out = $alphabet[$rem].$out;
            while ($start < $len && $bytes[$start] === 0) {
                $start++;
            }
        }

        return str_repeat('1', $zeros).$out;
    }

    /** Follower count for a collection page (who they are stays private). */
    public function followerCount(string $type, int $id): int
    {
        return DB::table('fed_followers')->where('owner_type', $type)->where('owner_id', $id)->count();
    }
}
