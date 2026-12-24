<?php

namespace Forumwright\Access;

/** What a role says about one permission. "Not set" is the absence of a row. */
enum Effect: string
{
    case Allow = 'allow';
    case Never = 'never';   // site-wide only; nothing overrides it
    case Block = 'block';   // in one place only; an Allow there from any of the member's roles beats it
}
