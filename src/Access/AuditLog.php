<?php

namespace Forumwright\Access;

use Forumwright\Models\User;
use Illuminate\Database\ConnectionInterface;

final class AuditLog
{
    public function __construct(private readonly ConnectionInterface $db) {}

    /** @param array<string, mixed> $details */
    public function record(?User $actor, string $action, ?string $subjectType = null, ?int $subjectId = null, array $details = []): void
    {
        $this->db->table('audit_log')->insert([
            'actor_id' => $actor?->id, 'action' => $action, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
        ]);
    }
}
