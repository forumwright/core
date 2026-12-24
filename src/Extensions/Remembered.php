<?php

namespace Forumwright\Extensions;

use Forumwright\Extend\PersonalData as Declares;
use Forumwright\Models\User;
use Forumwright\Privacy\PersonalData as Data;
use Forumwright\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What an extension said about members' data, kept for when it can't say it: while it's off, or taken out with its tables left
 * behind. Erasing an account then still empties its tables, or notes that its own code has to do it once it's on again.
 */
final class Remembered
{
    /** The name of the step an erase waits for, with the extension's id behind it. */
    public const STEP = 'extension:';

    public function __construct(private readonly Settings $settings, private readonly ExtensionManager $manager) {}

    /**
     * Its answers, as they can be written down.
     *
     * @return array{tables: array<string, array<string, string>>, user: array<string, mixed>, download: array<string, string>, code: bool}|null null when it says nothing
     */
    public static function of(Extension $extension): ?array
    {
        if (($said = self::said($extension)) === null) {
            return null;
        }
        $user = $code = [];
        foreach ($said->userColumns() as $column => $becomes) {
            is_array($becomes) && ! is_object($becomes[0]) ? $user[$column] = $becomes[0] : $code[] = $column;
        }
        $steps = array_filter($said->tables(), fn (array $columns) => in_array(Data::STEP, $columns, true));

        return ['tables' => $said->tables(), 'user' => $user, 'download' => $said->downloaded(), 'code' => $code !== [] || $steps !== [] || $said->hasCode()];
    }

    /**
     * Where it puts members' files, seen from the files of one member who has something in each of its tables. For an owner who
     * wants to look there after it's gone: only its own code knows the rest.
     *
     * @return list<string> folders, as an owner finds them
     */
    public static function folders(Extension $extension): array
    {
        $out = [];
        try {
            $said = self::said($extension);
            foreach ($said?->tables() ?? [] as $table => $columns) {
                $id = DB::table($table)->whereNotNull(array_key_first($columns))->orderByDesc(array_key_first($columns))->value(array_key_first($columns));
                $user = is_numeric($id) ? User::query()->find((int) $id) : null;
                foreach ($user === null ? [] : $said->filesOf($user) as [$disk, $path]) {
                    $folder = config("filesystems.disks.{$disk}.driver") === 'local' ? Storage::disk($disk)->path(dirname($path)) : $disk.': '.dirname($path);
                    $out[] = str_replace(base_path().'/', '', $folder);
                }
            }
        } catch (Throwable $e) {
            report($e); // only a hint
        }

        return array_slice(array_values(array_unique($out)), 0, 5);
    }

    private static function said(Extension $extension): ?Data
    {
        $declares = array_values(array_filter($extension->extenders(), fn (object $x) => $x instanceof Declares));

        return $declares === [] ? null : array_reduce($declares, fn (Data $d, Declares $x) => $x->sayTo($d), Data::empty());
    }

    /**
     * Called when an account is erased: adds the answers of whoever isn't running. One that only has a list is emptied at once.
     * One with code of its own keeps this member's rows until that has run: it finds their files, and whatever else it has to
     * undo, through those rows.
     */
    public function sayFor(Data $data): void
    {
        foreach ($this->silent() as $id => $said) {
            if ($said['code']) {
                $data->later(self::STEP.$id, fn () => false); // waits for catchUp()

                continue;
            }
            foreach ($said['tables'] as $table => $columns) {
                $there = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];
                $columns = array_filter($columns, fn (string $column) => in_array($column, $there, true), ARRAY_FILTER_USE_KEY);
                if ($columns !== []) {
                    $data->table($table, $columns);
                }
            }
            $user = array_intersect_key($said['user'], array_flip(Schema::getColumnListing('users')));
            $data->user(array_map(fn (mixed $value) => [$value], $user));
        }
    }

    /**
     * It's on again: what an erase does with this member's things, in the same order as for one that was on. The files are noted
     * and its slow work is added to that erasure in the same transaction as the rows go, so nothing gets lost when it's cut off.
     */
    public function catchUp(int $erasure): void
    {
        $row = DB::table('erasures')->where('id', $erasure)->first();
        foreach ($row === null ? [] : (array) json_decode((string) $row->steps, true) as $name) {
            $id = str_starts_with((string) $name, self::STEP) ? substr((string) $name, strlen(self::STEP)) : null;
            $extension = $id === null ? null : ($this->manager->running()[$id] ?? null);
            if ($id === null || ($extension === null && isset($this->kept()[$id]))) {
                continue; // not one of these, or still off
            }
            try {
                DB::transaction(function () use ($erasure, $name, $extension): void {
                    $row = DB::table('erasures')->where('id', $erasure)->lockForUpdate()->first();
                    $user = $row === null ? null : User::query()->find($row->user_id);
                    $said = $extension === null ? null : self::said($extension); // null: taken out with everything it had
                    if ($row === null) {
                        return;
                    }
                    $files = (array) json_decode((string) $row->files, true);
                    $steps = array_values(array_diff((array) json_decode((string) $row->steps, true), [$name]));
                    if ($user !== null && $said !== null) {
                        $files = [...$files, ...$said->filesOf($user)];
                        $steps = array_values(array_unique([...$steps, ...array_keys($said->laterSteps())]));
                        $said->runDuring($user);
                        foreach ($said->tables() as $table => $columns) {
                            foreach ($columns as $column => $answer) {
                                match ($answer) {
                                    Data::DELETE => DB::table($table)->where($column, $user->id)->delete(),
                                    Data::CLEAR => DB::table($table)->where($column, $user->id)->update([$column => null]),
                                    default => null,
                                };
                            }
                        }
                        if (($columns = $said->emptied($user)) !== []) {
                            DB::table('users')->where('id', $user->id)->update($columns);
                        }
                    }
                    DB::table('erasures')->where('id', $erasure)->update(['files' => $files === [] ? null : json_encode($files), 'steps' => json_encode($steps)]);
                }, 3);
            } catch (Throwable $e) {
                report($e); // its own mistake: the rest of this erase goes on, and it's asked again
            }
        }
    }

    /** It was just turned on, or its data is gone: whoever waited for that is next, not some hours from now. */
    public static function wake(string $id): void
    {
        DB::table('erasures')->whereNotNull('next_at')->where('steps', 'like', '%"'.self::STEP.$id.'"%')->update(['next_at' => now()]);
    }

    /** @return array<string, int> extension => how many erased accounts wait for it */
    public static function waiting(): array
    {
        $out = [];
        foreach (DB::table('erasures')->whereNotNull('next_at')->where('steps', 'like', '%'.self::STEP.'%')->pluck('steps') as $steps) {
            foreach ((array) json_decode((string) $steps, true) as $name) {
                if (str_starts_with((string) $name, self::STEP)) {
                    $id = substr((string) $name, strlen(self::STEP));
                    $out[$id] = ($out[$id] ?? 0) + 1;
                }
            }
        }

        return $out;
    }

    /** @return list<string> extensions that keep something about members and can't add it to a download now */
    public function missingFromDownload(): array
    {
        return array_values(array_map(fn (array $said) => $said['name'], array_filter($this->silent(), fn (array $said) => $said['download'] !== [])));
    }

    /** @return array<string, array{name: string, tables: array<string, array<string, string>>, user: array<string, mixed>, download: array<string, string>, code: bool}> */
    private function silent(): array
    {
        return array_diff_key($this->kept(), $this->manager->running());
    }

    /** @return array<string, array{name: string, tables: array<string, array<string, string>>, user: array<string, mixed>, download: array<string, string>, code: bool}> */
    private function kept(): array
    {
        $out = [];
        foreach ((array) $this->settings->get(Installs::DATA_KEY, []) as $id => $data) {
            if (is_array($data['personal'] ?? null)) {
                $out[$id] = $data['personal'] + ['name' => (string) ($data['name'] ?? $data['package'] ?? $id)];
            }
        }

        /** @var array<string, array{name: string, tables: array<string, array<string, string>>, user: array<string, mixed>, download: array<string, string>, code: bool}> */
        return $out;
    }
}
