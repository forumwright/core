<?php

namespace Forumwright\Access;

use Forumwright\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

/**
 * A community always keeps an owner who can sign in: active, their address confirmed, not erased, and the role theirs for good.
 * The last one can't be erased, suspended or lose the role, whoever asks and whichever way: somebody else is made an owner first.
 */
final class LastOwner
{
    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * Asked inside a transaction, the owners' rows stay locked until it ends: of two owners who leave at the same moment the second
     * is asked after the first has gone. (Whoever suspends by saving a User outside a transaction is asked without the lock.)
     */
    public function is(User $user): bool
    {
        $owners = $this->db->table('users')->join('role_user', 'role_user.user_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->whereNull('users.anonymized_at')->whereNull('users.suspended_at')->whereNotNull('users.email_verified_at')
            ->where('roles.grants_all', true)->whereNull('role_user.expires_at')
            ->when($this->db->transactionLevel() > 0, fn ($q) => $q->orderBy('users.id')->lockForUpdate(), fn ($q) => $q->limit(2))
            ->pluck('users.id')->map(fn ($id): int => (int) $id)->unique()->values()->all();

        return $owners === [(int) $user->id];
    }

    /** @throws ValidationException with the words that say what to do instead */
    public function stays(User $user, string $field = 'member'): void
    {
        if ($this->is($user)) {
            throw ValidationException::withMessages([$field => __('forumwright::access.last_owner')]);
        }
    }
}
