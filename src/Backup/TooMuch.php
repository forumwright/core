<?php

namespace Forumwright\Backup;

use RuntimeException;

/** Too many rows differ to put them back one by one. */
final class TooMuch extends RuntimeException {}
