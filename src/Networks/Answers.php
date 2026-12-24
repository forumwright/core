<?php

namespace Forumwright\Networks;

use Forumwright\Federation\Fed;
use Forumwright\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Each member's answer, per network, to "Share your posts there too?". Until they say yes nothing of theirs goes
 * there; changing yes to no takes back what's there. A network that's connected later is asked about on its own.
 */
final class Answers
{
    /** @var array<int, array<string, bool>> */
    private array $said = [];

    public function __construct(private readonly Networks $networks) {}

    /** @return array<string, bool> network => yes or no; one they weren't asked about isn't in it */
    public function of(User $user): array
    {
        return $this->said[$user->id] ??= DB::table('network_answers')->where('user_id', $user->id)->pluck('share', 'network')->map(fn ($s) => (bool) $s)->all();
    }

    public function shares(?User $user, string $network): bool
    {
        return $user !== null && $user->isFromHere() && $user->anonymized_at === null && $user->suspended_at === null && ($this->of($user)[$network] ?? false);
    }

    /** @return list<string> connected networks they haven't been asked about */
    public function open(User $user): array
    {
        $asking = $this->networks->asking();
        // Not about Bluesky if they're there themselves, or keep to the community altogether.
        if ($user->fed_bluesky_at !== null || ! app(Fed::class)->shares($user)) {
            $asking = array_diff($asking, ['bluesky']);
        }

        $open = $asking === [] ? [] : array_values(array_diff($asking, array_keys($this->of($user))));

        // Someone new isn't asked yet about what the community would say for them.
        return in_array('bluesky', $open, true) && ! Outsiders::approved($user) ? array_values(array_diff($open, ['bluesky'])) : $open;
    }

    /** @param list<string> $networks */
    public function save(User $user, array $networks, bool $share): void
    {
        $before = $this->of($user);
        // A no always counts, also while a network isn't connected or its license ended.
        foreach (array_intersect($networks, $share ? $this->networks->asking() : array_keys([...array_flip($this->networks->asking()), ...$before])) as $n) {
            DB::table('network_answers')->upsert([['user_id' => $user->id, 'network' => $n, 'share' => $share, 'created_at' => now(), 'updated_at' => now()]], ['user_id', 'network'], ['share', 'updated_at']);
            if (! $share && ($before[$n] ?? false)) {
                $this->networks->stopped($user, $n);
            }
        }
        unset($this->said[$user->id]);
    }

    /** Their account is deleted: the answers go, and with them the right to have anything there. */
    public function forget(User $user): void
    {
        foreach (array_keys(array_filter($this->of($user))) as $n) {
            $this->networks->stopped($user, $n);
        }
        DB::table('network_answers')->where('user_id', $user->id)->delete();
        unset($this->said[$user->id]);
    }

    public function flush(): void
    {
        $this->said = [];
    }
}
