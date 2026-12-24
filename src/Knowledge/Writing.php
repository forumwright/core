<?php

namespace Forumwright\Knowledge;

use Forumwright\Access\AuditLog;
use Forumwright\Content\ArticleText;
use Forumwright\Content\InlineImages;
use Forumwright\Models\KbArticle;
use Forumwright\Models\KbVersion;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Everything that changes an article. A draft is saved beside what readers see and never makes a version; publishing puts
 * the draft in its place and keeps a version. The article passed in is how the writer last saw it: when someone else has
 * saved since (its draft_rev went up), nothing is changed and Conflict is thrown.
 */
final class Writing
{
    /** How many versions the free edition shows. Older ones are kept, so nothing is lost for whoever moves to Pro. */
    public const VERSIONS = 10;

    public function __construct(
        private readonly Connection $db,
        private readonly Articles $articles,
        private readonly Checked $checked,
        private readonly InlineImages $images,
        private readonly Sections $sections,
        private readonly AuditLog $log,
    ) {}

    /** @param array<string, mixed> $text */
    public function start(User $by, array $text): KbArticle
    {
        $section = (int) ($text['section_id'] ?? 0);
        if (! $this->articles->writable($by)->has($section)) {
            throw new AuthorizationException;
        }
        $article = $this->db->transaction(function () use ($by, $section, $text): KbArticle {
            $article = KbArticle::query()->create(['section_id' => $section, 'user_id' => $by->id, 'position' => min(65535, (int) KbArticle::query()->where('section_id', $section)->max('position') + 1)]);
            $this->save($by, $article, $text, 0);

            return $article;
        });
        $this->sections->count();

        return $article;
    }

    /**
     * Saves the draft. $rev is the number of the save this writer last saw.
     *
     * @param  array<string, mixed>  $text
     */
    public function save(User $by, KbArticle $article, array $text, int $rev): void
    {
        $this->mayEdit($by, $article);
        $draft = $this->tidy($by, $article, $text);
        if (str_contains($draft['body'], '<img')) {
            if ((int) KbArticle::query()->whereKey($article->id)->value('draft_rev') !== $rev) {
                throw new Conflict;
            }
            $draft['body'] = $this->images->forArticle($draft['body'], $by, $article);
        }
        $this->write($by, $article, $draft, $rev);
    }

    /** Leaves the published article as it is and forgets what was being written. */
    public function discard(User $by, KbArticle $article): void
    {
        $this->mayEdit($by, $article);
        if ($article->isPublished()) {
            $this->change($article, $article->draft_rev, ['draft' => null, 'draft_by' => null, 'draft_at' => null]);
        }
    }

    /**
     * What's in the draft is what readers get. Changed text loses its "Checked on" unless the writer says it again.
     *
     * @throws ValidationException when something readers need is missing
     */
    public function publish(User $by, KbArticle $article, bool $checked = false): KbVersion
    {
        $this->mayEdit($by, $article);
        $version = $this->db->transaction(function () use ($by, $article, $checked): KbVersion {
            $a = KbArticle::query()->whereKey($article->id)->lockForUpdate()->firstOrFail();
            if ($a->draft_rev !== $article->draft_rev) {
                throw new Conflict; // saved in this very moment: nothing goes out unseen
            }
            $new = $a->draft ?? $this->current($a);
            $errors = array_filter([
                'title' => $new['title'] === '' ? __('forumwright::knowledge.needs_title') : null,
                'body' => $new['body'] === '' ? __('forumwright::knowledge.needs_text') : null,
                'section' => $this->articles->writable($by)->has($new['section_id']) ? null : __('forumwright::knowledge.needs_section'),
            ]);
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
            $changed = ! $a->isPublished() || $new['title'] !== $a->title || $new['body'] !== (string) $a->body;
            $now = now();
            $a->forceFill(KbArticle::text($new['body'], $new['summary']) + array_intersect_key($new, array_flip(KbArticle::TEXT)) + [
                'section_id' => $new['section_id'], 'draft' => null, 'draft_by' => null, 'draft_at' => null, 'draft_rev' => $a->draft_rev + 1,
                'published_at' => $a->published_at ?? $now, 'changed_at' => $changed ? $now : $a->changed_at,
                'checked_version' => $checked ? $this->checked->current() : ($changed ? null : $a->checked_version),
                'attention' => null, 'withheld_at' => null,
            ])->save();
            $article->setRawAttributes($a->getAttributes(), true);

            return $a->versions()->create(array_intersect_key($new, array_flip(KbArticle::TEXT)) + [
                'number' => (int) KbVersion::query()->where('article_id', $a->id)->max('number') + 1, 'section_id' => $new['section_id'], 'checked_version' => $a->checked_version, 'user_id' => $by->id,
            ]);
        });
        KbArticle::changed($article->id);
        $this->settled($article);
        $this->sections->count();
        $this->log->record($by, 'kb.publish', 'kb_article', $article->id, ['version' => $version->number]);

        return $version;
    }

    /** An editor looked at an article that needed it and it can stay (or come back) as it is. */
    public function confirm(User $by, KbArticle $article): void
    {
        $this->mayEdit($by, $article);
        $article->forceFill(['attention' => null, 'withheld_at' => null])->save();
        KbArticle::changed($article->id);
        $this->settled($article);
        $this->sections->count();
        $this->log->record($by, 'kb.confirm', 'kb_article', $article->id);
    }

    /** An old version goes into the draft; publishing it makes a new version. */
    public function restore(User $by, KbArticle $article, int $number): void
    {
        $this->mayEdit($by, $article);
        $v = $this->versions($by, $article)->where('number', $number)->firstOrFail();
        $this->write($by, $article, ['title' => $v->title, 'summary' => $v->summary, 'body' => (string) $v->body, 'minutes' => $v->minutes, 'needs' => $v->needs, 'section_id' => $article->section_id], $article->draft_rev);
    }

    /** @return HasMany<KbVersion, KbArticle> the versions this writer may read: one from a closed section stays with who can open that */
    public function versions(User $by, KbArticle $article): HasMany
    {
        $all = $article->versions();

        return $this->articles->canManage($by) ? $all : $all->whereIn('section_id', $this->articles->open($by)->keys()->all() ?: [0]);
    }

    /** Out of view, and a draft again. Its versions and votes stay. */
    public function takeDown(User $by, KbArticle $article): void
    {
        $this->mayEdit($by, $article);
        $draft = $this->current($article);
        $this->change($article, $article->draft_rev, ['draft' => $this->json($draft), 'title' => $draft['title'], 'section_id' => $draft['section_id'], 'published_at' => null]);
        KbArticle::changed($article->id);
        $this->sections->count();
        $this->log->record($by, 'kb.take_down', 'kb_article', $article->id);
    }

    /** Managers delete any article; a writer only their own that was never published. */
    public function canDelete(?User $by, KbArticle $article): bool
    {
        return $by !== null && $this->articles->canEdit($by, $article)
            && ($this->articles->canManage($by) || ($article->user_id === $by->id && ! $article->isPublished() && $article->changed_at === null));
    }

    public function delete(User $by, KbArticle $article): void
    {
        if (! $this->canDelete($by, $article)) {
            throw new AuthorizationException;
        }
        $this->erase([$article->id]);
        $this->log->record($by, 'kb.delete', 'kb_article', $article->id, ['title' => $article->title]);
    }

    /** @param list<int> $ids articles that go for good, with their versions, votes and pictures */
    public function erase(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $paths = $this->db->table('inline_images')->whereIn('article_id', $ids)->pluck('path')->all();
        $this->db->transaction(function () use ($ids) {
            $this->db->table('inline_images')->whereIn('article_id', $ids)->delete();
            MemberNotification::query()->where('kind', Sources::NOTICE)->whereIn('detail', array_map(strval(...), $ids))->delete();
            KbArticle::query()->whereIn('id', $ids)->delete();
        });
        KbArticle::changed(...$ids);
        $this->db->afterCommit(fn () => Storage::disk('local')->delete($paths));
        $this->sections->count();
    }

    /**
     * What a writer opens: the draft, or what readers see when nobody is changing it.
     *
     * @return array{title: string, summary: string|null, body: string, section_id: int, minutes: int|null, needs: string|null}
     */
    public function current(KbArticle $a): array
    {
        return $a->draft ?? ['title' => $a->title, 'summary' => $a->summary, 'body' => (string) $a->body, 'section_id' => $a->section_id, 'minutes' => $a->minutes, 'needs' => $a->needs];
    }

    /** @return Collection<int, KbArticle> what an editor should look at, the most pressing first */
    public function needsAttention(User $by): Collection
    {
        return KbArticle::query()->whereNotNull('attention')->whereIn('section_id', $this->articles->writable($by)->keys()->all() ?: [0])
            ->orderByRaw('case when '.$this->db->getQueryGrammar()->wrap('withheld_at').' is null then 1 else 0 end')->orderBy('id')->limit(50)->get(['id', 'title', 'section_id', 'attention', 'withheld_at', 'published_at']);
    }

    private function mayEdit(User $by, KbArticle $article): void
    {
        if (! $this->articles->canEdit($by, $article)) {
            throw new AuthorizationException;
        }
    }

    private function settled(KbArticle $article): void
    {
        MemberNotification::query()->where('kind', Sources::NOTICE)->where('detail', (string) $article->id)->delete();
    }

    /** @param array{title: string, summary: string|null, body: string, section_id: int, minutes: int|null, needs: string|null} $draft */
    private function write(User $by, KbArticle $article, array $draft, int $rev): void
    {
        $now = now();
        // An article nobody has published yet goes by its draft's title and section.
        $own = $article->isPublished() ? [] : ['title' => $draft['title'], 'section_id' => $draft['section_id']];
        $this->change($article, $rev, $own + ['draft' => $this->json($draft), 'draft_by' => $by->id, 'draft_at' => $now]);
    }

    /**
     * Only when nobody saved since $rev, looked at and written in one go.
     *
     * @param  array<string, mixed>  $set
     */
    private function change(KbArticle $article, int $rev, array $set): void
    {
        if ($this->db->table('kb_articles')->where('id', $article->id)->where('draft_rev', $rev)->update($set + ['draft_rev' => $rev + 1, 'updated_at' => now()]) !== 1) {
            throw new Conflict;
        }
        $article->refresh();
    }

    /** @param array<string, mixed> $draft */
    private function json(array $draft): string
    {
        return json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $text
     * @return array{title: string, summary: string|null, body: string, section_id: int, minutes: int|null, needs: string|null}
     */
    private function tidy(User $by, KbArticle $article, array $text): array
    {
        $line = fn (string $key, int $max): string => trim(mb_substr((string) preg_replace('/\s+/u', ' ', (string) ($text[$key] ?? '')), 0, $max));
        $body = (string) ($text['body'] ?? '');
        if (mb_strlen($body) > ArticleText::MAX) {
            throw ValidationException::withMessages(['body' => __('forumwright::knowledge.too_long')]);
        }
        $section = (int) ($text['section_id'] ?? $article->section_id);

        return [
            'title' => $line('title', 160), 'summary' => $line('summary', 300) ?: null, 'body' => ArticleText::clean($body),
            'section_id' => $this->articles->writable($by)->has($section) ? $section : $article->section_id,
            'minutes' => min(999, max(0, (int) ($text['minutes'] ?? 0))) ?: null, 'needs' => $line('needs', 160) ?: null,
        ];
    }
}
