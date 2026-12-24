<?php

namespace Forumwright\Mail\Inbound;

use RuntimeException;

/** Why we couldn't look for mail, in words for the admin. Never holds a password. */
final class CannotCollect extends RuntimeException {}
