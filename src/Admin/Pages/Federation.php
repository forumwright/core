<?php

namespace Forumwright\Admin\Pages;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Forumwright\Admin\Concerns\ChangesTheSite;
use Forumwright\Admin\Concerns\MakesNewKeys;
use Forumwright\Admin\Hero;
use Forumwright\Federation\Bluesky;
use Forumwright\Federation\BlueskyStatus;
use Forumwright\Federation\Fed;
use Forumwright\Federation\Keys;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\Visible;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Support\Pro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * Federation: on or off, the community's handle, which servers it talks to (all but a block list, or only an allow
 * list), bridging the community to Bluesky, and who follows from where.
 *
 * @property-read Schema $form
 */
final class Federation extends Page implements HasSchemas
{
    use ChangesTheSite;
    use InteractsWithSchemas;
    use MakesNewKeys;

    protected string $view = 'forumwright::admin.federation';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'Federation';

    protected static ?string $title = 'Federation';

    protected static ?string $slug = 'federation';

    /** Reached from Networks, where the fediverse and Bluesky have their rows. */
    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(Settings $settings, Fed $fed): void
    {
        $this->form->fill([
            'enabled' => $fed->enabled(),
            'community_handle' => (string) $settings->get('federation.community_handle', ''),
            'mode' => $fed->mode(),
            'domains' => implode("\n", $fed->domains()),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $fed = app(Fed::class);

        return $schema->components([
            Section::make('The fediverse')->schema([
                Toggle::make('enabled')->label('Talk with the fediverse')->helperText('People on Mastodon can follow the community, its public groups and its members, and reply from there. Other services that speak ActivityPub should work too, but we haven’t tried them both ways yet. Members can opt out in their settings. Off: nothing goes out and nothing comes in.'),
                TextInput::make('community_handle')->label('The community’s handle')->prefix('@')->suffix('@'.$fed->host())->placeholder($fed->communityName())->helperText('Following it brings every new public discussion and group post. Letters, digits and _.')->regex('/^[a-z0-9_]{0,30}$/')->maxLength(30),
            ]),
            Section::make('Which servers')->schema([
                ToggleButtons::make('mode')->label('Talk with')->options(['block' => 'Every server except these', 'allow' => 'Only these servers'])->inline()->required(),
                Textarea::make('domains')->label('Servers')->rows(6)->helperText('One per line, like mastodon.social. A server covers its subdomains. Blocked servers can’t follow, reply or receive anything.'),
            ]),
        ])->statePath('data');
    }

    public function save(Settings $settings): void
    {
        $d = $this->form->getState();
        $was = [(bool) $settings->get('federation.enabled', false), $settings->get('federation.mode', 'block'), trim((string) $settings->get('federation.domains', ''))];
        $settings->set('federation.enabled', (bool) $d['enabled']);
        $settings->set('federation.community_handle', strtolower((string) ($d['community_handle'] ?? '')));
        $settings->set('federation.mode', $d['mode'] === 'allow' ? 'allow' : 'block');
        $settings->set('federation.domains', (string) ($d['domains'] ?? ''));
        if ($was[0] !== (bool) $d['enabled']) {
            $this->wrote($d['enabled'] ? 'site.federation_on' : 'site.federation_off');
        }
        $this->wrote([$was[1], $was[2]] === [$settings->get('federation.mode'), trim((string) ($d['domains'] ?? ''))] ? 'site.federation' : 'site.servers');
        Notification::make()->title('Saved.')->success()->send();
    }

    public function bridge(bool $on): void
    {
        try {
            app(Bluesky::class)->set(null, $on);
            $this->wrote('site.federation');
            Notification::make()->title($on ? 'Asked Bridgy Fed to bridge the community to Bluesky.' : 'Asked Bridgy Fed to stop bridging the community.')->success()->send();
        } catch (ValidationException $e) {
            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    /** Whether mentioning the community starts a discussion, and under which tag. No tag: off. */
    public function mentions(int $tag, Settings $settings): void
    {
        $settings->set('federation.mention_tag', isset($this->tags()[$tag]) ? $tag : 0);
        $this->wrote('site.federation');
        Notification::make()->title($tag === 0 ? 'Mentions no longer start discussions.' : 'Mentioning the community starts a discussion under '.($this->tags()[$tag] ?? '?').'.')->success()->send();
    }

    public function holdFirst(bool $on, Settings $settings): void
    {
        $settings->set('federation.mention_hold', $on);
        $this->wrote('site.federation');
        Notification::make()->title($on ? 'First messages wait for a moderator.' : 'First messages show up at once.')->success()->send();
    }

    /** @return array<int, string> the tags a guest can read (what starts elsewhere is public) and where a new member can start a discussion too */
    private function tags(): array
    {
        $access = app(TagAccess::class);

        return $access->visible(null)->filter(fn (Tag $t) => $access->openToStart($t))->mapWithKeys(fn (Tag $t) => [(int) $t->id => $t->name])->all();
    }

    /** Whether the community posts new discussions to Bluesky itself. */
    public function postAsCommunity(bool $on, Settings $settings): void
    {
        $settings->set('federation.bluesky_posts', $on);
        $this->wrote('site.federation');
        Notification::make()->title($on ? 'New public discussions will be posted to Bluesky by the community.' : 'The community no longer posts to Bluesky itself.')->success()->send();
    }

    /** Whether members' answers go to Bluesky through the community's account, once each of them said yes. */
    public function answerAsCommunity(bool $on, Settings $settings): void
    {
        $settings->set('federation.bluesky_answers', $on);
        $this->wrote('site.federation');
        Notification::make()->title($on ? 'Members are asked whether their answers may go to Bluesky.' : 'No more answers go to Bluesky through the community.')->success()->send();
    }

    /**
     * Our own copy of each post's picture (nothing is loaded from Bluesky): the discussion's first, by post id.
     *
     * @param  Collection<int, array<string, mixed>>  $posts
     * @return array<int, string>
     */
    private function pictures(Collection $posts): array
    {
        $ids = $posts->pluck('post')->filter()->unique()->all();

        return $ids === [] ? [] : Post::query()->with(['images', 'group'])->whereIn('id', $ids)->get()
            ->filter(fn (Post $p) => $p->images->isNotEmpty())->mapWithKeys(fn (Post $p) => [$p->id => $p->imageUrl($p->images->first()->id)])->all();
    }

    /**
     * What goes out to the fediverse and what comes back, for the panel at the top. The Bluesky bridge and the people
     * who come through it follow and reply like anyone else, but aren't on the fediverse: counted apart.
     *
     * @param  Builder<Post>  $mine  what whoever looks may read: a place can be closed after its posts went out
     * @return array<string, mixed>
     */
    private function fediverse(Builder $mine): array
    {
        $all = fn () => DB::table('fed_followers')->join('fed_remote_actors', 'fed_remote_actors.id', '=', 'fed_followers.remote_actor_id');
        $people = fn () => $all()->where('fed_remote_actors.domain', '!=', Bluesky::DOMAIN);
        $onBluesky = DB::table('fed_remote_actors')->select('user_id')->where('domain', Bluesky::DOMAIN)->whereNotNull('user_id');
        $answers = fn () => Reply::query()->whereNotNull('fed_object_hash')->whereNull('hidden_at')->where(fn ($q) => $q->whereNull('via')->orWhereIn('via', ['fediverse', 'bluesky']));
        $replies = fn () => $answers()->whereNotIn('user_id', $onBluesky);
        $who = DB::connection()->getQueryGrammar()->wrap('fed_followers.remote_actor_id');
        $shared = (clone $mine)->with('group')->whereNotNull('fed_reach')->whereNull('hidden_at')->latest('id')->limit(5)->get();
        $back = $replies()->whereIn('post_id', (clone $mine)->select('posts.id'))->with(['author', 'post.group'])->latest('id')->limit(5)->get();

        return [
            'sent' => Post::query()->whereNotNull('fed_reach')->count(),
            'followers' => $people()->distinct()->count('fed_followers.remote_actor_id'),
            'replies' => $replies()->count(),
            'bluesky' => [
                'followers' => $all()->where('fed_remote_actors.domain', Bluesky::DOMAIN)->where('fed_remote_actors.uri_hash', '!=', hash('sha256', Bluesky::BRIDGE))->distinct()->count('fed_followers.remote_actor_id'),
                'replies' => $answers()->whereIn('user_id', $onBluesky)->count(),
            ],
            'shared' => $shared,
            'answers' => $replies()->whereIn('post_id', $shared->modelKeys())
                ->selectRaw('post_id, count(*) as n')->groupBy('post_id')->pluck('n', 'post_id'),
            'back' => $back,
            'servers' => $people()->select('fed_remote_actors.domain', DB::raw("count(distinct {$who}) as n"))
                ->groupBy('fed_remote_actors.domain')->orderByDesc('n')->orderBy('fed_remote_actors.domain')->limit(8)->get(),
            'follow' => $people()->selectRaw('owner_type, count(*) as n')->groupBy('owner_type')->pluck('n', 'owner_type'),
        ];
    }

    /** @return array<string, mixed> */
    public function getViewData(): array
    {
        $fed = app(Fed::class);
        $bsky = app(Bluesky::class);
        $status = app(BlueskyStatus::class);
        $there = $status->account(null);

        $handle = '@'.$fed->communityName().'@'.$fed->host();
        $me = auth()->user();
        $mine = app(Visible::class)->for($me instanceof User ? $me : null, mutes: false)['posts'];
        $fedi = $this->fediverse($mine);
        $counts = $status->counts();
        $bridged = $bsky->bridged(null);

        return [
            'silent' => $silent = $fed->enabled() && ! app(Keys::class)->readable(),
            'hero' => $silent ? $this->silentHero() : $this->hero($handle, $fed->enabled(), $fedi), 'bskyHero' => $bridged ? $this->bskyHero('@'.$bsky->handleFor(null), $counts, $there) : null,
            'handle' => $handle,
            'bridged' => $bridged, 'bskyHandle' => $bsky->handleFor(null),
            'pictures' => $there === null ? [] : $this->pictures($there->posts),
            'there' => $there, 'counts' => $counts, 'missing' => $there ? $status->missing(mine: $mine) : collect(),
            'posting' => (bool) app(Settings::class)->get('federation.bluesky_posts', false),
            'answering' => (bool) app(Settings::class)->get('federation.bluesky_answers', false),
            'membersThere' => DB::table('fed_bluesky_accounts')->where('owner_id', '!=', 0)->whereNotNull('confirmed_at')->count(),
            'membersAsked' => User::query()->active()->whereNotNull('fed_bluesky_at')->count(),
            'members' => User::query()->active()->fromHere()->count(),
            'tags' => $tags = $this->tags(), 'mentionTag' => isset($tags[$tag = (int) app(Settings::class)->get('federation.mention_tag', 0)]) ? $tag : 0, 'holds' => (bool) app(Settings::class)->get('federation.mention_hold', true),
            'on' => $fed->enabled(), 'fedi' => $fedi, 'pro' => app(Pro::class)->active(),
        ];
    }

    /** Every post would leave unsigned, and other servers turn those away: so none leaves. */
    private function silentHero(): Hero
    {
        return new Hero('reach', new HtmlString(self::FEDIVERSE), 'Nothing goes out', 'The old key can’t be read, so other servers couldn’t tell that a post is really yours. What to do is right below.', ['wait', 'Needs you']);
    }

    /** @param  array<string, mixed>  $fedi */
    private function hero(string $handle, bool $on, array $fedi): Hero
    {
        $ring = fn (int $n, string $one, string $many, bool $good = false) => ['v' => Hero::short($n), 't' => $n === 1 ? $one : $many] + ($n === 0 ? ['c' => 'off'] : ($good ? ['c' => 'ok'] : []));

        return new Hero('reach', new HtmlString(self::FEDIVERSE), $on ? 'On the fediverse' : 'Only on this site',
            $on ? new HtmlString('People find you as <bdi dir="ltr">'.e($handle).'</bdi>.') : 'Turn it on and people on Mastodon and other sites can follow along.',
            ! $on ? ['off', 'Off'] : ($fedi['followers'] > 0 ? ['ok', 'Working'] : ['off', 'On, no followers yet']), [
                $ring($fedi['sent'], 'post shared', 'posts shared'),
                $ring($fedi['followers'], 'follower elsewhere', 'followers elsewhere'),
                $ring($fedi['replies'], 'reply came back', 'replies came back', true),
            ]);
    }

    /** @param  array{sent: int, reached: int, seen: int}  $counts */
    private function bskyHero(string $handle, array $counts, ?object $there): Hero
    {
        $working = $counts['seen'] > 0 || $there?->posts->isNotEmpty();

        return new Hero('reach', new HtmlString(self::BLUESKY), $working || $there?->on ? 'On Bluesky' : 'On its way to Bluesky', new HtmlString(($working || $there?->on ? 'People there find you as ' : 'People there will find you as ').'<bdi dir="ltr">'.e($handle).'</bdi>.'),
            $working ? ['ok', 'Working'] : ['wait', $there?->on ? 'Nothing showing yet' : 'Waiting for the bridge'], [
                ['v' => Hero::short($counts['sent']), 't' => 'sent from here'],
                ['v' => Hero::short($counts['reached']), 't' => 'reached the bridge'],
                ['v' => Hero::short($counts['seen']), 'c' => $counts['seen'] > 0 ? 'ok' : 'wait', 't' => 'on Bluesky'],
            ]);
    }

    private const FEDIVERSE = '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 4.2 4.4 9.7l2.9 8.9h9.4l2.9-8.9z"/><path d="M12 4.2 7.3 18.6 19.6 9.7H4.4l12.3 8.9z" stroke-width="1.1"/><g fill="currentColor" stroke="none"><circle cx="12" cy="4.2" r="2.3"/><circle cx="4.4" cy="9.7" r="2.3"/><circle cx="19.6" cy="9.7" r="2.3"/><circle cx="7.3" cy="18.6" r="2.3"/><circle cx="16.7" cy="18.6" r="2.3"/></g></svg>';

    private const BLUESKY = '<svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor"><path d="M12 10.8c-1.1-2.1-4-6-6.7-7.9C2.7 1 1.7 1.4 1.1 1.7.3 2 .2 3.2.2 3.9c0 .7.4 5.6.6 6.4.8 2.7 3.6 3.6 6.2 3.3-3.8.6-7.2 2-2.8 6.9 4.9 5 6.7-1.1 7.6-4.2.9 3.1 2 9 7.5 4.2 4.2-4.2 1.1-6.3-2.7-6.9 2.6.3 5.5-.6 6.2-3.3.3-.8.6-5.7.6-6.4 0-.7-.1-1.9-.9-2.2-.7-.3-1.6-.6-4.2 1.2-2.8 1.9-5.7 5.8-6.8 7.9z"/></svg>';
}
