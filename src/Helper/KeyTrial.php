<?php

namespace Forumwright\Helper;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Trying a key the owner typed: the queue makes the call, never the page, and the key is saved only when it works. Until
 * then it waits encrypted in the cache, for a quarter of an hour at most. No key given: the saved one is tried.
 */
final class KeyTrial
{
    private const AT = 'fw:helper:key-trial';

    public function __construct(private readonly Setup $setup, private readonly Client $client) {}

    public function start(string $company, #[\SensitiveParameter] ?string $key): void
    {
        Cache::put(self::AT, ['id' => Str::random(20), 'is' => 'trying', 'at' => now()->getTimestamp(), 'company' => $company, 'key' => $key === null ? null : Crypt::encryptString($key)], 900);
        TryKey::dispatch();
    }

    /** @return array{is: string, at: int, company: string, why: string|null, new: bool}|null trying, works or failed; never the key itself */
    public function now(): ?array
    {
        $t = Cache::get(self::AT);

        return is_array($t) ? ['is' => (string) $t['is'], 'at' => (int) $t['at'], 'company' => (string) $t['company'], 'why' => $t['why'] ?? null, 'new' => (bool) ($t['new'] ?? $t['key'] !== null)] : null;
    }

    public function forget(): void
    {
        Cache::forget(self::AT);
    }

    /** In the queue. A trial that was called off or replaced while the company was answering changes nothing anymore. */
    public function run(): void
    {
        $t = Cache::get(self::AT);
        if (! is_array($t) || $t['is'] !== 'trying') {
            return;
        }
        $still = fn (): bool => (Cache::get(self::AT)['id'] ?? null) === $t['id'];
        $why = null;
        try {
            $key = $t['key'] === null ? $this->setup->key() : Crypt::decryptString($t['key']);
            $this->client->test($t['company'], $key);
            if (! $still()) {
                return;
            }
            if ($t['key'] !== null) {
                $this->setup->again()->saveKey($key);
                $this->setup->save(['company' => $t['company']] + (Companies::knows($t['company'], $this->setup->model()) ? [] : ['model' => Companies::ALL[$t['company']]['pick']]));
            }
            $this->client->fine();
        } catch (Stopped) {
            $why = 'limit';
        } catch (Trouble $e) {
            $why = $e->kind;
        } catch (Throwable $e) {
            $why = 'broke';
            // Only what kind and where: its message or its trace could hold the key.
            report(new RuntimeException('Trying the AI helper’s key broke off: '.$e::class.' at '.basename($e->getFile()).':'.$e->getLine()));
        }
        if ($still()) {
            Cache::put(self::AT, ['id' => $t['id'], 'is' => $why === null ? 'works' : 'failed', 'at' => now()->getTimestamp(), 'company' => $t['company'], 'why' => $why, 'new' => $t['key'] !== null, 'key' => null], 900);
        }
    }
}
