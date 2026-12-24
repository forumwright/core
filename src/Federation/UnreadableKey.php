<?php

namespace Forumwright\Federation;

use RuntimeException;

/** A private key was saved with another APP_KEY (a move or a restore without the old one): nothing can be signed with it. */
final class UnreadableKey extends RuntimeException {}
