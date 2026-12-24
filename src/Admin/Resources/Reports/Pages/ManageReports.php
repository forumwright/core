<?php

namespace Forumwright\Admin\Resources\Reports\Pages;

use Filament\Resources\Pages\ManageRecords;
use Forumwright\Admin\HasHero;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Resources\Reports\ReportsResource;
use Illuminate\Support\Carbon;

final class ManageReports extends ManageRecords
{
    use HasHero;

    protected static string $resource = ReportsResource::class;

    protected function hero(): Hero
    {
        $open = Hero::number(fn () => ReportsResource::open()->toBase()->selectRaw('count(*) as n, min(created_at) as oldest')->first());
        $n = $open === null ? null : (int) $open->n;

        return new Hero('people', 'flag',
            match (true) {
                $n === null => 'What members report',
                $n === 0 => 'Nothing is waiting for you',
                default => trans_choice('{1} 1 report is waiting|[2,*] :count reports are waiting', $n, ['count' => number_format($n)]),
            },
            $n > 0 ? 'The oldest one came in '.Carbon::parse($open->oldest)->diffForHumans().'.' : 'What members report lands here.',
            chip: $n === null ? null : ($n > 0 ? ['wait', 'Needs you'] : ['ok', 'All clear']),
            rings: [['v' => Hero::short($n), 't' => 'waiting', 'c' => $n > 0 ? 'wait' : 'ok']]);
    }
}
