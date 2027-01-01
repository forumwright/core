<?php

namespace Forumwright\Http\Middleware;

use Closure;
use Forumwright\Courses\Video;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Forumwright\Uploads\Taken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Before the address Livewire and Filament send files to keeps anything: how big, which kind and how much in a day depends on
 * who sends it. Members send pictures, and what an extension's component they began an upload in takes (Extend\Uploads). Somebody
 * who runs a course also sends its videos and handouts. The team isn't counted.
 * Each component still checks its own field afterwards; this is about what lands on the disk before that.
 */
final class UploadAllowance
{
    /** A picture, in MB: the largest any member's field takes. */
    public const PICTURE_MB = 12;

    /** A lesson's handout, in MB. */
    public const HANDOUT_MB = 50;

    /** What a member may send in a day, in MB. */
    public const DAY_MB = 300;

    /** Somebody who runs a course: this many of the largest video in a day. */
    public const VIDEOS_A_DAY = 10;

    public function handle(Request $request, Closure $next): Response
    {
        config(['livewire.temporary_file_upload.rules' => ['required', 'file']]); // Livewire's own is 12 MB for everybody
        $user = $request->user();
        if ($user instanceof User && $user->can('admin.access')) {
            return $next($request);
        }
        $files = array_values(array_filter(Arr::flatten([$request->file('files')]), fn (mixed $f): bool => $f instanceof UploadedFile));
        $teaches = $user instanceof User && $this->teaches($user);
        $takes = $teaches || ! $user instanceof User ? null : app(Taken::class)->from($user);
        $sent = 0;
        foreach ($files as $file) {
            $sent += $size = (int) $file->getSize();
            $no = $teaches ? $this->forACourse($file, $size) : $this->forAMember($file, $size, $takes);
            if ($no !== null) {
                return $this->refuse($no);
            }
        }
        $day = ($teaches ? max(self::DAY_MB, self::VIDEOS_A_DAY * Video::limitMb(withinPhp: false)) : self::DAY_MB) * 1048576;
        $key = 'uploads:'.($user instanceof User ? $user->id : 'guest:'.$request->ip()).':'.now()->toDateString();
        if ((int) Cache::get($key, 0) + $sent > $day) {
            return $this->refuse(__('forumwright::ui.upload_day_used'));
        }
        $response = $next($request);
        if ($response->isSuccessful() && $sent > 0) {
            Cache::add($key, 0, 90000); // a day and an hour: the name has the date in it
            Cache::increment($key, $sent);
        }

        return $response;
    }

    /** @param array{kinds: list<string>, mb: int}|null $takes what the extension's component they began an upload in takes */
    private function forAMember(UploadedFile $file, int $size, ?array $takes): ?string
    {
        if ($takes !== null && Validator::make(['file' => $file], ['file' => ['mimes:'.implode(',', $takes['kinds'])]])->passes()) {
            return $size > $takes['mb'] * 1048576 ? __('forumwright::ui.upload_too_big', ['mb' => $takes['mb']]) : null;
        }

        return match (true) {
            Validator::make(['file' => $file], ['file' => ['image']])->fails() => __('forumwright::ui.upload_pictures_only'),
            $size > self::PICTURE_MB * 1048576 => __('forumwright::ui.upload_picture_too_big', ['mb' => self::PICTURE_MB]),
            default => null,
        };
    }

    private function forACourse(UploadedFile $file, int $size): ?string
    {
        $video = Validator::make(['file' => $file], ['file' => ['mimes:'.Video::TYPES]])->passes();
        $mb = $video ? Video::limitMb(withinPhp: false) : self::HANDOUT_MB;

        return match (true) {
            $size <= $mb * 1048576 => null,
            $video => __('forumwright::courses.video_too_big', ['mb' => $mb]),
            default => __('forumwright::ui.upload_too_big', ['mb' => $mb]),
        };
    }

    /** Owner or moderator of at least one course's own group: its instructors. */
    private function teaches(User $user): bool
    {
        return ! $user->isSuspended() && GroupMember::query()->where('user_id', $user->id)->where('state', 'active')
            ->whereIn('role', [GroupMember::OWNER, GroupMember::MODERATOR])
            ->whereIn('group_id', Group::query()->select('id')->whereNotNull('course_id'))->exists();
    }

    /** In the shape Livewire's script hands back to the component, so the words appear under the field. */
    private function refuse(string $words): JsonResponse
    {
        return new JsonResponse(['message' => $words, 'errors' => ['files.0' => [$words]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
