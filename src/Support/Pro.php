<?php

namespace Forumwright\Support;

use Forumwright\Settings\Settings;

/**
 * Whether this install has Forumwright Pro, and which features. FW_PRO=all licenses everything (the community site,
 * always). Otherwise a license key from forumwright.com: a JSON payload (site, features or "all", expiry) signed with
 * Forumwright's Ed25519 key, checked here against the public key. The site never asks us about its key; one that has to end
 * before its day (a refund) is named in the signed release file every site looks at once a day. Free installs show Pro features as badges with an
 * upgrade link, never as broken screens.
 */
final class Pro
{
    public const FEATURES = ['decisions', 'live_topics', 'push', 'paid_groups', 'paid_courses', 'certificates', 'resumes', 'image_editor', 'highlighting', 'reader_highlights', 'advanced_theming', 'post_by_email', 'search', 'networks', 'calls', 'page_builder'];

    /** @var array{features: list<string>, plan: string, expires: ?int, site: ?string, early: bool}|null|false */
    private array|null|false $license = false;

    public function __construct(private readonly Settings $settings, private ?bool $here = null) {}

    public function has(string $feature): bool
    {
        $l = $this->license();

        return $l !== null && (in_array('all', $l['features'], true) || in_array($feature, $l['features'], true));
    }

    /** Whether Pro's code is in this copy at all. It's in the zip and the Docker image, not in what Composer installs. */
    public function here(): bool
    {
        return $this->here ??= class_exists('ForumwrightPro\ProServiceProvider');
    }

    public function active(): bool
    {
        return $this->license() !== null;
    }

    /** @return array{features: list<string>, plan: string, expires: ?int, site: ?string, early: bool}|null */
    public function license(): ?array
    {
        if ($this->license !== false) {
            return $this->license;
        }
        if (! $this->here()) {
            return $this->license = null; // a key alone would say “on” with nothing there
        }
        if (config('forumwright.pro') === 'all') {
            return $this->license = ['features' => ['all'], 'plan' => 'everything', 'expires' => null, 'site' => null, 'early' => false];
        }

        $read = $this->read();

        return $this->license = $read !== null && ($read['expires'] === null || $read['expires'] >= now()->getTimestamp()) ? $read : null;
    }

    /** When this site's key ended, or null: none there, or it's still good. */
    public function ended(): ?int
    {
        $read = $this->here() && config('forumwright.pro') !== 'all' ? $this->read() : null;

        return $read !== null && $read['expires'] !== null && $read['expires'] < now()->getTimestamp() ? $read['expires'] : null;
    }

    /**
     * What the release file says about keys that end early. Only this site's is kept, for as long as the file names it: the look itself
     * may fail for days.
     *
     * @param  array<string, int>  $ends  fingerprint => the moment it ends
     */
    public function hear(array $ends): void
    {
        $key = (string) $this->settings->get('pro.license', '');
        $at = $ends[self::fingerprint($key)] ?? null;
        if ($at === $this->heard($key)) {
            return;
        }
        $at === null ? $this->settings->forget('pro.ends') : $this->settings->set('pro.ends', ['key' => self::fingerprint($key), 'at' => $at]);
        $this->license = false;
    }

    /** The earlier end the release file has named for this key, as far as this site has heard. */
    public function heard(string $key): ?int
    {
        $ends = $this->settings->get('pro.ends');

        return is_array($ends) && ($ends['key'] ?? '') === self::fingerprint($key) && is_int($ends['at'] ?? null) ? $ends['at'] : null;
    }

    /** What names a key without showing it, or '' when it isn't one. From its signature: that can't be written in two ways. */
    public static function fingerprint(string $key): string
    {
        $sig = self::b64(explode('.', trim($key))[1] ?? '');

        return $sig !== null && strlen($sig) === SODIUM_CRYPTO_SIGN_BYTES ? hash('sha256', $sig) : '';
    }

    /**
     * This site's key, also when its time is over.
     *
     * @return array{features: list<string>, plan: string, expires: ?int, site: ?string, early: bool}|null
     */
    private function read(): ?array
    {
        $key = (string) $this->settings->get('pro.license', '');
        $read = self::genuine($key, (string) config('forumwright.pro_public_key', ''), (string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $early = $this->heard($key);

        return $read !== null && $early !== null && ($read['expires'] === null || $early < $read['expires']) ? ['expires' => $early, 'early' => true] + $read : $read;
    }

    /** @return array{features: list<string>, plan: string, expires: ?int, site: ?string, early: bool}|null */
    public static function verify(string $key, string $publicKeyB64, string $host): ?array
    {
        $read = self::genuine($key, $publicKeyB64, $host);

        return $read !== null && ($read['expires'] === null || $read['expires'] >= now()->getTimestamp()) ? $read : null;
    }

    /**
     * Signed by us, for this site. Whether its time is over is another question.
     *
     * @return array{features: list<string>, plan: string, expires: ?int, site: ?string, early: bool}|null
     */
    private static function genuine(string $key, string $publicKeyB64, string $host): ?array
    {
        $parts = explode('.', trim($key));
        $pub = base64_decode($publicKeyB64, true);
        if (count($parts) !== 2 || $pub === false || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return null;
        }
        $payload = self::b64($parts[0]);
        $sig = self::b64($parts[1]);
        if ($payload === null || $sig === null || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($sig, $payload, $pub)) {
            return null;
        }
        $d = json_decode($payload, true);
        if (! is_array($d) || ! is_array($d['features'] ?? null)) {
            return null;
        }
        $site = is_string($d['site'] ?? null) ? strtolower($d['site']) : null;
        $expires = isset($d['expires']) ? (int) $d['expires'] : null;
        if ($site !== null && $site !== strtolower($host)) {
            return null;
        }

        return ['features' => array_values(array_map('strval', $d['features'])), 'plan' => (string) ($d['plan'] ?? 'pro'), 'expires' => $expires, 'site' => $site, 'early' => false];
    }

    private static function b64(string $s): ?string
    {
        $d = base64_decode(strtr($s, '-_', '+/'), true);

        return $d === false ? null : $d;
    }
}
