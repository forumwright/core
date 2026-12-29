<?php

namespace Forumwright\Mail;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\SiteAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Str;

/**
 * The daily or weekly digest: what's new in a member's notifications, as plain lines that link to the place.
 * Every digest has one-click unsubscribe. When it's only one thing, the email is about that.
 */
final class NotificationDigest extends Mailable implements AboutTheCommunity
{
    use Queueable;

    /**
     * @param  list<array{text: string, url: string, html?: string, by?: ?User, when?: string, line?: array{subject: string, heading: string, more: list<string>, button: string, wide: ?string, picture: ?string}}>  $lines  line: an extension's
     * @param  bool  $soon  sent right away to somebody who gets the others once a day or a week
     * @param  list<array{int, string}>  $counts  how many of what, together as many as $total
     */
    public function __construct(public readonly User $recipient, public readonly array $lines, public readonly int $total, public readonly bool $soon = false, public readonly array $counts = []) {}

    public function envelope(): Envelope
    {
        $site = (string) app(Settings::class)->get('site.name', config('app.name'));

        // One thing, sent right away: the subject is the thing itself ("Aiko replied to …").
        $subject = $this->total === 1 && count($this->lines) === 1 ? self::short($this->lines[0])
            : trans_choice('forumwright::notifications.digest_subject', $this->total, ['count' => $this->total, 'site' => $site]);

        return new Envelope(subject: $subject);
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'List-Unsubscribe' => '<'.self::unsubscribeUrl($this->recipient).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            Delivery::HEADER => $this->soon || $this->recipient->notify_digest === 'instant' ? 'replies' : 'digest',
        ]);
    }

    public function content(): Content
    {
        $only = $this->total === 1 && count($this->lines) === 1 ? $this->lines[0] : null;
        $frame = Frame::people()->preview(implode(' ', array_map(fn (array $l): string => rtrim(self::short($l), '.').'.', array_slice($this->lines, $only === null ? 0 : 1, 3))));
        if (($line = $only['line'] ?? null) !== null) { // of an extension: its own words, and its picture
            $frame->heading($line['heading'])->preview(implode(' ', $line['more']))->picture($line['wide'], $line['picture']);
            array_map($frame->text(...), $line['more']);
            $frame->button($line['button'], $only['url']);
        } elseif ($only !== null) {
            $by = $only['by'] ?? null;
            if ($by !== null) {
                $frame->who($by, $by->display_name, $only['when'] ?? '');
            }
            // Their name stands above it already: "Replied to …" is enough there.
            $what = $by !== null && str_starts_with($only['text'], $by->display_name.' ') ? Str::ucfirst(Str::after($only['text'], $by->display_name.' ')) : $only['text'];
            $frame->heading($what)->button((string) __('forumwright::mail.open_it'), $only['url']);
        } else {
            $frame->heading((string) trans_choice('forumwright::mail.new_things', $this->total, ['count' => number_format($this->total)]))
                ->counts(count($this->counts) > 1 ? $this->counts : [])
                ->rows(array_map(fn (array $l): array => ['text' => self::short($l), 'html' => isset($l['line']) ? e(self::short($l)) : ($l['html'] ?? e($l['text'])), 'url' => $l['url'], 'when' => $l['when'] ?? '',
                    'face' => ($l['by'] ?? null) === null ? null : app(Faces::class)->of($l['by'], $l['by']->display_name)], $this->lines))
                ->button((string) ($this->total > count($this->lines) ? __('forumwright::mail.see_all', ['count' => number_format($this->total)]) : __('forumwright::notifications.digest_open')), route('forumwright.notifications'));
        }

        $how = $this->recipient->notify_digest;

        return $frame->why($this->soon ? (string) __('forumwright::notifications.soon_why', ['how' => mb_strtolower((string) __('forumwright::notifications.digest_'.$how))]) : (string) __('forumwright::mail.why_'.(in_array($how, ['daily', 'weekly'], true) ? $how : 'instant')))
            ->link((string) __('forumwright::mail.change'), route('forumwright.settings.notifications'))
            ->link((string) __('forumwright::mail.stop_all'), self::unsubscribeUrl($this->recipient))->content();
    }

    /** @param array{text: string, url: string, line?: array{subject: string, ...}} $line */
    private static function short(array $line): string
    {
        return $line['line']['subject'] ?? $line['text'];
    }

    /** Signed, never expires; only turns the digest off. */
    public static function unsubscribeUrl(User $user): string
    {
        return SiteAddress::signed('forumwright.notifications.stop', ['user' => $user->id]);
    }
}
