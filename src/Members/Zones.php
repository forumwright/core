<?php

namespace Forumwright\Members;

use DateTimeInterface;
use DateTimeZone;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Support\Carbon;
use IntlDateFormatter;
use IntlException;
use IntlTimeZone;
use Locale;
use ValueError;

/**
 * Whose clock counts: the member's, else the site's, else UTC. Everything is saved in UTC; only what somebody reads, and
 * what happens "in the morning" or "on a day", goes through here.
 */
final class Zones
{
    public const SITE = 'site.time_zone';

    /** Where most people live, in countries with more than one zone: found first when someone types the country (time-zone.js). */
    private const MAIN = ['America/New_York', 'America/Chicago', 'America/Los_Angeles', 'America/Denver', 'America/Sao_Paulo', 'America/Toronto', 'America/Vancouver', 'Australia/Sydney', 'Australia/Melbourne',
        'Australia/Brisbane', 'Europe/Moscow', 'America/Mexico_City', 'Asia/Jakarta', 'America/Argentina/Buenos_Aires', 'America/Santiago', 'Asia/Shanghai', 'Africa/Kinshasa', 'Asia/Nicosia', 'Europe/Berlin',
        'America/Guayaquil', 'Europe/Madrid', 'Pacific/Pohnpei', 'America/Nuuk', 'Pacific/Tarawa', 'Asia/Almaty', 'Pacific/Majuro', 'Asia/Ulaanbaatar', 'Asia/Kuala_Lumpur', 'Pacific/Auckland', 'Pacific/Tahiti',
        'Pacific/Port_Moresby', 'Asia/Gaza', 'Europe/Lisbon', 'Europe/Kyiv', 'Asia/Tashkent'];

    /** @var array<string, int>|null the names this server's PHP knows */
    private static ?array $names = null;

    public function __construct(private readonly Settings $settings) {}

    /** The zone this reader's times are written in. Always one PHP knows. */
    public function of(?User $reader): string
    {
        return self::known($reader?->time_zone) ?? $this->site();
    }

    public function site(): string
    {
        $zone = $this->settings->get(self::SITE);

        return self::known(is_string($zone) ? $zone : null) ?? 'UTC';
    }

    /** This moment on the reader's clock: ->isoFormat('LT'), ->isToday(), ->toDateString() are theirs then. */
    public function local(DateTimeInterface $at, ?User $reader): Carbon
    {
        return Carbon::instance($at)->setTimezone($this->of($reader));
    }

    /**
     * The last second of a day where the site is, or on this reader's clock, in UTC: the one before the next day begins. In Cairo or Santiago the hour before
     * midnight is there twice in fall, and endOfDay() takes the first.
     */
    public function dayEnds(string $date, ?User $reader = null): Carbon
    {
        return Carbon::parse($date, $this->of($reader))->startOfDay()->addDay()->startOfDay()->subSecond()->utc();
    }

    /** For a view: a saved moment on the clock of whoever is looking. */
    public static function reader(DateTimeInterface|string|int|null $at): ?Carbon
    {
        $user = auth()->user();

        return $at === null ? null : app(self::class)->local(self::moment($at), $user instanceof User ? $user : null);
    }

    /** For the admin: on the site's clock, the same for everyone who runs it. */
    public static function atSite(DateTimeInterface|string|int|null $at): ?Carbon
    {
        return $at === null ? null : app(self::class)->local(self::moment($at), null);
    }

    private static function moment(DateTimeInterface|string|int $at): DateTimeInterface
    {
        return match (true) {
            is_int($at) => Carbon::createFromTimestamp($at, 'UTC'),
            is_string($at) => Carbon::parse($at, 'UTC'),
            default => $at,
        };
    }

    /**
     * The zone to save for what a browser says; null for what nobody knows, and for plain UTC: that's what a browser says that
     * hides where it is.
     */
    public static function fromBrowser(mixed $said): ?string
    {
        $zone = is_string($said) && str_contains($said, '/') && ! str_starts_with($said, 'Etc/') ? self::find($said) : null;

        return $zone === 'UTC' ? null : $zone;
    }

    /**
     * Any name for a zone as one PHP knows, or null. Chrome still says Asia/Calcutta, Outlook "Eastern Standard Time", and a small
     * host's PHP may know only the newest names or only older ones: intl says which are the same.
     */
    public static function find(string $name): ?string
    {
        if (self::known($name) !== null) {
            return $name;
        }
        if (preg_match('~^[A-Za-z][\w .()+/-]{1,63}$~D', $name) !== 1) {
            return null;
        }
        try {
            $windows = str_contains($name, '/') ? false : IntlTimeZone::getIDForWindowsID($name);
            foreach (array_filter([$name, $windows]) as $id) {
                if (self::known($id) !== null) {
                    return $id;
                }
                for ($i = 0, $n = (int) IntlTimeZone::countEquivalentIDs($id); $i < $n; $i++) {
                    if (($same = self::known((string) IntlTimeZone::getEquivalentID($id, $i))) !== null && self::sameClock($id, $same)) {
                        return $same;
                    }
                }
            }
        } catch (IntlException) {
            // Some servers have intl throw for a name nobody knows.
        }

        return null;
    }

    /** intl and PHP have lists of their own age: to an older intl, Kashgar in China and a station in Antarctica are still the same. */
    private static function sameClock(string $old, string $new): bool
    {
        if (! str_contains($old, '/')) {
            return true; // PHP reads CET as an abbreviation, without summer time
        }
        try {
            $was = new DateTimeZone($old);
        } catch (\Exception) {
            return true; // PHP doesn't know the old name: then intl's word counts
        }
        foreach (['now', '+6 months'] as $at) {
            $at = new \DateTimeImmutable($at);
            if ($was->getOffset($at) !== (new DateTimeZone($new))->getOffset($at)) {
                return false;
            }
        }

        return true;
    }

    /** The name itself when this server's PHP knows it: a site can move to one that knows fewer. */
    public static function known(?string $zone): ?string
    {
        return $zone !== null && isset(self::index()[$zone]) ? $zone : null;
    }

    /** "New York", in the reader's language: "Nova York". */
    public static function city(string $zone): string
    {
        $plain = str_replace('_', ' ', substr((string) strrchr('/'.$zone, '/'), 1));
        if ($zone === 'UTC') {
            return $plain;
        }
        try {
            // VVV: the city a zone is known by.
            return (new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'VVV'))->format(0) ?: $plain;
        } catch (IntlException|ValueError) {
            return $plain;
        }
    }

    /**
     * All of them for a list, by city, with the country in the reader's language.
     *
     * @return list<array{id: string, city: string, country: string, away: int, main: int|null}> away: minutes from UTC right now; main: its place in MAIN, from 1
     */
    public static function all(): array
    {
        $now = new \DateTimeImmutable('now');
        $main = array_flip(self::MAIN);
        $list = [];
        foreach (self::names() as $zone) {
            $list[] = ['id' => $zone, 'city' => self::city($zone), 'country' => self::country($zone), 'away' => intdiv((new DateTimeZone($zone))->getOffset($now), 60), 'main' => isset($main[$zone]) ? $main[$zone] + 1 : null];
        }
        usort($list, fn (array $a, array $b) => [$a['city'], $a['id']] <=> [$b['city'], $b['id']]);

        return $list;
    }

    private static function country(string $zone): string
    {
        try {
            $code = (string) IntlTimeZone::getRegion($zone);
        } catch (IntlException) {
            return '';
        }

        return preg_match('/^[A-Z]{2}$/D', $code) === 1 ? (string) Locale::getDisplayRegion('-'.$code, app()->getLocale()) : '';
    }

    /** @return list<string> every name this server's PHP knows */
    public static function names(): array
    {
        return array_keys(self::index());
    }

    /** @return array<string, int> */
    private static function index(): array
    {
        return self::$names ??= array_flip(DateTimeZone::listIdentifiers());
    }
}
