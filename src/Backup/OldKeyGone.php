<?php

namespace Forumwright\Backup;

/**
 * The owner says the old APP_KEY isn't coming back. Whoever made a key of their own and saved it with that one forgets it
 * now, so a new one is made: only when it fails with a DecryptException. All of it happens in one transaction: any other
 * error undoes everything.
 */
final class OldKeyGone {}
