<?php

namespace Forumwright\Helper;

use RuntimeException;

/** The AI company didn't answer as asked. The message is always our own words: theirs could repeat part of a post or a key. */
final class Trouble extends RuntimeException
{
    /** The key was refused. */
    public const KEY = 'key';

    /** The saved key can't be read here: this site's APP_KEY isn't the one it was saved with. */
    public const UNREADABLE = 'unreadable';

    /** No credit left there, or the owner's own limit there is reached. */
    public const CREDIT = 'credit';

    /** Too much at once, or overloaded. */
    public const BUSY = 'busy';

    /** Not reached: nothing was sent, nothing is charged. */
    public const DOWN = 'down';

    /** It broke off after we sent it: it may have been charged. */
    public const LOST = 'lost';

    /** They don't accept the request: something in this post, or a model that's gone. The same one isn't sent again. */
    public const REFUSED = 'refused';

    public function __construct(public readonly string $kind, string $message)
    {
        parent::__construct($message);
    }
}
