<?php

namespace Forumwright\Update;

use RuntimeException;

/** Asked for an update's last step while it's still running: wait for it, don't undo it. */
final class StillAtWork extends RuntimeException {}
