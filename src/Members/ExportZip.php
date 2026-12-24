<?php

namespace Forumwright\Members;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Writes a member's download a little at a time: rows go to a file on disk as they are read and pictures are added by
 * their path, so ten years of posts take no more memory than ten days.
 */
final class ExportZip
{
    private const FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /** @var list<string> read by the zip only when it's closed */
    private array $temporary = [];

    /** @var array<string, true> */
    private array $pictures = [];

    public function __construct(public readonly ZipArchive $zip) {}

    /** @param array<string, mixed> $data */
    public function json(string $name, array $data): void
    {
        $this->zip->addFromString($name, json_encode($data, self::FLAGS));
    }

    /** @param iterable<mixed> $rows */
    public function rows(string $name, iterable $rows): void
    {
        $file = $this->temporary();
        $out = fopen($file, 'wb') ?: throw new RuntimeException('No room for the download.');
        fwrite($out, '[');
        $first = true;
        foreach ($rows as $row) {
            $line = ($first ? "\n" : ",\n").json_encode($row, self::FLAGS);
            if (fwrite($out, $line) !== strlen($line)) {
                throw new RuntimeException('No room for the download.');
            }
            $first = false;
        }
        fwrite($out, $first ? ']' : "\n]");
        fclose($out);
        $this->zip->addFile($file, $name);
    }

    /** A picture of theirs: its name in the zip, or null when the file is gone. */
    public function picture(string $disk, ?string $path, ?string $name = null): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        $name = 'pictures/'.($name === null ? basename($path) : $name.'.'.pathinfo($path, PATHINFO_EXTENSION));
        if (isset($this->pictures[$name])) {
            return $name;
        }
        $from = Storage::disk($disk);
        if (! $from->exists($path)) {
            return null;
        }
        if (config("filesystems.disks.$disk.driver", 'local') === 'local') {
            $file = $from->path($path);
        } else {
            $file = $this->temporary();
            file_put_contents($file, $from->readStream($path));
        }
        $this->zip->addFile($file, $name);
        $this->zip->setCompressionName($name, ZipArchive::CM_STORE); // already compressed
        $this->pictures[$name] = true;

        return $name;
    }

    /** @param bool $closed false when something went wrong first: PHP would still write the zip, and trip over the files that are gone */
    public function clean(bool $closed): void
    {
        $closed || $this->zip->unchangeAll();
        array_map(fn (string $f) => @unlink($f), $this->temporary);
        $this->temporary = [];
    }

    private function temporary(): string
    {
        return $this->temporary[] = tempnam(sys_get_temp_dir(), 'fwexport') ?: throw new RuntimeException('No room for the download.');
    }
}
