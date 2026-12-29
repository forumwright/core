<?php

namespace Forumwright\Support;

use Forumwright\Settings\Settings;

/**
 * Whether this install has Forumwright Pro, and which features. FW_PRO=all licenses everything (the community site,
 * always). Otherwise a license key from forumwright.com: a JSON payload (site, features or "all", expiry) signed with
 * Forumwright's Ed25519 key, checked here against the public key. Free installs show Pro features as badges with an
 * upgrade link, never as broken screens.
 */
final class Pro
{
    public const FEATURES = ['decisions', 'live_topics', 'push', 'paid_groups', 'paid_courses', 'certificates', 'resumes', 'image_editor', 'highlighting', 'reader_highlights', 'advanced_theming', 'post_by_email', 'search', 'networks', 'calls', 'page_builder'];

    /** @var array{features: list<string>, plan: string, expires: ?int, site: ?string}|null|false */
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

    /** @return array{features: list<string>, plan: string, expires: ?int, site: ?string}|null */
    public function license(): ?array
    {
        if ($this->license !== false) {
            return $this->license;
        }
        if (! $this->here()) {
            return $this->license = null; // a key alone would say “on” with nothing there
        }
        if (config('forumwright.pro') === 'all') {
            return $this->license = ['features' => ['all'], 'plan' => 'everything', 'expires' => null, 'site' => null];
        }

        return $this->license = self::verify((string) $this->settings->get('pro.license', ''), (string) config('forumwright.pro_public_key', ''), (string) parse_url((string) config('app.url'), PHP_URL_HOST));
    }

    /** @return array{features: list<string>, plan: string, expires: ?int, site: ?string}|null */
    public static function verify(string $key, string $publicKeyB64, string $host): ?array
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
        if (($site !== null && $site !== strtolower($host)) || ($expires !== null && $expires < time())) {
            return null;
        }

        return ['features' => array_values(array_map('strval', $d['features'])), 'plan' => (string) ($d['plan'] ?? 'pro'), 'expires' => $expires, 'site' => $site];
    }

    private static function b64(string $s): ?string
    {
        $d = base64_decode(strtr($s, '-_', '+/'), true);

        return $d === false ? null : $d;
    }
}
