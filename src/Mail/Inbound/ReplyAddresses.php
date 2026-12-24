<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;

/**
 * reply+k3f9…@forum.example: an address for one member and one discussion, good for a month. Whoever holds it can answer as
 * that member at most in that discussion, and only from the member's own mailbox, so it's kept as a hash like a password.
 */
final class ReplyAddresses
{
    public const DAYS = 30;

    private const ABC = 'abcdefghijklmnopqrstuvwxyz234567';

    public function __construct(private readonly Connection $db, private readonly MailIn $setup) {}

    /** The mailbox replies go to, or '' while replying by email is off. */
    public function base(): string
    {
        $in = $this->setup->current();

        return $in['reply'] && $in['source'] !== '' ? $in['address'] : '';
    }

    public function for(User $user, int $postId, ?int $replyId = null): ?string
    {
        $base = $this->base();
        if (! str_contains($base, '@')) {
            return null;
        }
        $token = self::token();
        $this->db->table('mail_reply_tokens')->insert(['hash' => self::hash($token), 'user_id' => $user->id, 'post_id' => $postId, 'reply_id' => $replyId, 'expires_at' => now()->addDays(self::DAYS)]);

        return Str::beforeLast($base, '@').'+'.$token.'@'.Str::afterLast($base, '@');
    }

    /** @return object{id: int, user_id: int, post_id: int, reply_id: int|null}|null */
    public function find(string $address): ?object
    {
        if (! preg_match('/^[^@+]+\+([a-z2-7]{26})@/', Str::lower($address), $m)) {
            return null;
        }

        /** @var object{id: int, user_id: int, post_id: int, reply_id: int|null}|null */
        return $this->db->table('mail_reply_tokens')->where('hash', self::hash($m[1]))->where('expires_at', '>', now())->first(['id', 'user_id', 'post_id', 'reply_id']);
    }

    public function retire(int $id): void
    {
        $this->db->table('mail_reply_tokens')->where('id', $id)->delete();
    }

    public static function token(): string
    {
        $bits = '';
        foreach (str_split(random_bytes(17)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $five) => self::ABC[bindec($five)], str_split(substr($bits, 0, 130), 5)));
    }

    private static function hash(string $token): string
    {
        return hash('sha256', 'reply:'.$token);
    }
}
