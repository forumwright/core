<?php

namespace Forumwright\Notifications;

/** The colored sign of each kind of notification. A new kind needs one here: NotificationListTest fails until it has. */
final class Badge
{
    /** The AI helper's face. */
    private const HELPER = ['#6d28d9', '<rect x="4" y="7" width="16" height="12" rx="4"/><path d="M12 7V3.500M9 12v2M15 12v2"/>', true];

    private const PERSON = '<path d="M16 19c0-2.2-1.8-4-4-4H7c-2.2 0-4 1.8-4 4M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7z';

    /** kind => color, the drawing (24 by 24, lines), and true when nobody did it: then the sign stands where a face would. */
    public const ALL = [
        'reply' => ['#2b59c3', '<path d="M4 5h16v11H8l-4 4z"/>'],
        'reply_to_reply' => ['#2b59c3', '<path d="M4 5h16v11H8l-4 4z"/>'],
        'reaction' => ['#ff3b77', '<path d="M12 20s-7-4.500-7-10a4 4 0 0 1 7-2.500A4 4 0 0 1 19 10c0 5.500-7 10-7 10z"/>'],
        'vote' => ['#ea580c', '<path d="M12 19V5M5 12l7-7 7 7"/>'],
        'best_answer' => ['#16a34a', '<path d="M5 12.5l4.5 4.5L19 7.5"/>'],
        'follow' => ['#7c3aed', '<path d="M16 19c0-2.2-1.8-4-4-4H7c-2.2 0-4 1.8-4 4M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM19 8v6M16 11h6"/>'],
        'connect_request' => ['#16a34a', '<path d="M16 19c0-2.2-1.8-4-4-4H7c-2.2 0-4 1.8-4 4M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM19 8v6M16 11h6"/>'],
        'connect_accept' => ['#16a34a', '<path d="M5 12.5l4.5 4.5L19 7.5"/>'],
        'missed_call' => ['#b42318', '<path d="M4 7l6.5 6.5L20 4M4 12V7h5"/><path d="M3 19c5-4 13-4 18 0"/>'],
        'mail_waiting' => ['#0b6b4f', '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7.5 8 5.5 8-5.5"/>', true],
        'group_invite' => ['#2453c4', '<path d="M4 6h16v12H4zM4 7l8 6 8-6"/>'],
        'group_came' => ['#16a34a', self::PERSON.'M19 8v6M16 11h6"/>'],
        'group_ask' => ['#16a34a', self::PERSON.'M19 8v6M16 11h6"/>'],
        'group_in' => ['#16a34a', '<path d="M5 12.5l4.5 4.5L19 7.5"/>', true],
        'group_no' => ['#64748b', self::PERSON.'M19 8v6M16 11h6"/>', true],
        'group_now_owner' => ['#7c3aed', '<path d="M4 8l4 4 4-7 4 7 4-4-2 10H6z"/>'],
        'group_now_moderator' => ['#7c3aed', '<path d="M12 3 5 6v5.5c0 4.4 2.9 7.7 7 9.5 4.1-1.8 7-5.1 7-9.5V6z"/>'],
        'group_out' => ['#64748b', self::PERSON.'M16 11h6"/>', true],
        'group_owner' => ['#7c3aed', '<path d="M4 8l4 4 4-7 4 7 4-4-2 10H6z"/>', true],
        'gift' => ['#7c3aed', '<path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7s-1-4-3.500-4a2 2 0 0 0 0 4zM12 7s1-4 3.500-4a2 2 0 0 1 0 4z"/>', true],
        'group_payment' => ['#0b6b4f', '<rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="M3 10h18M7 15h4"/>', true],
        'course' => ['#2b59c3', '<path d="M12 5 2.500 9.500 12 14l9.500-4.500zM6 11.500V16c1.500 1.500 3.500 2.200 6 2.200s4.500-.7 6-2.200v-4.500"/>', true],
        'passkey_added' => ['#1d3fae', '<circle cx="8.5" cy="8.5" r="4.5"/><path d="M12 12l8 8M16.5 16.5l2.5-2.5M19 19l1.8-1.8"/>', true],
        'article_source' => ['#b45309', '<path d="M12 6.5C10 5 7 4.5 4 5v13c3-.5 6 0 8 1.5 2-1.5 5-2 8-1.5V5c-3-.5-6 0-8 1.5zM12 6.5v13"/>', true],
        'helper_person' => self::HELPER,
        'helper_waiting' => self::HELPER,
        'helper_many' => self::HELPER,
        'helper_owner' => self::HELPER,
        'mention' => ['#0e7490', '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/>'],
    ];

    /** @return array{string, string, bool} */
    public static function of(string $kind): array
    {
        [$color, $path] = $sign = self::ALL[$kind] ?? self::ALL['reply'];

        return [$color, $path, $sign[2] ?? false];
    }
}
