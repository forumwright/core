<?php

namespace Forumwright\Models\Concerns;

/**
 * A post or reply and other networks.
 *
 * @property string|null $via the network it came from (Networks::ALL); null: written here
 * @property string|null $kept_from the networks its author kept it from: ",discord,bluesky,"
 */
trait FromElsewhere
{
    public function keptFrom(string $network): bool
    {
        return str_contains((string) $this->kept_from, ','.$network.',');
    }

    /** Its author changed it where they wrote it, on the other network. */
    public function editedThere(): bool
    {
        return $this->via !== null && $this->edited_at !== null && $this->edited_by === $this->user_id;
    }
}
