<?php

namespace Forumwright\Members;

use Forumwright\Models\User;
use ZipArchive;

/** A member's download of everything they have here is being made: add files to the zip for what you keep about them. */
final class ExportingAccount
{
    public function __construct(public readonly User $user, public readonly ZipArchive $zip) {}
}
