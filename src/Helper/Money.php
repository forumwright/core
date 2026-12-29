<?php

namespace Forumwright\Helper;

use Illuminate\Database\Connection;

/**
 * The monthly limit, and it is a hard one. Before each call the most it could cost is counted; if that doesn't fit, there
 * is no call. Afterward the real cost takes its place. A call that broke off, or a server that stopped halfway, leaves the
 * full amount counted. The month's row is locked while we look, so two calls at once can't both slip under. One member's
 * posts set off only so many calls a day, whatever becomes of them, so nobody uses up the month alone.
 *
 * Everything is in millionths of a dollar: tokens times the price per million.
 */
final class Money
{
    public const DOLLAR = 1_000_000;

    /** Answers in one minute where a cron job runs the queue: email waits behind them. */
    private const AT_ONCE = 2;

    /** Small checks for one member a day, for each answer they may get. */
    private const CHECKS = 3;

    public function __construct(private readonly Connection $db, private readonly Setup $setup) {}

    /** @return int|string the call's number, or why there is none: member_day, month, share, hour, minute */
    public function hold(Ask $ask, int $most): int|string
    {
        $month = now()->format('Y-m');
        $this->db->table('helper_months')->insertOrIgnore(['month' => $month]);

        return $this->db->transaction(function () use ($ask, $most, $month): int|string {
            $counted = (int) $this->db->table('helper_months')->where('month', $month)->lockForUpdate()->value('counted');
            if ($ask->member !== null && $this->usedUp($ask->member, $ask->kind)) {
                return 'member_day';
            }
            if ($ask->share < 1 && $counted + $most > $this->setup->limit() * $ask->share) {
                return 'share'; // the owner isn't told that the limit is reached: it isn't
            }
            if ($counted + $most > $this->setup->limit()) {
                return 'month';
            }
            if ($ask->kind === 'write') {
                $since = fn (int $seconds): int => $this->db->table('helper_calls')->where('kind', 'write')->where('created_at', '>', now()->subSeconds($seconds))->count();
                if ($since(3600) >= $this->setup->number('hour')) {
                    return 'hour';
                }
                if (config('forumwright.cron_queue') && $since(55) >= self::AT_ONCE) {
                    return 'minute';
                }
            }
            $this->db->table('helper_months')->where('month', $month)->update(['counted' => $counted + $most]);
            if ($ask->member !== null) {
                $today = ['user_id' => $ask->member, 'day' => now()->toDateString()];
                $this->db->table('helper_counts')->insertOrIgnore($today);
                $this->db->table('helper_counts')->where($today)->increment(self::column($ask->kind));
            }

            return (int) $this->db->table('helper_calls')->insertGetId(['month' => $month, 'kind' => $ask->kind, 'model' => $ask->model, 'held' => $most, 'created_at' => now()]);
        });
    }

    /** Whether this member's posts have set off all the calls of this kind that they may today. */
    public function usedUp(int $member, string $kind = 'write'): bool
    {
        $most = $this->setup->number('member_day') * ($kind === 'write' ? 1 : self::CHECKS);

        return (int) $this->db->table('helper_counts')->where(['user_id' => $member, 'day' => now()->toDateString()])->value(self::column($kind)) >= $most;
    }

    private static function column(string $kind): string
    {
        return $kind === 'write' ? 'writes' : 'checks';
    }

    /** Nothing came of the call and nothing is charged: not for the month, and not for the member's day. */
    public function undo(int $call, Ask $ask): void
    {
        $at = $this->db->table('helper_calls')->where('id', $call)->whereNull('spent')->value('created_at');
        $this->settle($call, 0);
        if ($ask->member !== null && $at !== null) {
            $column = self::column($ask->kind);
            $this->db->table('helper_counts')->where(['user_id' => $ask->member, 'day' => substr((string) $at, 0, 10)])->where($column, '>', 0)->decrement($column);
        }
    }

    /** What it really cost. In the month it was held in, also when that has ended since. */
    public function settle(int $call, int $spent, ?int $in = null, ?int $out = null): void
    {
        $this->db->transaction(function () use ($call, $spent, $in, $out): void {
            $row = $this->db->table('helper_calls')->where('id', $call)->whereNull('spent')->lockForUpdate()->first(['month', 'held']);
            if ($row === null) {
                return;
            }
            $this->db->table('helper_calls')->where('id', $call)->update(['spent' => $spent, 'tokens_in' => $in, 'tokens_out' => $out]);
            $c = $this->db->getQueryGrammar()->wrap('counted');
            $held = (int) $row->held;
            $this->db->table('helper_months')->where('month', $row->month)->update(['counted' => $this->db->raw("CASE WHEN {$c} + {$spent} > {$held} THEN {$c} + {$spent} - {$held} ELSE 0 END")]);
        });
    }

    public function spent(?string $month = null): int
    {
        return (int) $this->db->table('helper_months')->where('month', $month ?? now()->format('Y-m'))->value('counted');
    }

    /** True once a month: the first time 80% is counted, or the first time something didn't fit. */
    public function firstTime(string $what): bool
    {
        $column = $what === 'stopped' ? 'stopped_at' : 'warned_at';
        if ($what === 'warned' && $this->spent() < $this->setup->limit() * 0.8) {
            return false;
        }

        return $this->db->table('helper_months')->where('month', now()->format('Y-m'))->whereNull($column)->update([$column => now()]) > 0;
    }

    /** The owner changed the limit: they hear about the new one too. */
    public function limitChanged(): void
    {
        $this->db->table('helper_months')->where('month', now()->format('Y-m'))->update(['warned_at' => null, 'stopped_at' => null]);
    }
}
