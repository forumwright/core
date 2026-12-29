<?php

namespace Forumwright\Members;

use Forumwright\Extensions\Remembered;
use Forumwright\Mail\ExportReady;
use Forumwright\Mail\SiteName;
use Forumwright\Models\User;
use Forumwright\Privacy\CoreDownload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Everything the site has about a member, as one zip they can ask for: see Privacy\CoreDownload for what is in it and
 * ExportingAccount for how Pro and extensions add theirs. Built in the background; kept seven days; one a day.
 */
final class AccountExport
{
    public const KEEP_DAYS = 7;

    /** Being made right now. To the member it's the same as waiting. */
    public const BUILDING = 'building';

    /** Seconds after which whoever was making it is gone: more than the job may take. */
    public const GONE = 660;

    /** Ask for one: the newest still pending or ready, or a new one (at most one a day). */
    public function request(User $user): object
    {
        $recent = DB::table('account_exports')->where('user_id', $user->id)->where('created_at', '>=', now()->subDay())->orderByDesc('id')->first();
        if ($recent !== null && $recent->status !== 'failed') {
            return $recent;
        }
        $id = DB::table('account_exports')->insertGetId(['user_id' => $user->id, 'token' => Str::random(40), 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        BuildAccountExport::dispatch($id);

        return DB::table('account_exports')->where('id', $id)->first();
    }

    public function latest(User $user): ?object
    {
        return DB::table('account_exports')->where('user_id', $user->id)->orderByDesc('id')->first();
    }

    /**
     * Make it, unless another worker is at it: a queue hands a long job out a second time while the first is still running.
     * False when it is, so the job looks in once more later, in case that one dies.
     */
    public function build(int $id): bool
    {
        $claimed = DB::table('account_exports')->where('id', $id)
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($q) => $q->where('status', self::BUILDING)->where('updated_at', '<', now()->subSeconds(self::GONE))))
            ->update(['status' => self::BUILDING, 'updated_at' => now()]);
        $row = DB::table('account_exports')->where('id', $id)->first();
        if ($claimed === 0 || $row === null) {
            return $row?->status !== self::BUILDING;
        }
        try {
            $this->make($id, $row);
        } catch (Throwable $e) {
            DB::table('account_exports')->where('id', $id)->where('status', self::BUILDING)->update(['status' => 'pending', 'updated_at' => now()]); // the next try starts over

            throw $e;
        }

        return true;
    }

    private function make(int $id, \stdClass $row): void
    {
        $user = User::query()->find($row->user_id);
        if ($user === null || $user->anonymized_at !== null) {
            DB::table('account_exports')->where('id', $id)->update(['status' => 'failed', 'updated_at' => now()]);

            return;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'fwexport');
        if ($tmp === false) {
            throw new RuntimeException('No room for the export.');
        }
        $done = false;
        try {
            $zip = new ZipArchive;
            if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not start the zip.');
            }
            $out = new ExportZip($zip);
            CoreDownload::write($out, $user);
            event(new ExportingAccount($user, $zip)); // Pro and extensions add what they keep
            if (($off = app(Remembered::class)->missingFromDownload()) !== []) {
                $zip->addFromString('not-included.txt', __('forumwright::members.export_missing', ['names' => implode(', ', $off)]));
            }
            $zip->addFromString('README.txt', __('forumwright::members.export_readme', ['name' => $user->display_name, 'site' => SiteName::now(), 'date' => now()->toDateString()]));
            $done = true;
            if (! $zip->close()) {
                throw new RuntimeException('Could not write the zip.');
            }
            $path = 'exports/'.$user->id.'/'.$row->token.'.zip';
            $file = fopen($tmp, 'rb');
            if ($file === false || ! Storage::disk('local')->put($path, $file)) {
                throw new RuntimeException('No room for the download.');
            }
            clearstatcache(true, $tmp);
            $kept = DB::table('account_exports')->where('id', $id)->where('status', self::BUILDING)->update([
                'status' => 'ready', 'path' => $path, 'bytes' => filesize($tmp), 'ready_at' => now(),
                'expires_at' => now()->addDays(self::KEEP_DAYS), 'updated_at' => now(),
            ]);
            if ($kept === 0) {
                if (! DB::table('account_exports')->where('id', $id)->exists()) { // they erased their account while this was being made
                    Storage::disk('local')->delete($path);
                }

                return;
            }
        } finally {
            isset($out) && $out->clean($done);
            @unlink($tmp);
        }
        Mail::to($user->email)->queue(new ExportReady($user));
    }

    /** Old downloads go (files too). */
    public function prune(): int
    {
        $old = DB::table('account_exports')->where(fn ($q) => $q->where('expires_at', '<', now())->orWhere(fn ($q) => $q->where('status', '!=', 'ready')->where('created_at', '<', now()->subDays(2))))->get(['id', 'path']);
        foreach ($old as $row) {
            if ($row->path) {
                Storage::disk('local')->delete((string) $row->path);
            }
        }
        DB::table('account_exports')->whereIn('id', $old->pluck('id')->all())->delete();

        return $old->count();
    }
}
