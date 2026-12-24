<?php

namespace Forumwright\Federation;

use Forumwright\Links\SafeFetcher;
use Forumwright\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * People and servers elsewhere: fetching their actor documents (signed as the site, through the guarded fetcher,
 * cached an hour), remembering them, mirroring one as a member here when they reply, and delivering to their inboxes.
 */
final class Remote
{
    public const MAX_DOCUMENT = 1_048_576;

    public function __construct(private readonly SafeFetcher $fetcher, private readonly Signer $signer, private readonly Fed $fed) {}

    /** @return array<string, mixed>|null */
    public function fetch(string $url): ?array
    {
        $url = strtok($url, '#') ?: $url;
        if (strlen($url) > 500 || ! $this->fed->allows($url)) {
            return null;
        }
        $key = 'fed:doc:'.sha1($url);
        if (is_array($cached = Cache::get($key))) {
            return $cached;
        }
        try {
            $got = $this->fetcher->get($url, 'activity', self::MAX_DOCUMENT, fn (string $hop) => $this->signer->headers(['site', 0], 'get', $hop));
        } catch (UnreadableKey) {
            return null;
        }
        $doc = $got === null ? null : json_decode($got['body'], true);
        if (! is_array($doc)) {
            return null;
        }
        Cache::put($key, $doc, 3600);

        return $doc;
    }

    /** The row for a remote actor, fetched and saved (or refreshed once a day). */
    public function actor(string $uri): ?object
    {
        $uri = strtok($uri, '#') ?: $uri;
        $hash = hash('sha256', $uri);
        $row = DB::table('fed_remote_actors')->where('uri_hash', $hash)->first();
        if ($row !== null && ($row->fetched_at > now()->subDay() || ($row->user_id && User::query()->whereKey($row->user_id)->whereNotNull('anonymized_at')->exists()))) { // erased here: nothing about them is saved again
            return $row;
        }
        $doc = $this->fetch($uri);
        if ($doc === null || ($doc['id'] ?? null) !== $uri || ! is_string($doc['inbox'] ?? null)) {
            return $row;
        }
        $domain = strtolower((string) parse_url($uri, PHP_URL_HOST));
        $icon = $doc['icon']['url'] ?? (is_string($doc['icon'] ?? null) ? $doc['icon'] : null);
        $values = [
            'uri' => $uri, 'inbox' => mb_substr((string) $doc['inbox'], 0, 500),
            'shared_inbox' => is_string($doc['endpoints']['sharedInbox'] ?? null) ? mb_substr($doc['endpoints']['sharedInbox'], 0, 500) : null,
            'handle' => is_string($doc['preferredUsername'] ?? null) ? mb_substr($doc['preferredUsername'].'@'.$domain, 0, 200) : null,
            'name' => mb_substr(strip_tags((string) ($doc['name'] ?? $doc['preferredUsername'] ?? $domain)), 0, 200),
            'icon_url' => is_string($icon) && str_starts_with($icon, 'https://') ? mb_substr($icon, 0, 500) : null,
            'profile_url' => is_string($doc['url'] ?? null) && str_starts_with($doc['url'], 'http') ? mb_substr($doc['url'], 0, 500) : null,
            'domain' => $domain, 'fetched_at' => now(), 'updated_at' => now(),
        ];
        DB::table('fed_remote_actors')->upsert([$values + ['uri_hash' => $hash, 'created_at' => now()]], ['uri_hash'], array_keys($values));
        $row = DB::table('fed_remote_actors')->where('uri_hash', $hash)->first();
        if ($row?->user_id) {
            User::query()->whereKey($row->user_id)->update(['display_name' => self::displayName($row)]);
        }

        return $row;
    }

    /**
     * Someone on a network that isn't ActivityPub, as they are there now. They have no inbox, so nothing is ever
     * delivered to them, and their picture stays where it is.
     */
    public function person(string $network, string $id, string $name, ?string $handle, ?string $profileUrl): object
    {
        $hash = hash('sha256', $uri = $network.':user:'.$id);
        $values = ['name' => mb_substr(trim($name), 0, 200) ?: null, 'handle' => $handle === null ? null : mb_substr($handle, 0, 200), 'profile_url' => $profileUrl];
        $row = DB::table('fed_remote_actors')->where('uri_hash', $hash)->first();
        if ($row !== null && $row->name === $values['name'] && $row->handle === $values['handle'] && $row->profile_url === $values['profile_url']) {
            return $row;
        }
        if ($row?->user_id && User::query()->whereKey($row->user_id)->whereNotNull('anonymized_at')->exists()) {
            return $row; // erased here: nothing about them is saved again
        }
        DB::table('fed_remote_actors')->upsert([$values + ['uri_hash' => $hash, 'uri' => $uri, 'domain' => $network, 'fetched_at' => now(), 'created_at' => now(), 'updated_at' => now()]], ['uri_hash'], [...array_keys($values), 'fetched_at', 'updated_at']);
        $row = DB::table('fed_remote_actors')->where('uri_hash', $hash)->first();
        if ($row?->user_id) {
            User::query()->whereKey($row->user_id)->whereNull('anonymized_at')->update(['display_name' => self::displayName($row)]);
        }

        return (object) $row;
    }

    /** Their member here, made the first time they reply: can't sign in, shown with their handle elsewhere. */
    public function mirror(object $actor): User
    {
        if ($actor->user_id && ($u = User::query()->find($actor->user_id))) {
            return $u;
        }

        return DB::transaction(function () use ($actor) {
            $u = new User;
            $u->forceFill([
                'handle' => 'fedi_'.$actor->id,
                'display_name' => self::displayName($actor),
                'email' => 'fedi+'.$actor->id.'@invalid.invalid',
                'password' => Str::random(64),
                'email_verified_at' => now(),
                'trust_level' => 0,
                'fed_share' => false,
                'fed_remote_actor_id' => $actor->id,
            ])->save();
            DB::table('fed_remote_actors')->where('id', $actor->id)->update(['user_id' => $u->id]);

            return $u;
        });
    }

    /**
     * @param  array<string, mixed>  $activity
     * @param  array{0: string, 1: int}  $owner
     * @return int what they answered; 0: nothing, or it couldn't be signed. Both are tried again later.
     */
    public function deliver(array $owner, string $inbox, array $activity): int
    {
        if (! $this->fed->allows($inbox)) {
            return 0;
        }
        $body = (string) json_encode($activity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        try {
            $headers = $this->signer->headers($owner, 'post', $inbox, $body);
        } catch (UnreadableKey) {
            return 0;
        }

        return $this->fetcher->post($inbox, $body, $headers);
    }

    private static function displayName(object $actor): string
    {
        return mb_substr(trim((string) ($actor->name ?: $actor->handle)), 0, 60) ?: 'Someone elsewhere';
    }
}
