<?php

namespace Forumwright\Members;

use Forumwright\Access\LastOwner;
use Forumwright\Groups\GroupAccess;
use Forumwright\Knowledge\Sources;
use Forumwright\Models\User;
use Forumwright\Privacy\CoreData;
use Forumwright\Privacy\Erasures;
use Forumwright\Privacy\FinishErase;
use Forumwright\Privacy\PersonalData;
use Illuminate\Database\Connection;

/**
 * Erases a member for good. The person goes at once, in one transaction: everything PersonalData lists. The row stays,
 * empty, so what they wrote keeps its place in conversations as "Deleted member"; or their posts' words go too, if they
 * asked. Files, a lot of posts and other servers' copies follow (Erasures), until nothing is left.
 */
final class Anonymizer
{
    public const STAFF_WARNING = 'Erases their name, email, password, profile, pictures, follows, connections, groups and courses for good, cancels any paid membership, and signs them out everywhere. What they posted, and messages other people have from them, stay as from “Deleted member”. This can’t be undone. For someone from another network, we keep only their address or number there, so their next message can’t bring them back.';

    /** Up to this long in the request itself, so for most people everything is gone when the page comes back. */
    private const AT_ONCE = 2.5;

    public function __construct(
        private readonly Connection $db,
        private readonly PersonalData $data,
        private readonly Erasures $erasures,
        private readonly GroupAccess $groups,
    ) {}

    /** @param string $askedBy self, staff, or server (their own server said the account is gone) */
    public function anonymize(User $user, bool $withPosts = false, string $askedBy = 'staff'): void
    {
        $id = $this->db->transaction(function () use ($user, $withPosts, $askedBy): ?int {
            app(LastOwner::class)->stays($user); // in here: the owners' rows are locked until this is done
            $fresh = User::query()->whereKey($user->id)->lockForUpdate()->first();
            if ($fresh === null || $fresh->anonymized_at !== null) {
                return null;
            }
            $files = $this->data->filesOf($fresh);
            $this->data->runDuring($fresh);
            foreach ($this->data->tables() as $table => $columns) {
                foreach ($columns as $column => $answer) {
                    match ($answer) {
                        PersonalData::DELETE => $this->db->table($table)->where($column, $fresh->id)->delete(),
                        PersonalData::CLEAR => $this->db->table($table)->where($column, $fresh->id)->update([$column => null]),
                        default => null,
                    };
                }
            }
            if ($withPosts) {
                CoreData::hidePosts((int) $fresh->id);
                app(Sources::class)->authorErased((int) $fresh->id);
            }
            $fresh->forceFill($this->data->emptied($fresh))->save(); // other servers are asked to delete their copies, in the background

            return $this->db->table('erasures')->insertGetId([
                'user_id' => $fresh->id, 'asked_by' => $askedBy, 'with_posts' => $withPosts,
                'files' => $files === [] ? null : json_encode($files), 'steps' => json_encode(array_keys($this->data->laterSteps())),
                'next_at' => now(), 'created_at' => now(),
            ]);
        }, 3);
        $user->refresh();
        $this->groups->flush();
        if ($id !== null && ! $this->erasures->work($id, self::AT_ONCE)) {
            FinishErase::dispatch($id);
        }
    }
}
