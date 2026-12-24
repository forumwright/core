<?php

namespace Forumwright\Mail\Inbound;

/** Takes mail that isn't an answer to one of our emails. Forumwright Pro starts discussions with it. */
interface TakesMail
{
    /** @return string|null what became of it (posted, held, refused), or null when it isn't for this one */
    public function take(Arrived $mail): ?string;
}
