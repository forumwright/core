<?php

namespace Forumwright\Update;

use Forumwright\Support\Release;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Which Forumwright this is, and whether a newer one is out. Releases are trusted only when their Ed25519
 * signature checks out with the key below: a changed file, or one from anywhere else, is ignored.
 */
final class Updates
{
    public const PUBLIC_KEY = '4T6ATg7qFzTyhN5QlU5hA7KXonNOws3u9/eKnZneMrM=';

    public const CACHE = 'forumwright:update:latest';

    /** How this copy was installed: zip (the updater can update it), composer, docker (pull a new image), source (git). */
    public static function kind(): string
    {
        // Composer writes down where it got core from: a folder in our zip, our Docker image and a development copy, a package
        // elsewhere. Asked first: people also run a Composer site in a container of their own, keep it in git, or copy a VERSION along.
        static $from = null;
        $from ??= self::coreFrom();
        if ($from !== null && $from !== 'path') {
            return 'composer';
        }
        if (is_file('/.dockerenv') || getenv('FW_DOCKER')) {
            return 'docker';
        }
        if ($from === null) {
            return 'unknown';
        }

        return is_dir(base_path('.git')) || ! is_file(base_path('VERSION')) ? 'source' : 'zip';
    }

    /** @return string|null path, zip or git; null when that can't be read */
    public static function coreFrom(?string $file = null): ?string
    {
        $installed = json_decode((string) @file_get_contents($file ?? base_path('vendor/composer/installed.json')), true);
        foreach ((array) ($installed['packages'] ?? []) as $p) {
            if (($p['name'] ?? '') === 'forumwright/core') {
                return (string) ($p['dist']['type'] ?? $p['source']['type'] ?? 'path');
            }
        }

        return null;
    }

    public static function current(): string
    {
        if (($composer = Release::composer()) !== null) {
            return $composer;
        }
        $v = is_file(base_path('VERSION')) ? trim((string) file_get_contents(base_path('VERSION'))) : '';

        return $v !== '' ? $v : 'development';
    }

    /** What anybody may know: "alpha", or later the first number. The exact version tells which sites still miss a security update. */
    public static function roughly(): string
    {
        return preg_match('/^(\d+)\.[\d.]+(?:-([a-z]+))?/', self::current(), $m) ? ($m[2] ?? $m[1]) : 'development';
    }

    /**
     * The newest release, verified. Cached: pages only ever read the cache, the check runs daily and on demand.
     *
     * @return array{version: string, published_at: string, min_php: string, security: bool, notes: string, zip: array{url: string, sha256: string, size: int}}|null
     */
    public static function latest(bool $fresh = false): ?array
    {
        if (! $fresh) {
            $cached = Cache::get(self::CACHE);

            return is_array($cached) && isset($cached['version']) ? $cached : null;
        }
        try {
            $body = Http::timeout(10)->acceptJson()->get((string) config('forumwright.update_url'))->throw()->json();
            $release = self::verify(is_array($body) ? $body : []);
        } catch (Throwable $e) {
            report($e);
            $release = null;
        }
        Cache::put(self::CACHE, $release ?? ['none' => true], now()->addDay());

        return $release;
    }

    /**
     * @param  array<string, mixed>  $file
     * @return array{version: string, published_at: string, min_php: string, security: bool, notes: string, zip: array{url: string, sha256: string, size: int}}|null
     */
    public static function verify(array $file, ?string $publicKey = null): ?array
    {
        $payload = $file['payload'] ?? null;
        $signature = base64_decode((string) ($file['signature'] ?? ''), true);
        $key = base64_decode($publicKey ?? self::PUBLIC_KEY, true);
        if (! is_string($payload) || ! is_string($signature) || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! is_string($key)
            || ! sodium_crypto_sign_verify_detached($signature, $payload, $key)) {
            return null;
        }
        $r = json_decode($payload, true);
        if (! is_array($r) || ! is_string($r['version'] ?? null) || ! is_array($r['zip'] ?? null) || ! preg_match('/^[0-9a-f]{64}$/', (string) ($r['zip']['sha256'] ?? ''))
            || ! str_starts_with((string) ($r['zip']['url'] ?? ''), 'https://') && ! app()->environment('local', 'testing')) {
            return null;
        }

        return ['version' => $r['version'], 'published_at' => (string) ($r['published_at'] ?? ''), 'min_php' => (string) ($r['min_php'] ?? '8.3.0'),
            'security' => (bool) ($r['security'] ?? false), 'notes' => (string) ($r['notes'] ?? ''),
            'zip' => ['url' => (string) $r['zip']['url'], 'sha256' => (string) $r['zip']['sha256'], 'size' => (int) ($r['zip']['size'] ?? 0)]];
    }

    /**
     * A release newer than this copy, from the cache.
     *
     * @return array{version: string, published_at: string, min_php: string, security: bool, notes: string, zip: array{url: string, sha256: string, size: int}}|null
     */
    public static function available(): ?array
    {
        $latest = self::latest();

        return $latest !== null && version_compare($latest['version'], self::current(), '>') ? $latest : null;
    }
}
