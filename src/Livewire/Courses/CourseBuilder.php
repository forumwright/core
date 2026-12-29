<?php

namespace Forumwright\Livewire\Courses;

use Forumwright\Access\AuditLog;
use Forumwright\Content\RichText;
use Forumwright\Courses\CourseRemoval;
use Forumwright\Courses\Courses;
use Forumwright\Courses\Video;
use Forumwright\Groups\PostImages;
use Forumwright\Groups\Posting;
use Forumwright\Livewire\TakesUploads;
use Forumwright\Members\Pictures;
use Forumwright\Models\Course;
use Forumwright\Models\CourseFile;
use Forumwright\Models\CourseLesson;
use Forumwright\Models\CourseModule;
use Forumwright\Models\Group;
use Forumwright\Models\GroupMember;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\SameName;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The course builder: the outline (drag modules and lessons, lessons between modules too), each module's unlock
 * rule, each lesson (text, video link or upload, files, preview and required), and the course's details.
 */
#[Layout('forumwright::layouts.app', ['wide' => true])]
final class CourseBuilder extends Component
{
    use TakesUploads;

    public const VIDEO_TYPES = 'mp4,webm,mov,m4v';

    #[Locked]
    public int $courseId;

    public string $tab = 'outline';

    #[Locked]
    public ?int $lessonId = null;

    #[Locked]
    public ?int $moduleId = null;

    // The lesson being edited.
    public string $lTitle = '';

    public string $lBody = '';

    public string $lVideoKind = 'none';

    public string $lVideoUrl = '';

    public ?int $lVideoSeconds = null;

    public int $lMinutes = 0;

    public bool $lPreview = false;

    public bool $lRequired = true;

    public bool $lPublished = true;

    /** @var TemporaryUploadedFile|null */
    public $video = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $newFiles = [];

    // The module being edited.
    public string $mTitle = '';

    public string $mUnlock = 'now';

    public string $mUnlockAt = '';

    public ?int $mUnlockDays = 7;

    // The course's details.
    public string $title = '';

    public string $pitch = '';

    public string $description = '';

    public string $outcomes = '';

    public string $color = '#2b59c3';

    public string $access = 'open';

    public ?int $accessGroupId = null;

    /** Pro: a one-off price, in the currency's main unit ("49" or "49.50"). */
    public string $price = '';

    public string $currency = 'usd';

    /** @var TemporaryUploadedFile|null */
    public $cover = null;

    /** The @handle of someone to add as an instructor. */
    public string $instructor = '';

    /** The delete card is open, and the course's name typed in it. */
    public bool $deleting = false;

    public string $deleteName = '';

    /** An outline pasted from a spreadsheet: module, lesson, video link, text, minutes. */
    public string $outlineText = '';

    public function mount(string $course, Courses $courses): void
    {
        $c = Course::query()->where('slug', $course)->firstOrFail();
        abort_unless($courses->canEdit($this->me(), $c), 403);
        $this->courseId = $c->id;
        $this->fillDetails($c);
        $first = CourseLesson::query()->where('course_id', $c->id)->orderBy('module_id')->orderBy('position')->first();
        if ($first) {
            $this->selectLesson($first->id);
        }
        if (request()->query('tab') === 'details' && $courses->canManage($this->me(), $c)) {
            $this->tab = 'details';
        }
    }

    public function selectLesson(int $id): void
    {
        $l = $this->lesson($id);
        $this->resetErrorBag();
        $this->moduleId = null;
        $this->lessonId = $l->id;
        $this->lTitle = $l->title;
        $this->lBody = (string) $l->body;
        $this->lVideoKind = $l->video_kind;
        $this->lVideoUrl = (string) $l->video_url;
        $this->lVideoSeconds = $l->video_seconds;
        $this->lMinutes = $l->minutes;
        $this->lPreview = $l->preview;
        $this->lRequired = $l->required;
        $this->lPublished = $l->isPublished();
        $this->video = null;
        $this->newFiles = [];
        $this->tab = 'outline';
    }

    public function selectModule(int $id): void
    {
        $m = $this->module($id);
        $this->resetErrorBag();
        $this->lessonId = null;
        $this->moduleId = $m->id;
        $this->mTitle = $m->title;
        $this->mUnlock = $m->unlock;
        $this->mUnlockAt = $m->unlock_at?->toDateString() ?? '';
        $this->mUnlockDays = $m->unlock_days ?? 7;
        $this->tab = 'outline';
    }

    public function addModule(): void
    {
        $c = $this->course();
        $m = CourseModule::query()->create(['course_id' => $c->id, 'title' => __('forumwright::courses.new_module'), 'position' => (int) CourseModule::query()->where('course_id', $c->id)->max('position') + 1]);
        $this->selectModule($m->id);
    }

    public function addLesson(int $moduleId): void
    {
        $m = $this->module($moduleId);
        $l = CourseLesson::query()->create([
            'course_id' => $m->course_id, 'module_id' => $m->id, 'title' => __('forumwright::courses.new_lesson'), 'status' => 'draft',
            'position' => (int) CourseLesson::query()->where('module_id', $m->id)->max('position') + 1,
        ]);
        $this->selectLesson($l->id);
    }

    public function saveLesson(Courses $courses): void
    {
        $l = $this->lesson((int) $this->lessonId);
        $max = $this->videoLimitMb();
        $this->validate([
            'lTitle' => ['required', 'string', 'min:2', 'max:160'],
            // A lesson from an old school may be longer than one written here: it stays editable, up to what the cleaner reads.
            'lBody' => ['nullable', 'string', mb_strlen((string) $l->body) > Posting::MAX_BODY * 2 ? 'max:'.RichText::READS : 'max:'.(Posting::MAX_BODY * 2)],
            'lVideoKind' => ['required', 'in:none,embed,upload'],
            'lVideoUrl' => ['nullable', 'required_if:lVideoKind,embed', 'string', 'max:500'],
            'lMinutes' => ['integer', 'min:0', 'max:999'],
            'video' => ['nullable', 'file', 'mimes:'.self::VIDEO_TYPES, 'max:'.($max * 1024)],
            'newFiles.*' => ['file', 'max:'.(50 * 1024)],
        ], ['video.max' => __('forumwright::courses.video_too_big', ['mb' => $max])]);
        if (strlen($this->lBody) > RichText::READS) { // letters that take more than a byte
            $this->addError('lBody', __('forumwright::messages.too_long', ['max' => number_format(RichText::READS)]));

            return;
        }
        if ($this->lVideoKind === 'embed' && Video::embed($this->lVideoUrl) === null) {
            $this->addError('lVideoUrl', __('forumwright::courses.video_link_unknown'));

            return;
        }
        $changes = [
            'title' => trim($this->lTitle), 'body' => RichText::written($this->lBody, (string) $l->body),
            'video_kind' => $this->lVideoKind, 'video_url' => $this->lVideoKind === 'embed' ? trim($this->lVideoUrl) : null,
            'minutes' => $this->lMinutes, 'preview' => $this->lPreview, 'required' => $this->lRequired,
            'status' => $this->lPublished ? 'published' : 'draft',
        ];
        $oldVideo = $l->video_path;
        if ($this->video instanceof TemporaryUploadedFile) {
            $changes['video_path'] = Pictures::kept('local', $this->video->store('course-videos/'.$l->course_id, 'local'), $this->video, 'video');
            $changes['video_kind'] = 'upload';
            $changes['video_seconds'] = $this->lVideoSeconds;
        } elseif ($this->lVideoKind === 'upload') {
            $changes['video_seconds'] = $this->lVideoSeconds ?? $l->video_seconds;
        }
        if ($this->lVideoKind !== 'upload' && $l->video_path) {
            $changes['video_path'] = null;
            $changes['video_seconds'] = null;
        }
        $l->forceFill($changes)->save();
        if ($oldVideo && $oldVideo !== $l->video_path) {
            Storage::disk('local')->delete($oldVideo);
        }
        $pos = (int) CourseFile::query()->where('lesson_id', $l->id)->max('position');
        foreach ($this->newFiles as $i => $f) {
            CourseFile::query()->create(['lesson_id' => $l->id, 'name' => Str::limit($f->getClientOriginalName(), 150, ''), 'path' => Pictures::kept('local', $f->store('course-files/'.$l->course_id, 'local'), $f, 'newFiles.0'),
                'size' => (int) $f->getSize(), 'mime' => $f->getMimeType(), 'position' => ++$pos]);
            unset($this->newFiles[$i]); // the next one may not fit
        }
        $this->video = null;
        $this->newFiles = [];
        if ($l->thread()->exists()) {
            $l->thread()->update(['title' => mb_substr($l->title, 0, 160)]);
        }
        $courses->recount($this->course());
        $this->lVideoKind = $l->video_kind;
        $this->dispatch('fw-saved');
        session()->flash('saved', __('forumwright::ui.saved'));
    }

    public function removeFile(int $id): void
    {
        $f = CourseFile::query()->whereKey($id)->whereIn('lesson_id', CourseLesson::query()->select('id')->where('course_id', $this->course()->id))->firstOrFail();
        Storage::disk('local')->delete($f->path);
        $f->delete();
    }

    public function deleteLesson(Courses $courses): void
    {
        $l = $this->lesson((int) $this->lessonId);
        foreach ($l->files()->get() as $f) {
            Storage::disk('local')->delete($f->path);
        }
        if ($l->video_path) {
            Storage::disk('local')->delete($l->video_path);
        }
        $l->delete();
        $this->lessonId = null;
        $courses->recount($this->course());
    }

    public function saveModule(): void
    {
        $m = $this->module((int) $this->moduleId);
        $this->validate([
            'mTitle' => ['required', 'string', 'min:2', 'max:120'],
            'mUnlock' => ['required', 'in:now,date,days,after'],
            'mUnlockAt' => ['nullable', 'required_if:mUnlock,date', 'date'],
            'mUnlockDays' => ['nullable', 'required_if:mUnlock,days', 'integer', 'min:1', 'max:365'],
        ]);
        $m->forceFill([
            'title' => trim($this->mTitle), 'unlock' => $this->mUnlock,
            'unlock_at' => $this->mUnlock === 'date' ? Carbon::parse($this->mUnlockAt)->startOfDay() : null,
            'unlock_days' => $this->mUnlock === 'days' ? $this->mUnlockDays : null,
        ])->save();
        session()->flash('saved', __('forumwright::ui.saved'));
    }

    public function deleteModule(Courses $courses): void
    {
        $m = $this->module((int) $this->moduleId);
        if (CourseModule::query()->where('course_id', $m->course_id)->count() <= 1) {
            $this->addError('mTitle', __('forumwright::courses.keep_one_module'));

            return;
        }
        foreach (CourseLesson::query()->where('module_id', $m->id)->get() as $l) {
            foreach ($l->files()->get() as $f) {
                Storage::disk('local')->delete($f->path);
            }
            if ($l->video_path) {
                Storage::disk('local')->delete($l->video_path);
            }
        }
        $m->delete();
        $this->moduleId = null;
        $courses->recount($this->course());
    }

    /** Livewire's drag sort: a module moved to $position. */
    public function sortModule(int|string $item, int $position): void
    {
        $ids = CourseModule::query()->where('course_id', $this->course()->id)->orderBy('position')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $this->move($ids, (int) $item, $position, fn (int $id, int $pos) => CourseModule::query()->whereKey($id)->update(['position' => $pos]));
    }

    /** A lesson moved to $position in module $moduleId (it may come from another module). */
    public function sortLesson(int|string $item, int $position, int|string $moduleId): void
    {
        $l = $this->lesson((int) $item);
        $target = $this->module((int) $moduleId);
        if ($l->module_id !== $target->id) {
            $l->forceFill(['module_id' => $target->id])->save();
        }
        $ids = CourseLesson::query()->where('module_id', $target->id)->whereKeyNot($l->id)->orderBy('position')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        array_splice($ids, max(0, min($position, count($ids))), 0, [$l->id]);
        foreach ($ids as $pos => $id) {
            CourseLesson::query()->whereKey($id)->update(['position' => $pos]);
        }
    }

    /**
     * Builds lessons from an outline pasted from a spreadsheet (tabs or commas), one row per lesson:
     * module, lesson, video link, text, minutes. A header row is optional; a blank module means "the one above".
     * Modules are matched by name, so pasting more rows later adds to them.
     */
    public function importOutline(Courses $courses): void
    {
        $this->validate(['outlineText' => ['required', 'string', 'max:200000']]);
        $c = $this->course();
        $lines = array_values(array_filter(preg_split('/\R/', trim($this->outlineText)) ?: [], fn ($l) => trim($l) !== ''));
        $delimiter = str_contains($lines[0] ?? '', "\t") ? "\t" : ',';
        $rows = array_map(fn ($l) => array_map('trim', str_getcsv($l, $delimiter, '"', '')), $lines);
        $cols = ['module' => 0, 'lesson' => 1, 'video' => 2, 'text' => 3, 'minutes' => 4];
        $head = array_map(fn ($h) => mb_strtolower((string) $h), $rows[0] ?? []);
        if (in_array('lesson', $head, true) || in_array('module', $head, true)) {
            foreach (['module' => ['module', 'section'], 'lesson' => ['lesson', 'title'], 'video' => ['video', 'video link', 'url'], 'text' => ['text', 'body', 'content'], 'minutes' => ['minutes', 'length', 'min']] as $k => $names) {
                $at = array_values(array_filter(array_keys($head), fn ($i) => in_array($head[$i], $names, true)))[0] ?? null;
                $cols[$k] = $at ?? -1;
            }
            array_shift($rows);
        }
        $modules = CourseModule::query()->where('course_id', $c->id)->orderBy('position')->get()->keyBy(fn ($m) => mb_strtolower($m->title));
        $current = null;
        $added = 0;
        $bad = 0;
        foreach (array_slice($rows, 0, 500) as $r) {
            $get = fn (string $k) => $cols[$k] >= 0 ? (string) ($r[$cols[$k]] ?? '') : '';
            $moduleTitle = mb_substr($get('module'), 0, 120);
            if ($moduleTitle !== '') {
                $current = $modules[mb_strtolower($moduleTitle)] ?? null;
                if ($current === null) {
                    $current = CourseModule::query()->create(['course_id' => $c->id, 'title' => $moduleTitle, 'position' => (int) $modules->max('position') + 1]);
                    $modules[mb_strtolower($moduleTitle)] = $current;
                }
            }
            $title = mb_substr($get('lesson'), 0, 160);
            if ($title === '' || $current === null) {
                $bad++;

                continue;
            }
            $video = $get('video');
            $embed = $video !== '' && Video::embed($video) !== null;
            $text = $get('text');
            CourseLesson::query()->create([
                'course_id' => $c->id, 'module_id' => $current->id, 'title' => $title, 'status' => 'published',
                'position' => (int) CourseLesson::query()->where('module_id', $current->id)->max('position') + 1,
                'video_kind' => $embed ? 'embed' : 'none', 'video_url' => $embed ? $video : null,
                'body' => $text !== '' ? '<p>'.nl2br(e(str_replace('\\n', "\n", $text)), false).'</p>' : null,
                'minutes' => max(0, min(999, (int) $get('minutes'))),
            ]);
            $added++;
        }
        $courses->recount($c);
        $this->outlineText = '';
        session()->flash('saved', trans_choice('forumwright::courses.outline_added', $added, ['count' => $added]).($bad ? ' '.trans_choice('forumwright::courses.outline_skipped', $bad, ['count' => $bad]) : ''));
    }

    public function togglePublish(Courses $courses): void
    {
        $c = $this->course();
        if (! $c->isPublished() && CourseLesson::query()->where('course_id', $c->id)->where('status', 'published')->doesntExist()) {
            session()->flash('saved', __('forumwright::courses.publish_needs_lesson'));

            return;
        }
        $courses->publish($this->me(), $c, ! $c->isPublished());
    }

    public function saveDetails(Courses $courses): void
    {
        $c = $this->course();
        abort_unless($courses->canManage($this->me(), $c), 403);
        $this->validate([
            'title' => ['required', 'string', 'min:3', 'max:120'],
            'pitch' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:20000'],
            'outcomes' => ['nullable', 'string', 'max:3000'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'access' => ['required', 'in:open,group'.(Courses::canSell() ? ',paid' : '')],
            'accessGroupId' => ['nullable', 'required_if:access,group', 'integer'],
            'price' => ['nullable', 'required_if:access,paid', 'numeric', 'min:1', 'max:100000'],
            'currency' => ['required', 'in:usd,eur,gbp,cad,aud,nzd'],
            'cover' => ['nullable', 'image', 'max:5120'],
        ], ['accessGroupId.required_if' => __('forumwright::courses.group_missing')]);
        if ($this->accessGroupId && ! $this->groupChoices()->has((int) $this->accessGroupId)) {
            $this->addError('accessGroupId', __('forumwright::courses.pick_group'));

            return;
        }
        $price = $this->access === 'paid' ? [(int) round(((float) $this->price) * 100), $this->currency] : null;
        // Without "Charge for groups and courses" a price can come off, but not be set or changed.
        if ($price !== null && ! $courses->mayCharge($this->me()) && ! ($c->access === Course::PAID && $price === [(int) $c->price_amount, $c->price_currency])) {
            $this->addError('charge', __('forumwright::courses.'.($c->access === Course::PAID ? 'only_allowed_on' : 'only_allowed')));

            return;
        }
        $changes = [
            'title' => trim($this->title), 'pitch' => trim($this->pitch) ?: null, 'description' => trim($this->description) !== '' ? RichText::written($this->description, (string) $c->description) : null,
            'outcomes' => array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 160), preg_split('/\R/', $this->outcomes) ?: []))) ?: null,
            'color' => strtolower($this->color), 'access' => $this->access, 'access_group_id' => $this->access === 'open' ? null : ($this->accessGroupId ?: null),
            'price_amount' => $price[0] ?? null, 'price_currency' => $price[1] ?? null,
        ];
        if ($this->cover instanceof TemporaryUploadedFile) {
            $img = PostImages::encode($this->cover, 'cover'); // drawn again: a photo's file says where it was taken
            $changes['cover_path'] = 'course-covers/'.Str::random(40).'.'.$img['ext'];
            Pictures::keep('public', $changes['cover_path'], $img['bytes'], 'cover');
            $this->cover = null;
        }
        $c->forceFill($changes);
        // A paid course that comes with a group is free for its members: who decided that goes in the log.
        $given = $c->access === Course::PAID && $c->isDirty('access_group_id') && $c->access_group_id !== null ? $c->access_group_id : null;
        $oldCover = $c->getOriginal('cover_path');
        $c->save();
        if ($oldCover && $oldCover !== $c->cover_path) {
            Storage::disk('public')->delete($oldCover);
        }
        if ($given !== null) {
            app(AuditLog::class)->record($this->me(), 'course.included_with_group', 'course', $c->id, ['group' => $given, 'name' => $this->groupChoices()->get($given)]);
        }
        $courses->recount($c);
        session()->flash('saved', __('forumwright::ui.saved'));
    }

    public function addInstructor(Courses $courses): void
    {
        $this->resetErrorBag('instructor');
        $user = User::query()->where('handle', strtolower(ltrim(trim($this->instructor), '@')))->first();
        if ($user === null) {
            $this->addError('instructor', __('forumwright::courses.no_such_member'));

            return;
        }
        $courses->addInstructor($this->me(), $this->course(), $user);
        $this->instructor = '';
        session()->flash('saved', __('forumwright::courses.instructor_added', ['name' => $user->display_name]));
    }

    public function removeInstructor(int $userId, Courses $courses): void
    {
        $courses->removeInstructor($this->me(), $this->course(), User::query()->findOrFail($userId));
    }

    public function askDelete(): void
    {
        $this->resetErrorBag('deleteName');
        $this->deleting = ! $this->deleting;
        $this->deleteName = '';
    }

    public function deleteCourse(CourseRemoval $removal): void
    {
        $this->resetErrorBag('deleteName');
        $c = $this->course();
        if ($c->students_count > 0 && ! SameName::is($this->deleteName, $c->title)) {
            $this->addError('deleteName', __('forumwright::courses.delete_name_wrong'));

            return;
        }
        $removal->delete($this->me(), $c);
        session()->flash('status', __('forumwright::courses.deleted', ['course' => $c->title]));
        $this->redirect(route('forumwright.courses'));
    }

    public function render(Courses $courses, CourseRemoval $removal): View
    {
        $c = $this->course();
        $modules = CourseModule::query()->where('course_id', $c->id)->orderBy('position')->orderBy('id')->with('lessons')->get();
        $lesson = $this->lessonId ? $modules->flatMap->lessons->firstWhere('id', $this->lessonId) : null;

        $details = $this->tab === 'details' && $courses->canManage($this->me(), $c);

        return view('forumwright::livewire.courses.builder', [
            'teachers' => $details ? GroupMember::query()->where('group_id', $c->group_id)->where('state', 'active')->whereIn('role', [GroupMember::OWNER, GroupMember::MODERATOR])
                ->with('user:id,handle,display_name,avatar_path')->orderByRaw("case when role = 'owner' then 0 else 1 end")->orderBy('id')->limit(50)->get() : collect(),
            'outlook' => $details && $this->deleting ? $removal->outlook($c) : null,
            'course' => $c, 'modules' => $modules, 'lesson' => $lesson, 'files' => $lesson ? $lesson->files()->get() : collect(),
            'canManage' => $courses->canManage($this->me(), $c), 'canSell' => Courses::canSell(), 'mayCharge' => $courses->mayCharge($this->me()), 'groups' => $this->groupChoices(), 'videoLimit' => $this->videoLimitMb(),
            'embed' => $this->lVideoKind === 'embed' ? Video::embed($this->lVideoUrl) : null,
        ])->title(__('forumwright::courses.builder').' · '.$c->title);
    }

    /**
     * Groups a course can be included with: ones the editor runs (or any, for admins), never a course's own.
     *
     * @return Collection<int, string>
     */
    private function groupChoices(): Collection
    {
        $me = $this->me();
        $q = Group::query()->whereNull('course_id')->orderBy('name');
        if (! $me->can('settings.manage')) {
            $q->whereIn('id', GroupMember::query()->select('group_id')->where('user_id', $me->id)->where('state', 'active')->where('role', GroupMember::OWNER));
        }

        return $q->limit(200)->pluck('name', 'id');
    }

    /** The biggest video this server takes: the site's setting, within what PHP accepts. */
    private function videoLimitMb(): int
    {
        $php = min($this->bytes((string) ini_get('upload_max_filesize')), $this->bytes((string) ini_get('post_max_size'))) ?: PHP_INT_MAX;

        return max(1, (int) min((int) app(Settings::class)->get('courses.video_mb', 500), intdiv($php, 1048576)));
    }

    private function bytes(string $v): int
    {
        $n = (int) $v;

        return match (strtolower(substr(trim($v), -1))) {
            'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n,
        };
    }

    /** @param list<int> $ids */
    private function move(array $ids, int $item, int $position, \Closure $save): void
    {
        if (! in_array($item, $ids, true)) {
            return; // not one of this course's
        }
        $ids = array_values(array_filter($ids, fn ($i) => $i !== $item));
        array_splice($ids, max(0, min($position, count($ids))), 0, [$item]);
        foreach ($ids as $pos => $id) {
            $save($id, $pos);
        }
    }

    private function fillDetails(Course $c): void
    {
        $this->title = $c->title;
        $this->pitch = (string) $c->pitch;
        $this->description = (string) $c->description;
        $this->outcomes = implode("\n", $c->outcomes ?? []);
        $this->color = $c->color;
        $this->access = $c->access;
        $this->accessGroupId = $c->access_group_id;
        $this->price = $c->price_amount ? rtrim(rtrim(number_format($c->price_amount / 100, 2, '.', ''), '0'), '.') : '';
        $this->currency = $c->price_currency ?? 'usd';
    }

    /** Asked on every action, not only when the page opened: an instructor who was removed since changes nothing more. */
    private function course(): Course
    {
        $c = Course::query()->findOrFail($this->courseId);
        abort_unless(app(Courses::class)->canEdit($this->me(), $c), 403);

        return $c;
    }

    private function lesson(int $id): CourseLesson
    {
        return CourseLesson::query()->where('course_id', $this->course()->id)->findOrFail($id);
    }

    private function module(int $id): CourseModule
    {
        return CourseModule::query()->where('course_id', $this->course()->id)->findOrFail($id);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
