<?php

namespace Forumwright\Settings;

use Forumwright\Errors\Face;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;

/**
 * Site settings: one row per key, JSON values, read in ONE query per request and held in memory.
 * Defaults come from core and from extensions (Extend\Settings). Before the install has migrated, the
 * table is missing; reads then return defaults instead of throwing, so the installer and safe mode work.
 */
final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $values = null;

    /** @var array<string, mixed> */
    private array $defaults = [];

    public function __construct(private readonly ConnectionInterface $db) {}

    public function default(string $key, mixed $value): void
    {
        $this->defaults[$key] = $value;
    }

    public function get(string $key, mixed $fallback = null): mixed
    {
        $values = $this->load();

        return array_key_exists($key, $values) ? $values[$key] : ($this->defaults[$key] ?? $fallback);
    }

    public function set(string $key, mixed $value): void
    {
        $this->db->table('settings')->upsert(
            [['key' => $key, 'value' => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]],
            ['key'],
            ['value'],
        );
        $this->values = $this->values === null ? null : [$key => $value] + $this->values;
        if (in_array($key, Face::KEYS, true)) {
            Face::keep($this);
        }
    }

    public function forget(string $key): void
    {
        $this->db->table('settings')->where('key', $key)->delete();
        if ($this->values !== null) {
            unset($this->values[$key]);
        }
    }

    /** @return list<string> the keys that were set and begin with this, like "hello." */
    public function under(string $start): array
    {
        return array_values(array_filter($this->db->table('settings')->pluck('key')->map(strval(...))->all(), fn (string $key): bool => str_starts_with($key, $start)));
    }

    /** Whether they could be read at all. With the database away, get() answers with defaults. */
    public function wereRead(): bool
    {
        $this->load();

        return $this->values !== null;
    }

    /** Drop the in-memory copy (tests, long-running workers between jobs). */
    public function flush(): void
    {
        $this->values = null;
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }
        try {
            $rows = $this->db->table('settings')->pluck('value', 'key');
        } catch (QueryException) {
            // Not installed yet (no table), or the database is away: defaults only, and try again.
            return [];
        }
        $values = [];
        foreach ($rows as $key => $json) {
            $values[(string) $key] = json_decode((string) $json, true);
        }

        return $this->values = $values;
    }
}
