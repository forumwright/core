<?php

namespace Forumwright\Import;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Skool has no API, and its Members → Export is a list of people: this brings them over (name, email, when they
 * joined) and nothing else. Posts and the Classroom stay on Skool; a course can be rebuilt from an outline sheet,
 * and the members invited to set their password. Columns are matched by meaning, so a re-ordered export still works.
 */
final class SkoolImporter extends ForumImporter
{
    public const SOURCE = 'skool';

    /** Members only: that's all Skool's export holds. */
    public const STAGES = ['users'];

    public function survey(): array
    {
        return ['members' => count($this->rows())];
    }

    /** The whole file is read in one pass. */
    protected function more(string $stage, int $n): bool
    {
        return false;
    }

    protected function areas(): array
    {
        return []; // the export is a list of people
    }

    protected function openAreas(): array
    {
        return [];
    }

    protected function users(): int
    {
        $n = 0;
        foreach ($this->rows() as $i => $r) {
            $email = mb_strtolower(trim($r['email']));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            // A stable number per member: the email, hashed (the export has no ids).
            $old = (int) (hexdec(substr(hash('sha256', $email), 0, 13)));
            $this->member($old, ['username' => $r['name'] !== '' ? $r['name'] : (string) strtok($email, '@'), 'name' => $r['name'] ?: null,
                'email' => $email, 'verified' => true, 'created_at' => $r['joined']]);
            $n++;
        }

        return $n;
    }

    protected function staff(): int
    {
        return 0;
    }

    protected function tags(): int
    {
        return 0;
    }

    protected function discussions(): int
    {
        return 0;
    }

    protected function replies(): int
    {
        return 0;
    }

    protected function likes(): int
    {
        return 0;
    }

    protected function answers(): int
    {
        return 0;
    }

    protected function polls(): int
    {
        return 0;
    }

    protected function avatars(): int
    {
        return 0;
    }

    /** @return list<array{email: string, name: string, joined: ?Carbon}> */
    private function rows(): array
    {
        $path = (string) ($this->options['csv'] ?? '');
        if ($path === '' || ! is_file($path) || ($h = fopen($path, 'r')) === false) {
            return [];
        }
        $head = fgetcsv($h, null, ',', '"', '');
        if ($head === false) {
            fclose($h);

            return [];
        }
        $cols = array_map(fn ($c) => preg_replace('/[^a-z]/', '', mb_strtolower((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $c))), $head);
        $find = fn (array $names) => array_values(array_filter(array_keys($cols), fn ($i) => in_array($cols[$i], $names, true)))[0] ?? null;
        $email = $find(['email', 'emailaddress']);
        $name = $find(['name', 'fullname', 'membername']);
        $first = $find(['firstname', 'first']);
        $last = $find(['lastname', 'last', 'surname']);
        $joined = $find(['joineddate', 'joined', 'joinedat', 'datejoined', 'approvedat', 'createdat']);
        $out = [];
        while ($email !== null && ($row = fgetcsv($h, null, ',', '"', '')) !== false) {
            $full = $name !== null ? trim((string) ($row[$name] ?? '')) : trim(($first !== null ? (string) ($row[$first] ?? '') : '').' '.($last !== null ? (string) ($row[$last] ?? '') : ''));
            $when = null;
            if ($joined !== null && trim((string) ($row[$joined] ?? '')) !== '') {
                try {
                    $when = Carbon::parse((string) $row[$joined]);
                } catch (Throwable) {
                }
            }
            $out[] = ['email' => (string) ($row[$email] ?? ''), 'name' => mb_substr($full, 0, 80), 'joined' => $when];
        }
        fclose($h);

        return $out;
    }
}
