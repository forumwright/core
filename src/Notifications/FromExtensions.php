<?php

namespace Forumwright\Notifications;

use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Forumwright\Support\SiteAddress;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * Asks extensions for the words of their notifications (Lines), once per kind, and makes them safe to show: plain text on
 * one line, cut, links that open something, pictures from this site.
 */
final class FromExtensions
{
    private const TEXT = 500;

    private const SHORT = 120;

    private const BUTTON = 40;

    private const PARAGRAPHS = 2;

    public function __construct(private readonly Kinds $kinds, private readonly Container $app, private readonly LoggerInterface $log) {}

    /**
     * What an extension leaves out counts as read. When it fails, its rows are left out and nothing is changed.
     *
     * @param  Collection<int, MemberNotification>  $rows  of extensions
     * @param  array<int, array{by: ?User, names: string}>  $who  by the row's id
     * @return array<int, array{text: string, html: string, url: string, line: array{subject: string, heading: string, more: list<string>, button: string, wide: ?string, picture: ?string}, look: array{color: string, icon: string, picture: ?string}}> by the row's id
     */
    public function say(User $reader, Collection $rows, array $who): array
    {
        $out = $gone = [];
        foreach ($rows->groupBy('kind') as $name => $some) {
            if (($kind = $this->kinds->get((string) $name)) === null) {
                continue; // the extension is off
            }
            try {
                $told = $some->toBase()->map(fn (MemberNotification $n): Told => new Told($n->id, (string) $n->detail, $who[$n->id]['by'], $who[$n->id]['names'], $n->count))->values();
                /** @var Lines $lines */
                $lines = $this->app->make($kind['lines']);
                $said = $missing = [];
                $given = $lines->lines($told, $reader);
                foreach ($told as $t) {
                    $line = $given[$t->id] ?? null;
                    if ($line === null) {
                        $missing[] = $t->id;
                    } elseif ($line instanceof Line) {
                        $said[$t->id] = self::clean($line, $kind);
                    } else {
                        throw new UnexpectedValueException('lines() gives a '.Line::class.' for each, and this was '.get_debug_type($line).'.');
                    }
                }
                $out += $said;
                array_push($gone, ...$missing);
                $some->each(fn (MemberNotification $n) => in_array($n->id, $missing, true) && $n->read_at === null ? $n->read_at = now() : null); // as in the database below
            } catch (Throwable $e) {
                $this->log->error("The words of {$kind['owner']}'s notifications failed: ".$e->getMessage(), ['exception' => $e]);
            }
        }
        OwnList::nothingBehind($gone);

        return $out;
    }

    /**
     * @param  array{color: string, icon: string, ...}  $kind
     * @return array{text: string, html: string, url: string, line: array{subject: string, heading: string, more: list<string>, button: string, wide: ?string, picture: ?string}, look: array{color: string, icon: string, picture: ?string}}
     */
    private static function clean(Line $line, array $kind): array
    {
        $text = self::plain($line->text, self::TEXT);
        $subject = self::plain($line->subject ?? '', self::SHORT) ?: self::plain($text, self::SHORT);
        $picture = self::ours($line->picture);
        $more = array_values(array_filter(array_map(fn (string $p): string => self::plain($p, self::TEXT), $line->more), fn (string $p): bool => $p !== ''));

        return [
            'text' => $text, 'html' => self::bold($text, (array) $line->bold), 'url' => self::link($line->url),
            'line' => ['subject' => $subject, 'heading' => self::plain($line->heading ?? '', self::SHORT) ?: $subject, 'more' => array_slice($more, 0, self::PARAGRAPHS),
                'button' => self::plain($line->button ?? '', self::BUTTON) ?: (string) __('forumwright::notifications.open_one'), 'wide' => self::mailable(self::ours($line->wide)), 'picture' => self::mailable($picture)],
            'look' => ['color' => $kind['color'], 'icon' => $kind['icon'], 'picture' => $picture],
        ];
    }

    /** One line without anything that isn't a character: a line break in what somebody wrote could look like a second line of ours. */
    private static function plain(string $text, int $most): string
    {
        $text = trim((string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\s]+/u', ' ', mb_scrub($text, 'UTF-8')));

        return mb_strlen($text) > $most ? rtrim(mb_substr($text, 0, $most - 1)).'…' : $text;
    }

    /**
     * Each of these where it first appears, and never one inside another.
     *
     * @param  array<array-key, mixed>  $parts
     */
    private static function bold(string $text, array $parts): string
    {
        $at = [];
        foreach ($parts as $part) {
            $part = is_string($part) ? self::plain($part, self::TEXT) : '';
            $from = $part === '' ? false : strpos($text, $part);
            if ($from !== false) {
                $at[$from] = max($at[$from] ?? 0, strlen($part));
            }
        }
        ksort($at);
        $html = '';
        $done = 0;
        foreach ($at as $from => $length) {
            if ($from >= $done) {
                $html .= e(substr($text, $done, $from - $done)).'<b>'.e(substr($text, $from, $length)).'</b>';
                $done = $from + $length;
            }
        }

        return $html.e(substr($text, $done));
    }

    /** An address a browser opens. Anything else (javascript:) leads to the list. */
    private static function link(string $url): string
    {
        $url = trim($url);
        if (preg_match('~^(https?://|/(?![/\\\\]))~i', $url) !== 1 || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return route('forumwright.notifications');
        }

        // In an email these would end the link early.
        return strtr(str_starts_with($url, '/') ? url($url) : $url, ['(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E', '"' => '%22', '\\' => '%5C']);
    }

    /** Pictures come from this site or from where it keeps its files: another place would learn who reads what, and when. */
    private static function ours(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x20\x7f<>"\'()\\\\]/', $url) === 1) {
            return null;
        }
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return url($url);
        }
        $files = rtrim(Storage::disk('public')->url(''), '/').'/';

        return preg_match('~^https?://~i', $url) === 1 && (SiteAddress::isOwn($url) || str_starts_with($url, url('/').'/') || (preg_match('~^https?://~i', $files) === 1 && str_starts_with($url, $files))) ? $url : null;
    }

    /** Mail programs don't show SVG, and some don't show WebP. */
    private static function mailable(?string $url): ?string
    {
        return $url !== null && preg_match('~\.(png|jpe?g)$~i', (string) parse_url($url, PHP_URL_PATH)) === 1 ? $url : null;
    }
}
