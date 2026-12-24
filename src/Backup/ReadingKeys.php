<?php

namespace Forumwright\Backup;

/**
 * Can this site's APP_KEY still read what was saved with it? Whoever keeps a key of their own (Pro's push keys, an extension)
 * takes one look and sets $read to false when a DecryptException says no. Admin → Backups asks on every visit: no more than a row.
 */
final class ReadingKeys
{
    public bool $read = true;
}
