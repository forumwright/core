<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Courses\CourseRemoval;
use Forumwright\Models\Course;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;

/**
 * Admin → Courses: every course (drafts too) with its students, and the largest lesson video the site accepts.
 *
 * @property-read Schema $form
 */
final class CoursesAdmin extends Page implements HasSchemas
{
    use ChangesTheSite;
    use InteractsWithSchemas;

    protected string $view = 'forumwright::admin.courses';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $navigationLabel = 'Courses';

    protected static ?string $title = 'Courses';

    protected static ?string $slug = 'courses';

    protected static ?int $navigationSort = 92;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(Settings $settings): void
    {
        $this->form->fill(['video_mb' => (int) $settings->get('courses.video_mb', 500)]);
    }

    public function form(Schema $schema): Schema
    {
        $php = min($this->bytes((string) ini_get('upload_max_filesize')), $this->bytes((string) ini_get('post_max_size')));

        return $schema->components([
            TextInput::make('video_mb')->label('Largest lesson video, in MB')->numeric()->minValue(1)->maxValue(20000)->required()
                ->helperText('This server’s PHP accepts up to '.($php > 0 ? intdiv($php, 1048576).' MB' : 'any size').' per upload, whatever is set here. Longer videos work best as a YouTube, Vimeo, Bunny or Wistia link.'),
        ])->statePath('data');
    }

    public function save(Settings $settings): void
    {
        $settings->set('courses.video_mb', max(1, (int) ($this->form->getState()['video_mb'] ?? 500)));
        $this->wrote('site.courses');
        Notification::make()->title('Saved.')->success()->send();
    }

    /** A deleted course keeps its title for sales and certificates, unless it has to go too. */
    public function blankTitle(int $course, CourseRemoval $removal): void
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $removal->blank($me, $course);
    }

    protected function getViewData(): array
    {
        return ['hero' => $this->hero(), 'deleted' => Course::query()->withoutGlobalScope(Course::DELETED)->where('status', Course::DELETED)->where('title', '!=', '')->orderByDesc('updated_at')->limit(50)->get(['id', 'title', 'updated_at']),
            'courses' => Course::query()->with('creator:id,handle,display_name')->orderByDesc('id')->limit(200)->get()];
    }

    private function bytes(string $v): int
    {
        $n = (int) $v;

        return match (strtolower(substr(trim($v), -1))) {
            'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n,
        };
    }

    private function hero(): Hero
    {
        $by = Hero::number(fn () => Course::query()->toBase()->selectRaw('status, count(*) as n, sum(students_count) as learners')->groupBy('status')->get()->keyBy('status'));
        if ($by === null) {
            return new Hero('content', 'academic-cap', 'Courses', 'Lessons your members take at their own pace.');
        }
        $n = fn (string $status) => (int) ($by[$status]->n ?? 0);
        $all = (int) $by->sum('n');
        $live = $n('published');
        $drafts = $n('draft');
        $places = (int) $by->sum('learners');
        if ($all === 0) {
            return new Hero('content', 'academic-cap', 'No courses yet', 'Members who may create courses start one from the Courses page.',
                chip: ['off', 'None yet'], rings: [['v' => 0, 'c' => 'off', 't' => 'published'], ['v' => 0, 'c' => 'off', 't' => 'enrollments']]);
        }

        return new Hero('content', 'academic-cap',
            $live === 0 ? 'No course is published yet' : trans_choice('{1} 1 course is published|[2,*] :count courses are published', $live, ['count' => number_format($live)]),
            $live === 0 ? 'Members see a course once whoever made it publishes it.' : 'Members take them at their own pace.',
            chip: $live === 0 ? ['off', 'Not published'] : ['ok', 'Published'],
            rings: [
                ['v' => $live.'/'.$all, 'p' => intdiv(100 * $live, $all), 'c' => $live === 0 ? 'off' : 'ok', 't' => 'published'],
                ['v' => Hero::short($places), 't' => $places === 1 ? 'enrollment' : 'enrollments'],
                ...($drafts === 0 ? [] : [['v' => Hero::short($drafts), 'c' => 'wait', 't' => $drafts === 1 ? 'still a draft' : 'still drafts']]),
            ]);
    }
}
