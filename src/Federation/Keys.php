<?php

namespace Forumwright\Federation;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Each actor's RSA key pair, made the first time it's needed. Making it happens under a row lock, so two first
 * requests at once can't make two different pairs (the actor would be broken for good). Private keys are stored
 * encrypted with the app key.
 */
final class Keys
{
    /** @var array<string, array{public: string, private: string}> */
    private array $memo = [];

    /** What others check signatures with. Not a secret: it's there also when the private one can't be read any more. */
    public function public(string $type, int $id): string
    {
        return $this->memo[$type.':'.$id]['public']
            ?? ((string) DB::table('fed_keys')->where('owner_type', $type)->where('owner_id', $id)->value('public_key') ?: $this->for($type, $id)['public']);
    }

    /**
     * @return array{public: string, private: string}
     *
     * @throws UnreadableKey
     */
    public function for(string $type, int $id): array
    {
        $k = $type.':'.$id;

        return $this->memo[$k] ??= $this->load($type, $id) ?? DB::transaction(function () use ($type, $id) {
            $existing = DB::table('fed_keys')->where('owner_type', $type)->where('owner_id', $id)->lockForUpdate()->first();
            if ($existing !== null && $existing->private_key !== '') {
                return $this->read($existing);
            }
            $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            if ($res === false || ! openssl_pkey_export($res, $private)) {
                throw new RuntimeException('Could not make a federation key pair.');
            }
            $public = (string) (openssl_pkey_get_details($res)['key'] ?? '');
            $pair = ['public_key' => $public, 'private_key' => Crypt::encryptString((string) $private), 'created_at' => now()];
            $existing !== null ? DB::table('fed_keys')->where('id', $existing->id)->where('private_key', '')->update($pair)
                : DB::table('fed_keys')->insertOrIgnore(['owner_type' => $type, 'owner_id' => $id] + $pair);

            return $this->load($type, $id) ?? throw new RuntimeException('The federation key pair was not saved.');
        });
    }

    /** Deletes signed with these keys were just queued: keep the key readable while servers may still check them. */
    public function keepFor(string $type, int $id): void
    {
        $this->public($type, $id);
        DB::table('fed_keys')->where('owner_type', $type)->where('owner_id', $id)->update(['needed_until' => now()->addDay()]);
    }

    public function needed(string $type, int $id): bool
    {
        return DB::table('fed_keys')->where('owner_type', $type)->where('owner_id', $id)->where('needed_until', '>', now())->exists();
    }

    /**
     * Empty the pairs that were saved with another APP_KEY: the next use makes a new one in the same row, and other servers
     * fetch it when a signature doesn't fit theirs. The row stays, because an account that's gone may still have Deletes
     * waiting (needed_until).
     */
    public function forgetUnreadable(): void
    {
        foreach (DB::table('fed_keys')->where('private_key', '!=', '')->select(['id', 'private_key'])->lazyById(500) as $row) {
            try {
                Crypt::decryptString((string) $row->private_key);
            } catch (DecryptException) {
                DB::table('fed_keys')->where('id', $row->id)->update(['public_key' => '', 'private_key' => '']);
            }
        }
        $this->memo = [];
    }

    /** Whether this site's APP_KEY reads what it saved. One pair answers for all, they were made with the same one: the site's own, or any while it has none yet. */
    public function readable(): bool
    {
        try {
            if ($this->load('site', 0) === null && ($any = DB::table('fed_keys')->where('private_key', '!=', '')->first()) !== null) {
                $this->read($any);
            }

            return true;
        } catch (UnreadableKey) {
            return false;
        }
    }

    /** @return array{public: string, private: string}|null */
    private function load(string $type, int $id): ?array
    {
        $row = DB::table('fed_keys')->where('owner_type', $type)->where('owner_id', $id)->first();

        return $row === null || $row->private_key === '' ? null : $this->read($row);
    }

    /** @return array{public: string, private: string} */
    private function read(object $row): array
    {
        try {
            return ['public' => (string) $row->public_key, 'private' => Crypt::decryptString((string) $row->private_key)];
        } catch (DecryptException $e) {
            throw new UnreadableKey('A fediverse key can’t be read: this site’s APP_KEY has changed since it was made.', previous: $e);
        }
    }
}
