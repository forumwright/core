<?php

namespace Forumwright\Access;

use Forumwright\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who did what: one line per staff action. Beside what it was done to, a line keeps whom it's about (so erasing that
 * member finds it, also when their post is long gone) and its area (what the page can be narrowed to).
 */
final class AuditLog
{
    /** The first word of an action => its area. Anything else (an extension's) is "other". */
    public const AREAS = [
        'members' => ['member', 'user', 'password', 'outsider'],
        'roles' => ['role'],
        'posts' => ['content', 'post', 'discussion', 'mod', 'report', 'message'],
        'places' => ['tag', 'group', 'course'],
        'kb' => ['kb'],
        'money' => ['payments', 'purchase', 'product', 'code'],
        'settings' => ['mail', 'backup', 'import', 'search', 'helper', 'extension', 'page', 'menu', 'embeds', 'calls', 'door', 'joining', 'passkeys', 'site'],
    ];

    public const OTHER = 'other';

    /** Where staff write in their own words. mod.*'s "reason" is one of a fixed list. */
    private const WORDS = ['note', 'why', 'resolution', 'reason'];

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * An extension starts its actions with a word of its own ("acme_polls.poll_closed"), never with one from AREAS: "mod."
     * would keep its "reason". It names its own kinds of subject the same way ("acme_poll"): "post", "group" and the other
     * words below are looked up in core's tables. When a member is erased, only the top level of $details is looked
     * through for what staff wrote (WORDS), so nothing like that goes deeper.
     *
     * @param  array<string, mixed>  $details  never a secret, a key or someone's address
     * @param  int|null  $about  the member it's about; found from the subject when left out, so pass it when that's gone
     */
    public function record(?User $actor, string $action, ?string $subjectType = null, ?int $subjectId = null, array $details = [], ?int $about = null): void
    {
        $this->db->table('audit_log')->insert([
            'actor_id' => $actor?->id, 'action' => $action, 'area' => self::area($action), 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'about_id' => $about ?? $this->about($subjectType, $subjectId, $details),
            'details' => self::encode($details),
            'created_at' => now(),
        ]);
    }

    public static function area(string $action): string
    {
        $first = Str::before($action, '.');
        foreach (self::AREAS as $area => $words) {
            if (in_array($first, $words, true)) {
                return $area;
            }
        }

        return self::OTHER;
    }

    /**
     * What was decided, without what staff wrote about it in their own words.
     *
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    public static function withoutWords(string $action, array $details): array
    {
        return array_diff_key($details, array_flip(str_starts_with($action, 'mod.') ? array_diff(self::WORDS, ['reason']) : self::WORDS));
    }

    /** Takes them out of these lines. Lines that end up the same are written together. */
    public static function forgetWords(Builder $lines): void
    {
        $new = [];
        foreach ($lines->whereNotNull('details')->get(['id', 'action', 'details']) as $l) {
            $old = (array) json_decode((string) $l->details, true);
            $left = self::withoutWords((string) $l->action, $old);
            if ($left !== $old) {
                $new[(string) self::encode($left)][] = $l->id;
            }
        }
        foreach ($new as $details => $ids) {
            DB::table('audit_log')->whereIn('id', $ids)->update(['details' => $details === '' ? null : $details]);
        }
    }

    /** @param array<string, mixed> $details */
    public static function encode(array $details): ?string
    {
        return $details === [] ? null : (string) json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param array<string, mixed> $details */
    private function about(?string $type, ?int $id, array $details): ?int
    {
        [$table, $column, $row] = match ($type) {
            'user', 'member', 'profile' => [null, null, $id],
            'post' => isset($details['reply']) ? ['replies', 'user_id', $details['reply']] : ['posts', 'user_id', $id],
            'reply' => ['replies', 'user_id', $id],
            'message' => ['messages', 'user_id', $id],
            'invite' => ['group_invites', 'invited_by', $id],
            'report' => ['reports', 'subject_user_id', $id],
            'course' => [null, null, $details['user'] ?? null],
            'group' => [null, null, $details['member'] ?? null],
            default => [null, null, null],
        };
        $who = $table === null || $row === null ? $row : $this->db->table($table)->where('id', $row)->value($column);

        return $who === null ? null : (int) $who;
    }
}
