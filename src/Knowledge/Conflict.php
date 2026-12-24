<?php

namespace Forumwright\Knowledge;

use RuntimeException;

/** Someone else saved this article since it was opened: nothing was written. */
final class Conflict extends RuntimeException {}
