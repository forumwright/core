<?php

namespace Forumwright\Models;

use Forumwright\Members\Connections;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What two connected members are to each other (Friend, Colleague, Manager), or, for a "member" label, what one
 * member is on the site (a department). "ask": a member asks and the other accepts; "admin": admins set it between
 * two members; "member": admins set it on one member.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property string $plural
 * @property string|null $reverse_name
 * @property string $color
 * @property string $icon
 * @property string $kind
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ConnectionLabel extends Model
{
    public const KINDS = ['ask', 'admin', 'member'];

    /** The icons a label can have (each drawn in partials/connection-icon). */
    public const ICONS = ['heart', 'briefcase', 'star', 'users', 'building', 'shield', 'cap', 'handshake'];

    protected $fillable = ['key', 'name', 'plural', 'reverse_name', 'color', 'icon', 'kind', 'position'];

    /** @var array<string, mixed> */
    protected $attributes = ['color' => '#2b59c3', 'icon' => 'heart', 'kind' => 'ask', 'position' => 0];

    protected static function booted(): void
    {
        $flush = fn () => app(Connections::class)->flush();
        static::saved($flush);
        static::deleted($flush);
    }

    /** What the other person is called, seen from someone in the pair: Manager from one side, Direct report from the other. */
    public function nameFor(?int $subjectId, int $personId): string
    {
        return $this->reverse_name !== null && $this->reverse_name !== '' && $subjectId !== null && $subjectId !== $personId ? $this->reverse_name : $this->name;
    }

    public function isPair(): bool
    {
        return $this->kind !== 'member';
    }
}
