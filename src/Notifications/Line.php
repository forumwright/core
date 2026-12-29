<?php

namespace Forumwright\Notifications;

/** What one notification of an extension says. All of it is plain text: HTML is shown as it's written. */
final class Line
{
    /**
     * @param  string  $text  up to 500 characters. May have what somebody wrote in it
     * @param  string  $url  where it leads
     * @param  string|null  $subject  the short version, for an email's subject and a push. Never with other people's words in it, beyond names
     * @param  string|list<string>|null  $bold  parts of the text, each where it first appears
     * @param  string|null  $picture  from this site, instead of the icon. An email shows PNG and JPEG
     * @param  string|null  $wide  across an email that has no other news: PNG or JPEG, 1140 pixels wide
     * @param  string|null  $heading  of such an email. Without it, the subject
     * @param  list<string>  $more  one or two paragraphs below the heading
     * @param  string|null  $button  up to 40 characters. Without it, "Open"
     */
    public function __construct(public readonly string $text, public readonly string $url, public readonly ?string $subject = null, public readonly string|array|null $bold = null,
        public readonly ?string $picture = null, public readonly ?string $wide = null, public readonly ?string $heading = null, public readonly array $more = [], public readonly ?string $button = null) {}
}
