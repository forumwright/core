<?php

namespace Forumwright\Admin\Pages;

use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Audit\OldLines;
use Forumwright\Audit\Trail;
use Forumwright\Members\Zones;
use Forumwright\Models\User;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** What the team changed or decided, as far as this admin may know of it. Trail decides that, line by line. */
final class WhoDidWhat extends Page
{
    use ChangesTheSite;

    protected string $view = 'forumwright::admin.who-did-what';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Who did what';

    protected static ?string $title = 'Who did what';

    protected static ?string $slug = 'who-did-what';

    protected static ?int $navigationSort = 4;

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $by = '';

    #[Url(except: '')]
    public string $about = '';

    #[Url(except: '')]
    public string $until = '';

    /** Where "Show older" goes on. */
    #[Url(except: 0)]
    public int $before = 0;

    public function updated(string $what): void
    {
        if ($what !== 'before') {
            $this->before = 0;
        }
    }

    public function older(int $before): void
    {
        $this->before = max(0, $before);
        $this->js("document.getElementById('fww-list')?.scrollIntoView({block: 'start'})");
    }

    public function everything(): void
    {
        $this->reset('kind', 'by', 'about', 'until', 'before');
    }

    protected function getViewData(): array
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);
        $by = $this->member($this->by);
        $about = $this->member($this->about);
        $wrong = array_filter(['by' => $by === 0, 'about' => $about === 0]);
        $area = array_key_exists($this->kind, AuditLog::AREAS) || $this->kind === AuditLog::OTHER ? $this->kind : null;
        $until = $this->day();
        $page = $wrong !== [] ? ['lines' => [], 'older' => null]
            : app(Trail::class)->page($me, ['area' => $area, 'by' => $by, 'about' => $about, 'until' => $until], $this->before ?: null);

        // Days and times are the site's.
        $lines = array_map(fn (array $l): array => ['at' => Zones::atSite($l['at'])] + $l, $page['lines']);
        $week = Hero::number(fn () => app(Trail::class)->week($me));

        return [
            'hero' => new Hero('people', 'clipboard-document-list', 'What your team did', 'What was changed or decided, by whom and when, newest first.', rings: $week === null ? [] : [
                ['v' => $week['lines'] >= Hero::EXACT ? '10k+' : Hero::short($week['lines']), 't' => $week['lines'] === 1 ? 'change in 7 days' : 'changes in 7 days'],
                ['v' => Hero::short($week['people']), 't' => $week['people'] === 1 ? 'person made them' : 'people made them'],
            ]),
            'days' => collect($lines)->groupBy(fn (array $l): string => match (true) {
                $l['at']->isToday() => 'Today', $l['at']->isYesterday() => 'Yesterday', default => $l['at']->isoFormat($l['at']->isCurrentYear() ? 'dddd, MMMM D' : 'dddd, LL')
            }),
            'older' => $page['older'],
            'money' => app(Trail::class)->isOwner($me),
            'clock' => Zones::city(app(Zones::class)->site()),
            'wrong' => $wrong,
            'filtered' => $this->kind !== '' || $this->by !== '' || $this->about !== '' || $this->until !== '',
            'sorting' => OldLines::left(),
        ];
    }

    /** Null: not asked. 0: nobody has that handle. */
    private function member(string $handle): ?int
    {
        $handle = ltrim(trim($handle), '@');

        return $handle === '' ? null : (int) User::query()->where('handle', $handle)->value('id');
    }

    /** The end of the day they picked. */
    private function day(): ?Carbon
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $this->until, $d) === 1 && checkdate((int) $d[2], (int) $d[3], (int) $d[1])
            ? Carbon::create((int) $d[1], (int) $d[2], (int) $d[3], timezone: app(Zones::class)->site())?->addDay()->utc() : null;
    }
}
