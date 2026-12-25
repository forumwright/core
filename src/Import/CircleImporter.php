<?php

namespace Forumwright\Import;

use Forumwright\Content\RichText;
use Forumwright\Courses\Courses;
use Forumwright\Courses\Video;
use Forumwright\Models\Course;
use Forumwright\Models\CourseLesson;
use Forumwright\Models\CourseModule;
use Forumwright\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Circle, through its Admin API v2 (Business plan and up): members, space groups and spaces as tags, posts with
 * their comments (replies nested), avatars, and course spaces as courses (sections become
 * modules, lessons come with their text and video, the space's members are enrolled). Circle has no list of likes
 * or of lesson progress, and its passwords can't leave it: members set theirs from the invite email.
 */
final class CircleImporter extends ForumImporter
{
    public const SOURCE = 'circle';

    /** Circle's API has no list of likes, best answers or polls, so those stages aren't run. */
    public const STAGES = ['users', 'staff', 'tags', 'discussions', 'replies', 'counts', 'avatars', 'courses'];

    /** Pages read per step: 5 × 100 records. */
    private const PAGES = 5;

    /** Space groups share the tag map with spaces: their ids move out of the way. */
    private const GROUP_OFFSET = 1_000_000_000_000;

    private CircleApi $api;

    /** @var list<array<string, mixed>>|null */
    private ?array $groups = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $spaces = null;

    /** @var array{?bool}|null whether the whole community is private, once asked */
    private ?array $private = null;

    /** @var array<string, bool> */
    private array $hasMore = [];

    /** @param array<string, mixed> $options */
    public function __construct(Connection $old, array $options = [])
    {
        parent::__construct($old, $options);
        $this->api = $options['api'] ?? new CircleApi((string) ($options['token'] ?? ''));
    }

    public function survey(): array
    {
        $n = fn (string $path, array $q = []) => $this->api->page($path, 1, $q, 1)['count'];

        return [
            'members' => $n('community_members', ['status' => 'all']),
            'spaces' => $n('spaces'),
            'posts' => $n('posts'),
            'comments' => $n('comments'),
            'courses' => $n('spaces', ['space_type' => 'course']),
        ];
    }

    protected function more(string $stage, int $n): bool
    {
        return $this->hasMore[$stage] ?? false;
    }

    protected function areas(): array
    {
        $areas = [];
        foreach ($this->groups() as $g) {
            $areas[self::GROUP_OFFSET + (int) $g['id']] = ['name' => (string) $g['name'], 'parent' => null];
        }
        foreach ($this->spaces() as $s) {
            $areas[(int) $s['id']] = ['name' => (string) $s['name'], 'parent' => isset($s['space_group']['id']) ? self::GROUP_OFFSET + (int) $s['space_group']['id'] : null];
        }

        return $areas;
    }

    /** The community has to be public, and nothing may hide the space or its group from people who aren't in it. What Circle doesn't say is a No. */
    protected function openAreas(): array
    {
        if ($this->isPrivate() !== false) {
            return [];
        }
        $open = [];
        foreach ($this->groups() as $g) {
            if (($g['is_hidden_from_non_members'] ?? null) === false) {
                $open[] = self::GROUP_OFFSET + (int) $g['id'];
            }
        }
        foreach ($this->spaces() as $s) {
            if (($s['is_private'] ?? null) === false && ($s['is_hidden'] ?? null) === false && ($s['is_hidden_from_non_members'] ?? null) === false) {
                $open[] = (int) $s['id'];
            }
        }

        return $open;
    }

    protected function discussionsIn(int $area): iterable
    {
        return $area > 0 && $area < self::GROUP_OFFSET ? array_map(fn (array $p) => (int) $p['id'], $this->all('posts', ['space_id' => $area, 'status' => 'published'])) : [];
    }

    /** @return list<array<string, mixed>> */
    private function groups(): array
    {
        return $this->groups ??= $this->all('space_groups');
    }

    /** @return list<array<string, mixed>> those with discussions: courses become courses, and chat rooms have no threads */
    private function spaces(): array
    {
        return $this->spaces ??= array_values(array_filter($this->all('spaces'), fn (array $s) => ! in_array($s['space_type'] ?? 'basic', ['course', 'chat'], true)));
    }

    protected function users(): int
    {
        $avatars = (array) Cache::get($this->key('avatars'), []);

        return $this->pages('users', 'community_members', ['status' => 'all'], function (array $m) use (&$avatars): void {
            $email = (string) ($m['email'] ?? '');
            $name = trim((string) ($m['name'] ?? '')) ?: trim(($m['first_name'] ?? '').' '.($m['last_name'] ?? ''));
            $this->member((int) $m['id'], [
                'username' => $name !== '' ? $name : (string) strtok($email, '@'), 'name' => $name ?: null, 'email' => $email,
                'verified' => true, 'created_at' => $this->date($m['created_at'] ?? null), 'last_seen_at' => $this->date($m['last_seen_at'] ?? null),
            ]);
            if (is_string($m['avatar_url'] ?? null) && $m['avatar_url'] !== '') {
                $avatars[(int) $m['id']] = $m['avatar_url'];
            }
        }, fn () => Cache::put($this->key('avatars'), $avatars, now()->addDays(7)));
    }

    public function privateAsAWhole(): bool
    {
        return $this->isPrivate() === true;
    }

    /** What Circle says about the whole community; null when it doesn't. */
    private function isPrivate(): ?bool
    {
        if ($this->private === null) {
            try {
                $private = $this->api->get('community')['is_private'] ?? null;
            } catch (RuntimeException $e) {
                if (! in_array($e->getCode(), [403, 404], true)) {
                    throw $e; // Circle is busy or away: ask again later, rather than close everything for good
                }
                $private = null; // this token may not see it: then it can't be told
            }
            $this->private = [is_bool($private) ? $private : null];
        }

        return $this->private[0];
    }

    /** Nobody gets a role by themselves: Circle doesn't list community admins, and its moderators look after one space group. */
    protected function staff(): int
    {
        return 0;
    }

    protected function partStaff(): array
    {
        $out = [];
        foreach ($this->groups() as $g) {
            foreach ((array) ($g['moderator_community_member_ids'] ?? []) as $id) {
                $out[(int) $id] = ['admin' => false, 'areas' => [...$out[(int) $id]['areas'] ?? [], self::GROUP_OFFSET + (int) $g['id']]];
            }
        }

        return $out;
    }

    protected function tags(): int
    {
        $n = 0;
        foreach ($this->groups() as $i => $g) {
            $this->tag(self::GROUP_OFFSET + (int) $g['id'], (string) $g['name'], null, null, null, $i, (string) ($g['slug'] ?? ''));
            $n++;
        }
        foreach ($this->spaces() as $i => $s) {
            $group = isset($s['space_group']['id']) ? self::GROUP_OFFSET + (int) $s['space_group']['id'] : null;
            $this->tag((int) $s['id'], (string) $s['name'], $group, null, null, $i, (string) ($s['slug'] ?? ''));
            $n++;
        }

        return $n;
    }

    protected function discussions(): int
    {
        $authors = $this->authors();

        return $this->pages('discussions', 'posts', ['status' => 'published'], function (array $p) use ($authors): void {
            $space = (int) ($p['space_id'] ?? 0);
            if ($this->target('tag', $space) === null) {
                return; // a course or chat space's post
            }
            $body = (string) ($p['body']['body'] ?? '');
            $at = $this->date($p['published_at'] ?? $p['created_at'] ?? null);
            $this->discussion((int) $p['id'], [
                'title' => trim((string) ($p['name'] ?? '')) ?: mb_substr(trim(strip_tags($body)), 0, 80) ?: 'Untitled',
                'user' => $authors[mb_strtolower((string) ($p['user_email'] ?? ''))] ?? 0,
                'body' => $this->html(RichText::clean($body)), 'created_at' => $at, 'last_at' => $at, 'pinned' => (bool) ($p['is_pinned'] ?? false),
            ], [$space]);
        });
    }

    /** Comments with their nested replies; a reply keeps its parent when that comment came over. */
    protected function replies(): int
    {
        $authors = $this->authors();
        $add = function (array $c) use (&$add, $authors): void {
            $post = $this->target('discussion', (int) ($c['post']['id'] ?? 0));
            if ($post !== null && $this->target('reply', (int) $c['id']) === null) {
                $this->reply((int) $c['id'], $post, [
                    'user' => $authors[mb_strtolower((string) ($c['user']['email'] ?? ''))] ?? 0,
                    'body' => $this->html(RichText::clean((string) ($c['body']['body'] ?? ''))), 'created_at' => $this->date($c['created_at'] ?? null),
                ]);
                $parent = isset($c['parent_comment_id']) ? $this->target('reply', (int) $c['parent_comment_id']) : null;
                if ($parent !== null && ($id = $this->target('reply', (int) $c['id'])) !== null) {
                    DB::table('replies')->where('id', $id)->update(['parent_id' => $parent]);
                    DB::table('replies')->where('id', $parent)->increment('children_count');
                }
            }
            foreach ((array) ($c['replies'] ?? []) as $r) {
                if (is_array($r)) {
                    $add($r + ['post' => $c['post'] ?? [], 'parent_comment_id' => $r['parent_comment_id'] ?? $c['id']]);
                }
            }
        };

        return $this->pages('replies', 'comments', [], $add);
    }

    protected function likes(): int
    {
        return 0; // Circle's API has no list of likes (only counts)
    }

    protected function answers(): int
    {
        return 0;
    }

    protected function polls(): int
    {
        return 0;
    }

    protected function avatars(): int
    {
        $n = 0;
        foreach ((array) Cache::get($this->key('avatars'), []) as $old => $url) {
            $this->avatarFrom((int) $old, (string) $url);
            $n++;
        }
        $this->hasMore['avatars'] = false;

        return $n;
    }

    /** Course spaces: sections → modules, lessons with text and video, and the space's members enrolled. */
    protected function extra(string $stage): int
    {
        if ($stage !== 'courses') {
            return 0;
        }
        $owner = User::query()->find((int) ($this->options['owner_id'] ?? 0));
        if ($owner === null) {
            return 0;
        }
        $courses = app(Courses::class);
        $n = 0;
        foreach ($this->all('spaces', ['space_type' => 'course']) as $space) {
            $courseId = $this->target('course', (int) $space['id']);
            if ($courseId === null) {
                $course = $courses->create($owner, ['title' => mb_substr((string) $space['name'], 0, 120)]);
                CourseModule::query()->where('course_id', $course->id)->delete(); // the starter module: Circle's sections replace it
                $this->remember('course', (int) $space['id'], $course->id);
                $n++;
            } else {
                $course = Course::query()->find($courseId);
                if ($course === null) {
                    continue; // deleted here since: an import run again doesn't bring it back
                }
            }
            foreach ($this->all('course_sections', ['space_id' => $space['id']]) as $si => $section) {
                $moduleId = $this->target('module', (int) $section['id']) ?? $this->rememberNew('module', (int) $section['id'],
                    CourseModule::query()->create(['course_id' => $course->id, 'title' => mb_substr((string) $section['name'], 0, 120), 'position' => $si])->id);
                foreach ($this->all('course_lessons', ['space_id' => $space['id'], 'section_id' => $section['id']]) as $li => $l) {
                    if ($this->target('lesson', (int) $l['id']) !== null) {
                        continue;
                    }
                    $html = (string) ($l['body_html'] ?? '');
                    $video = $this->videoLink($l['featured_media'] ?? null, $html);
                    $lesson = CourseLesson::query()->create([
                        'course_id' => $course->id, 'module_id' => $moduleId, 'title' => mb_substr((string) $l['name'], 0, 160), 'position' => $li,
                        'body' => RichText::clean($html), 'video_kind' => $video ? 'embed' : 'none', 'video_url' => $video,
                        'status' => ($l['status'] ?? 'published') === 'published' ? 'published' : 'draft',
                    ]);
                    $this->remember('lesson', (int) $l['id'], $lesson->id);
                    $this->tally['lessons'] = ($this->tally['lessons'] ?? 0) + 1;
                }
            }
            // Who was taking it: the course space's members, enrolled as "imported" (free: payments can't move). Only those
            // with no enrollment yet, so a catch-up run never gives back access the owner has since removed.
            foreach ($this->all('space_members', ['space_id' => $space['id'], 'status' => 'active']) as $sm) {
                $uid = $this->target('user', (int) ($sm['community_member_id'] ?? 0));
                if ($uid !== null && ($u = User::query()->find($uid)) !== null && $courses->enrollment($u, $course) === null) {
                    $courses->enroll($u, $course, 'import');
                    $this->tally['enrollments'] = ($this->tally['enrollments'] ?? 0) + 1;
                }
            }
            $courses->recount($course);
        }
        $this->hasMore['courses'] = false;

        return $n;
    }

    /** A video link Forumwright can play: from the lesson's featured media, else an embed in its text. */
    private function videoLink(mixed $media, string $html): ?string
    {
        $candidates = [];
        $media = is_array($media) ? $media : [];
        array_walk_recursive($media, function ($v, $k) use (&$candidates): void {
            if (is_string($v) && str_starts_with($v, 'http')) {
                $candidates[] = $v;
            }
        });
        if (preg_match_all('#<iframe[^>]+src="([^"]+)"#i', $html, $m)) {
            array_push($candidates, ...$m[1]);
        }
        foreach ($candidates as $url) {
            if (Video::embed(html_entity_decode($url)) !== null) {
                return html_entity_decode($url);
            }
        }

        return null;
    }

    /**
     * Reads up to PAGES pages of a list from where the last step stopped, handing each record to $each.
     *
     * @param  array<string, mixed>  $query
     */
    private function pages(string $stage, string $path, array $query, \Closure $each, ?\Closure $after = null): int
    {
        $page = (int) Cache::get($this->key('page.'.$stage), 1);
        $n = 0;
        $more = true;
        for ($i = 0; $i < self::PAGES && $more; $i++, $page++) {
            $res = $this->api->page($path, $page, $query);
            foreach ($res['records'] as $r) {
                $each($r);
                $n++;
            }
            $more = $res['more'];
            Cache::put($this->key('page.'.$stage), $page + 1, now()->addDays(7));
        }
        if ($after) {
            $after();
        }
        $this->hasMore[$stage] = $more;

        return $n;
    }

    /**
     * Every record of a short list (space groups, spaces, a course's sections and lessons).
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function all(string $path, array $query = []): array
    {
        $out = [];
        for ($page = 1; $page <= 50; $page++) {
            $res = $this->api->page($path, $page, $query);
            array_push($out, ...$res['records']);
            if (! $res['more']) {
                break;
            }
        }

        return $out;
    }

    /** @return array<string, int> lowercased email => old (Circle) member id, for authors. */
    private function authors(): array
    {
        $ours = DB::table('import_map')->join('users', 'users.id', '=', 'import_map.target_id')
            ->where('import_map.source', self::SOURCE)->where('import_map.kind', 'user')->pluck('import_map.source_id', 'users.email');

        return $ours->mapWithKeys(fn ($old, $email) => [mb_strtolower((string) $email) => (int) $old])->all();
    }

    private function rememberNew(string $kind, int $old, int $new): int
    {
        $this->remember($kind, $old, $new);

        return $new;
    }

    /** This run's own cache keys, so starting over starts from page one. */
    private function key(string $what): string
    {
        return 'forumwright:import:circle:'.(self::status()['started_at'] ?? 'run').':'.$what;
    }

    private function date(mixed $v): ?Carbon
    {
        return is_string($v) && $v !== '' ? Carbon::parse($v) : null;
    }
}
