<?php

namespace Forumwright\Menu;

use Closure;
use Forumwright\Access\AuditLog;
use Forumwright\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;

/**
 * Trying a menu before everybody has it: one draft for the whole site, so it can go on another device or with somebody else,
 * and the last ones that were live. Both live in a table that only the menu builder reads.
 *
 * In a draft, null instead of a menu means Forumwright's own: nothing arranged.
 *
 * @phpstan-import-type Menu from Menus
 *
 * @phpstan-type Both array{header: Menu|null, footer: Menu|null}
 */
final class Drafts
{
    private const EARLIER = 20;

    public function __construct(private readonly Connection $db, private readonly Menus $menus, private readonly AuditLog $log) {}

    /**
     * The draft, or what's live while there's none.
     *
     * @return array{menus: Both, turn: int, by: string|null, at: Carbon|null}
     */
    public function open(): array
    {
        $row = $this->draft();

        return $row === null
            ? ['menus' => $this->live(), 'turn' => 0, 'by' => null, 'at' => null]
            : ['menus' => self::both($row->menus), 'turn' => (int) $row->turn, 'by' => $this->nameOf($row->by_id), 'at' => Carbon::parse($row->updated_at)];
    }

    public function isOpen(): bool
    {
        return $this->db->table('menu_versions')->where('draft', true)->exists();
    }

    /** @return Both */
    public function live(): array
    {
        return ['header' => $this->menus->own('header'), 'footer' => $this->menus->own('footer')];
    }

    /**
     * Writes the draft down. It has to be the one that was read: whoever comes with an older one is told, and nothing is lost.
     *
     * @param  array<array-key, mixed>  $menus  as the screen sends them
     * @return int the number it has now
     */
    public function keep(User $by, array $menus, int $turn): int
    {
        $clean = [];
        foreach (Menus::WHICH as $which) {
            $clean[$which] = is_array($menus[$which] ?? null) ? $this->menus->checked($which, (array) ($menus[$which]['list'] ?? []), (array) ($menus[$which]['out'] ?? []), (array) ($menus[$which]['beside'] ?? [])) : null;
        }

        return $this->change($turn, fn (): array => ['menus' => $clean, 'by' => $by->id]);
    }

    /** Back to what's live. Like every change, only from the draft that was read. */
    public function drop(int $turn): void
    {
        $this->db->transaction(function () use ($turn): void {
            $row = $this->draft(lock: true);
            $this->mustBe($turn, $row);
            $row === null || $this->db->table('menu_versions')->where('id', $row->id)->delete();
        });
    }

    /** Everybody has it now. The one before stays among the earlier ones. */
    public function publish(User $by, int $turn): void
    {
        $this->db->transaction(function () use ($by, $turn): void {
            $row = $this->draft(lock: true);
            $this->mustBe($turn, $row);
            $row !== null || throw new DraftMoved(0, null); // there's nothing to put live
            $menus = self::both($row->menus);
            foreach ($menus as $which => $menu) {
                $menu === null ? $this->menus->reset($which) : $this->menus->save($which, $menu['list'], $menu['out'], $menu['beside'] ?? []);
            }
            $this->db->table('menu_versions')->where('id', $row->id)->update(['draft' => null, 'live_at' => now(), 'by_id' => $by->id, 'updated_at' => now()]);
            $old = $this->db->table('menu_versions')->whereNull('draft')->orderByDesc('id')->offset(self::EARLIER)->limit(100)->pluck('id');
            $this->db->table('menu_versions')->whereIn('id', $old)->delete();
            $this->log->record($by, 'menu.live', details: ['links' => array_sum(array_map(fn (?array $m): int => count(Menus::links($m['list'] ?? [])), $menus))]);
        });
    }

    /** @return list<array{id: int, by: string|null, at: Carbon, links: int}> the last ones that were live, the newest first */
    public function earlier(): array
    {
        $rows = $this->db->table('menu_versions')->whereNull('draft')->orderByDesc('id')->limit(self::EARLIER)->get(['id', 'menus', 'by_id', 'live_at']);
        $names = User::query()->whereIn('id', $rows->pluck('by_id')->filter()->unique()->values())->pluck('display_name', 'id');

        return array_values($rows->map(fn (object $r): array => [
            'id' => (int) $r->id, 'by' => $names[$r->by_id] ?? null, 'at' => Carbon::parse($r->live_at),
            'links' => array_sum(array_map(fn (?array $m): int => count(Menus::links($m['list'] ?? [])), self::both($r->menus))),
        ])->all());
    }

    /** @return Both|null one of the earlier ones, to look at as a draft */
    public function version(int $id): ?array
    {
        $menus = $this->db->table('menu_versions')->whereNull('draft')->where('id', $id)->value('menus');

        return is_string($menus) ? self::both($menus) : null;
    }

    /** A page's own switch, "In the menu": at once in the header's menu, and in a draft somebody is working on. */
    public function put(string $link): void
    {
        $this->everywhere(fn (array $list): array => Menus::with($list, $link));
    }

    public function take(string $link): void
    {
        $this->everywhere(fn (array $list): array => Menus::without($list, $link));
    }

    /** @param Closure(list<array<string, mixed>>): list<array<string, mixed>> $to */
    private function everywhere(Closure $to): void
    {
        $live = $this->menus->own('header');
        $live === null || $this->menus->save('header', $to($live['list']), $live['out']);
        $row = $this->draft();
        $menu = $row === null ? null : self::both($row->menus)['header'];
        if ($row !== null && $menu !== null) {
            $this->change((int) $row->turn, fn (): array => ['menus' => ['header' => ['list' => $to($menu['list'])] + $menu] + self::both($row->menus), 'by' => $row->by_id]);
        }
    }

    /** @param Closure(): array{menus: array<string, mixed>, by: int|null} $to */
    private function change(int $turn, Closure $to): int
    {
        return $this->db->transaction(function () use ($turn, $to): int {
            $row = $this->draft(lock: true);
            $this->mustBe($turn, $row);
            ['menus' => $menus, 'by' => $by] = $to();
            $set = ['menus' => json_encode($menus, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'turn' => $turn + 1, 'by_id' => $by, 'updated_at' => now()];
            // Two first drafts at the same moment: the table takes one, and the other hears that somebody was there.
            $made = $row !== null || $this->db->table('menu_versions')->insertOrIgnore($set + ['draft' => true, 'created_at' => now()]) === 1;
            if (! $made) {
                $other = $this->draft();
                throw new DraftMoved((int) ($other->turn ?? 0), $this->nameOf($other->by_id ?? null));
            }
            $row === null || $this->db->table('menu_versions')->where('id', $row->id)->update($set);

            return $turn + 1;
        });
    }

    private function draft(bool $lock = false): ?object
    {
        $q = $this->db->table('menu_versions')->where('draft', true);

        return ($lock ? $q->lockForUpdate() : $q)->first();
    }

    private function mustBe(int $turn, ?object $row): void
    {
        if ((int) ($row->turn ?? 0) !== $turn) {
            throw new DraftMoved((int) ($row->turn ?? 0), $this->nameOf($row->by_id ?? null));
        }
    }

    private function nameOf(int|string|null $id): ?string
    {
        return $id === null ? null : User::query()->whereKey($id)->value('display_name');
    }

    /** @return Both */
    private static function both(string $json): array
    {
        $menus = (array) json_decode($json, true);
        $one = fn (string $which): ?array => is_array($menus[$which] ?? null) ? Menus::whole($menus[$which]) : null;

        /** @var Both */
        return ['header' => $one('header'), 'footer' => $one('footer')];
    }
}
