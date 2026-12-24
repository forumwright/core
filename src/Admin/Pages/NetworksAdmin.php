<?php

namespace Forumwright\Admin\Pages;

use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Hero;
use Forumwright\Federation\Bluesky;
use Forumwright\Federation\Fed;
use Forumwright\Networks\Networks;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Networks: where the community's discussions go and come back from, what each network allows, and connecting one. */
final class NetworksAdmin extends Page
{
    use ChangesTheSite;

    protected string $view = 'forumwright::admin.networks';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'Networks';

    protected static ?string $title = 'Networks';

    protected static ?string $slug = 'networks';

    /** @return list<string> lit in the menu while one of them is being set up too */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [self::getRouteName(), self::getRouteName().'.*'];
    }

    protected static ?int $navigationSort = 92;

    private const COLUMNS = ['Discussions go out', 'Replies come back', 'Answers go out', 'Can start one here'];

    private const TEXTS = [
        'discord' => 'Each message shows the member’s own name and picture there. Edits and deletions follow both ways. {look}',
        'telegram' => 'Every discussion gets its own topic in your Telegram group. Edits follow both ways. Telegram doesn’t tell us when someone deletes a message there, so moderators remove it here. After 48 hours our own copies are blanked instead of deleted.',
        'fediverse' => 'Mastodon and other services that speak ActivityPub. People there can follow your community, its groups and its members, and answer from where they are. Edits follow both ways, and mentioning your community can start a discussion.',
        'bluesky' => 'Through Bridgy Fed. Members who are on Bluesky answer there too. Bluesky allows one edit in the first 5 minutes.',
        'facebook' => 'Answers from here appear as your Page. Comments need your Facebook app switched to live, which the setup walks you through. Visitors’ posts on your Page can start a discussion.',
        'instagram' => 'Only discussions with a picture can go out, and captions can’t be changed later. Answers appear as your account.',
        'threads' => 'We still have to test replies with a real account. Posts can’t be edited there, only deleted. Mentioning your account can start a discussion.',
        'x' => 'X charges for each post and each reply we read. You see the price and set a limit before it’s switched on. X only lets us answer people who mentioned you.',
        'linkedin' => 'LinkedIn only lets us post. What people answer there stays there.',
    ];

    /** The same as on a network's own page: the owner, with Pro. */
    private function mayTurn(): bool
    {
        return BackupsAdmin::canAccess() && app(Pro::class)->has('networks');
    }

    /**
     * Another direction for one pair of a network, or for all of them.
     *
     * @param  bool  $sure  they differ, and the owner said to set them all alike
     */
    public function direct(string $network, string $way, ?int $pair = null, bool $sure = false): void
    {
        abort_unless($this->mayTurn(), 403); // each call comes on its own: the page's check was a while ago
        $networks = app(Networks::class);
        $pairs = $networks->pairs()[$network] ?? [];
        $one = $pair === null ? null : collect($pairs)->firstWhere('id', $pair);
        abort_if(! isset(Networks::WAYS[$way]), 404);
        if ($pairs === [] || ($pair !== null && $one === null)) {
            Notification::make()->title('That was changed somewhere else meanwhile. This is how it is now.')->warning()->send();

            return;
        }
        if ($pair === null && ! $sure && count(array_unique(array_column($pairs, 'way'))) > 1) {
            Notification::make()->title('Nothing was changed: they differ since you opened this page. Pick again.')->warning()->send();

            return;
        }
        $networks->turn($network, $way, $pair);
        Notification::make()->title(($one === null ? Networks::name($network) : $one['tag'].' on '.Networks::name($network)).match ($way) {
            'out' => ' only goes out now.', 'in' => ' only comes in now.', default => ' goes both ways now.',
        })->success()->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $networks = app(Networks::class);
        $on = array_fill_keys($networks->asking(), true);
        if (app(Fed::class)->enabled()) {
            $on += ['fediverse' => true] + (app(Bluesky::class)->bridged(null) || DB::table('users')->whereNotNull('fed_bluesky_at')->exists() ? ['bluesky' => true] : []);
        }
        $counts = Cache::remember('fw:networks:month', 300, fn (): array => $this->counts());
        $pro = app(Pro::class)->has('networks');
        $live = Cache::has(Networks::LIVE);
        $rows = [];
        foreach (Networks::ALL as $key => $n) {
            $setup = 'pro.networks.'.$key;
            $rows[] = ['key' => $key, 'name' => $n['name'], 'pro' => $n['pro'], 'allows' => str_split($n['allows']), 'text' => str_replace('{look}', $live ? 'Your site looks at Discord every few seconds while people talk, and once a minute when it’s quiet.' : 'Your site looks at Discord once a minute, so nothing extra has to run on your host.', self::TEXTS[$key]), 'on' => isset($on[$key]),
                'url' => match (true) {
                    ! $n['pro'] => Federation::getUrl(),
                    ! Route::has($setup) => null, // not in this version yet
                    ! $pro => ProLicense::getUrl(),
                    default => route($setup),
                }];
        }
        $name = (string) app(Settings::class)->get('site.name', config('app.name'));

        $troubles = $networks->troubles();
        $ways = $networks->directions();
        $connected = array_column(array_filter($rows, fn (array $r) => $r['on']), 'key');
        $order = Networks::sorted($connected);
        usort($order, fn (string $a, string $b) => isset($troubles[$b]) <=> isset($troubles[$a])); // what needs the owner is never hidden in "+2"
        $total = array_sum($counts['in']);

        return [
            'hero' => $this->hero($order, array_values(array_filter($order, fn (string $n) => isset($troubles[$n]))), $total, array_diff(array_intersect_key($ways, array_flip($order)), ['both']) === []),
            'live' => array_map(fn (string $n) => ['key' => $n, 'name' => Networks::name($n), 'way' => $ways[$n] ?? 'both', 'trouble' => isset($troubles[$n]), 'out' => $counts['out'][$n] ?? 0, 'back' => $counts['in'][$n] ?? 0], $order),
            'ways' => array_combine($order, array_map(fn (string $n) => $this->says($ways[$n] ?? 'both', $counts['out'][$n] ?? 0, $counts['in'][$n] ?? 0, isset($troubles[$n])), $order)),
            'pairs' => $networks->pairs(), 'may' => $this->mayTurn(), 'troubles' => $troubles, 'rows' => $rows, 'columns' => self::COLUMNS,
            'pace' => ['live' => $live, 'worker' => Networks::hasWorker()],
            'initials' => Str::upper(implode('', array_map(fn (string $w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', trim($name)) ?: ['F'], 0, 2)))),
        ];
    }

    /**
     * @param  list<string>  $on
     * @param  list<string>  $broken
     */
    private function hero(array $on, array $broken, int $total, bool $bothWays): Hero
    {
        $came = match ($total) {
            0 => 'No replies came in from outside this month yet.',
            1 => '1 reply came in from outside this month.',
            default => number_format($total).' replies came in from outside this month.',
        };
        $names = fn (array $n, string $many) => count($n) === 1 ? Networks::name($n[0]) : count($n).' '.$many;

        return match (true) {
            $on === [] => new Hero('idle', 'globe-alt', 'No network is connected', 'Connect one below, and discussions go out to it while the answers come back here.', ['off', 'Nothing connected']),
            $broken !== [] => new Hero('needs', 'globe-alt', $names($broken, 'networks').(count($broken) === 1 ? ' needs you' : ' need you'), $came, ['wait', 'Needs you']),
            default => new Hero('reach', 'globe-alt', ($bothWays ? 'Open both ways on ' : 'Connected to ').$names($on, 'networks'), $came, ['ok', 'Working']),
        };
    }

    /** What the list says under a network's name. The numbers (.fwn-n) only show there while the band has no room for them. */
    private function says(string $way, int $out, int $back, bool $trouble): HtmlString
    {
        $there = '<span><i class="is-o"></i>'.number_format($out).' out';
        $here = '<span><i class="is-i"></i>'.number_format($back).' back</span>';

        return new HtmlString(($trouble ? 'Needs you ' : '').match ($way) {
            'out' => '<bdi class="fwn-n">'.$there.'</span></bdi>',
            'in' => '<bdi class="fwn-n">'.$here.'</bdi>',
            'none' => 'Nothing is picked to go there yet',
            default => '<bdi class="fwn-n">'.$there.',</span> '.$here.'</bdi>',
        });
    }

    /** @return array{out: array<string, int>, in: array<string, int>} this month, looked up every five minutes at most */
    private function counts(): array
    {
        $since = now()->startOfMonth();
        $in = DB::table('replies')->where('created_at', '>=', $since)->whereNotNull('via')->whereNull('hidden_at')->groupBy('via')->selectRaw('via, count(*) as n')->pluck('n', 'via')->map(fn ($n) => (int) $n)->all();
        $out = app(Networks::class)->out($since);
        $out['fediverse'] = DB::table('fed_notes')->join('posts', 'posts.id', '=', 'fed_notes.note_id')->where('fed_notes.type', 'p')->whereNull('fed_notes.taken_at')->where('posts.created_at', '>=', $since)->count();
        $out['bluesky'] = DB::table('fed_bluesky_posts')->where('sent_at', '>=', $since)->count();

        return ['out' => $out, 'in' => $in];
    }
}
