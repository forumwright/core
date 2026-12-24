<?php

namespace Forumwright\Helper;

use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** What the owner set for the AI helper (Admin → AI helper). Read from the settings, which every page already has. */
final class Setup
{
    public const KEY = 'helper.setup';

    public const PAUSED = 'helper.paused';

    private const ACCOUNT_TOLD = 'helper.account_told';

    public const APPROVE = 'approve';

    public const POST = 'post';

    /** A new install answers nowhere, and staff approve first. */
    private const DEFAULTS = [
        'on' => false, 'name' => 'Helper', 'user' => null, 'mode' => self::APPROVE, 'wait' => 1, 'who' => 'staff',
        'places' => [], 'discussions' => false, 'outside' => false,
        'company' => 'anthropic', 'key' => '', 'key_at' => null, 'model' => 'claude-sonnet-5-6',
        'limit' => 0, 'member_day' => 10, 'hour' => 60, 'thread' => self::THREAD, 'voice' => null,
    ];

    /** Most posts of its own in one discussion. The owner can go lower, never higher. */
    public const THREAD = 4;

    public function __construct(private readonly Settings $settings) {}

    public function get(string $what): mixed
    {
        $saved = $this->settings->get(self::KEY);

        return (is_array($saved) ? $saved : [])[$what] ?? self::DEFAULTS[$what];
    }

    /** @param array<string, mixed> $changes */
    public function save(array $changes): void
    {
        $saved = $this->settings->get(self::KEY);
        $this->settings->set(self::KEY, array_intersect_key($changes, self::DEFAULTS) + (is_array($saved) ? $saved : []));
    }

    /** Read the settings again: a call to the AI takes a while, and the owner may have changed something. */
    public function again(): self
    {
        $this->settings->flush();

        return $this;
    }

    /**
     * Switched on, with everything it needs: an account, a key and a limit. Whether that account may still post is for
     * Account::trouble(): this one is asked on every new post of a site, and costs nothing.
     *
     * @phpstan-impure
     */
    public function on(): bool
    {
        return $this->get('on') === true && $this->userId() !== null && $this->hasKey() && $this->limit() > 0 && Companies::knows($this->company(), $this->model());
    }

    public function answersIn(?int $tag): bool
    {
        return $tag !== null && in_array($tag, $this->places(), true);
    }

    /** @return list<int> tags */
    public function places(): array
    {
        return array_values(array_map(intval(...), (array) $this->get('places')));
    }

    public function name(): string
    {
        return (string) $this->get('name');
    }

    public function userId(): ?int
    {
        $id = $this->get('user');

        return is_numeric($id) ? (int) $id : null;
    }

    public function is(User|int|null $user): bool
    {
        $id = $user instanceof User ? $user->id : $user;

        return $id !== null && $id === $this->userId();
    }

    public function company(): string
    {
        return (string) $this->get('company');
    }

    public function model(): string
    {
        return (string) $this->get('model');
    }

    /** Most per month, in millionths of a dollar. */
    public function limit(): int
    {
        return max(0, (int) $this->get('limit'));
    }

    public function number(string $what): int
    {
        return max(0, (int) $this->get($what));
    }

    /** Most posts of its own in one discussion. */
    public function thread(): int
    {
        return min(self::THREAD, max(1, $this->number('thread')));
    }

    public function hasKey(): bool
    {
        return (string) $this->get('key') !== '';
    }

    public function saveKey(#[\SensitiveParameter] string $key): void
    {
        $this->save($key === '' ? ['key' => '', 'key_at' => null] : ['key' => Crypt::encryptString($key), 'key_at' => now()->toIso8601String()]);
    }

    /** Only for the call itself: never shown, logged or put in a message. */
    public function key(): string
    {
        try {
            return $this->hasKey() ? Crypt::decryptString((string) $this->get('key')) : '';
        } catch (DecryptException) {
            throw new Trouble(Trouble::UNREADABLE, 'The saved key can’t be read: this site’s APP_KEY has changed since. Enter it again.');
        }
    }

    /** True the first time something is wrong with its account, and again only after it was fine in between. */
    public function accountNews(bool $wrong): bool
    {
        if ($wrong === ($this->settings->get(self::ACCOUNT_TOLD) !== null)) {
            return false;
        }
        $wrong ? $this->settings->set(self::ACCOUNT_TOLD, true) : $this->settings->forget(self::ACCOUNT_TOLD);

        return $wrong;
    }

    // --- paused after errors ----------------------------------------------------------------------------------

    /** @return array{why: string, until: int|null, at: int}|null */
    public function paused(): ?array
    {
        $p = $this->settings->get(self::PAUSED);

        return is_array($p) && isset($p['why'], $p['at']) && (($p['until'] ?? null) === null || $p['until'] > now()->getTimestamp()) ? ['why' => (string) $p['why'], 'until' => $p['until'] ?? null, 'at' => (int) $p['at']] : null;
    }

    /** @param int|null $seconds null: until the owner's test works */
    public function pause(string $why, ?int $seconds): void
    {
        $this->settings->set(self::PAUSED, ['why' => $why, 'until' => $seconds === null ? null : now()->getTimestamp() + $seconds, 'at' => now()->getTimestamp()]);
    }

    public function resume(): void
    {
        if ($this->settings->get(self::PAUSED) !== null) {
            $this->settings->forget(self::PAUSED);
        }
    }
}
