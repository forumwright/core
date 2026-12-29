<?php

namespace Forumwright\Menu;

use Forumwright\Access\AccessResolver;
use Forumwright\Access\HasPermissionScope;
use Forumwright\Door\Door;
use Forumwright\Models\Course;
use Forumwright\Models\Group;
use Forumwright\Models\KbSection;
use Forumwright\Models\Page;
use Forumwright\Models\Tag;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What a menu's links lead to, looked up when one of them changes and kept with the link, so that drawing the menu asks
 * the database nothing: its name, its address, one line about it, and what decides who may open it.
 *
 * @phpstan-type Fact array{name?: string, slug?: string, about?: string, guest?: bool, places?: list<int>, private?: bool, unnamed?: bool, for?: string, gone?: 'off'|'deleted'}
 */
final class Things
{
    /** The kinds that are kept, each with its route, the kind of place its rules are for, and its icon. A page has its own way. */
    public const KINDS = ['page' => [null, null, 'page'], 'tag' => ['forumwright.tags.show', 'tag', 'tag'], 'group' => ['forumwright.groups.show', 'group', 'users'], 'course' => ['forumwright.courses.show', null, 'cap'], 'section' => ['forumwright.kb.section', 'kb_section', 'handbook']];

    /** What of each is kept, by its columns: when one of them changes, it's looked up again. Written past the model, nobody hears of it (MenusTest finds that). */
    public const TOLD = [
        Tag::class => ['tag', ['name', 'slug', 'description', 'parent_id', 'own_permissions', 'moving_to']], Group::class => ['group', ['name', 'slug', 'tagline', 'visibility']],
        Course::class => ['course', ['title', 'slug', 'pitch', 'status']], KbSection::class => ['section', ['name', 'slug', 'description', 'parent_id']],
    ];

    public function __construct(private readonly AccessResolver $access) {}

    /**
     * One query for each kind among them, however many there are.
     *
     * @param  list<string>  $links  tag:4, page:12 …
     * @return array<string, Fact> by link; without the ones that are gone for good
     */
    public function look(array $links): array
    {
        $ids = [];
        foreach ($links as $link) {
            [$kind, $id] = explode(':', $link, 2) + [1 => ''];
            if (isset(self::KINDS[$kind])) {
                $ids[$kind][] = (int) $id;
            }
        }
        $facts = [];
        foreach ($ids as $kind => $some) {
            $some = array_values(array_unique($some));
            $found = match ($kind) {
                'page' => $this->pages($some), 'tag' => $this->tags($some), 'group' => $this->groups($some), 'course' => $this->courses($some), 'section' => $this->sections($some),
            };
            foreach ($found as $id => $fact) {
                $facts[$kind.':'.$id] = array_filter($fact, fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);
            }
        }

        return $facts;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function pages(array $ids): array
    {
        return Page::query()->whereIn('id', $ids)->where('kind', '<>', Page::HOME)->get(['id', 'kind', 'slug', 'title', 'menu_name', 'audience', 'group_id', 'published_at'])->mapWithKeys(fn (Page $p): array => [$p->id => [
            'name' => $p->menu_name ?? $p->title, 'slug' => $p->slug, 'for' => $p->audience === 'group' ? 'group:'.$p->group_id : $p->audience,
            'guest' => $p->audience === 'everyone', 'gone' => $p->isLive() && $p->slug !== null ? null : 'off',
        ]])->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function tags(array $ids): array
    {
        /** @var Collection<int, Tag> $all */
        $all = Tag::query()->get(['id', 'parent_id', 'own_permissions', 'name', 'slug', 'description', 'moving_to'])->keyBy('id'); // a tag may go by the rules of one above it

        return $all->intersectByKeys(array_flip($ids))->map(function (Tag $t) use ($all): array {
            $place = $t->ruledBy($all);

            return ['name' => $t->name, 'slug' => $t->slug, 'about' => self::line($t->description), 'places' => [$place->id], 'guest' => $this->visitorMay($place), 'gone' => $t->moving_to === null ? null : 'off'];
        })->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function groups(array $ids): array
    {
        return Group::query()->whereIn('id', $ids)->whereNull('course_id')->get(['id', 'name', 'slug', 'tagline', 'visibility'])->mapWithKeys(fn (Group $g): array => [$g->id => [
            'name' => $g->name, 'slug' => $g->slug, 'about' => self::line($g->tagline), 'places' => [$g->id], 'private' => $g->isPrivate() ?: null, 'guest' => ! $g->isPrivate() && $this->visitorMay($g),
        ]])->all();
    }

    /**
     * Published ones are open to everybody. One that was taken down stays with its students, who find it under Courses.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function courses(array $ids): array
    {
        return Course::query()->whereIn('id', $ids)->get(['id', 'title', 'slug', 'pitch', 'status'])->mapWithKeys(fn (Course $c): array => [$c->id => [
            'name' => $c->title, 'slug' => $c->slug, 'about' => self::line($c->pitch), 'guest' => $c->isPublished(), 'gone' => $c->isPublished() ? null : 'off',
        ]])->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function sections(array $ids): array
    {
        $all = KbSection::query()->get(['id', 'parent_id', 'name', 'slug', 'description'])->keyBy('id');

        return $all->intersectByKeys(array_flip($ids))->map(function (KbSection $s) use ($all): array {
            $above = $s->parent_id === null ? null : $all->get($s->parent_id);
            $places = $above === null ? [$s] : [$s, $above]; // never more open than the one it's in

            return ['name' => $s->name, 'slug' => $s->slug, 'about' => self::line($s->description), 'places' => array_map(fn (KbSection $p): int => $p->id, $places),
                'guest' => array_filter($places, fn (KbSection $p): bool => ! $this->visitorMay($p)) === []];
        })->all();
    }

    /** When the community is open: this answer is kept. While it's closed, visitors see no menu at all. */
    private function visitorMay(HasPermissionScope $place): bool
    {
        return app(Door::class)->asIfOpen(fn (): bool => $this->access->can(null, 'forum.view', $place));
    }

    private static function line(?string $words): string
    {
        return Str::limit(Str::squish((string) $words), 80, '…', preserveWords: true);
    }
}
