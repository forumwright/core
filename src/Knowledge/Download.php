<?php

namespace Forumwright\Knowledge;

use Forumwright\Content\RichText;
use Forumwright\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\LazyCollection;

/**
 * What a member's own download has about the knowledge base. A text comes along only when its words are theirs: none of
 * them came from someone else's post, and nobody else published the article, or that version's forerunners. Otherwise it's
 * the title and the dates: a colleague's words may even be from a section this member can no longer read.
 */
final class Download
{
    public function __construct(private readonly Connection $db) {}

    /** @return array<string, list<array<string, mixed>>> empty when they never had anything to do with it */
    public function of(User $user): array
    {
        $id = (int) $user->id;
        $out = ['looked_after' => [], 'drafts' => [], 'versions' => [], 'your_words_in_articles' => [], 'was_it_helpful' => []];

        foreach ($this->rows($id, 'kb_articles', 'user_id', ['id', 'title', 'summary', 'body', 'published_at', 'changed_at']) as $a) {
            // Without a version there's nothing to say who wrote what readers see.
            $out['looked_after'][] = ['article' => $a->id, 'title' => $a->title, ...$this->text($a, $a->summary, $a->body, ! $a->published), 'published' => $a->published_at, 'changed' => $a->changed_at];
        }
        foreach ($this->rows($id, 'kb_articles', 'draft_by', ['id', 'user_id', 'title', 'draft', 'draft_at']) as $a) {
            $draft = (array) json_decode((string) $a->draft, true);
            // Someone else's article that never came out was begun by them.
            $out['drafts'][] = ['article' => $a->id, 'title' => $draft['title'] ?? $a->title, ...$this->text($a, $draft['summary'] ?? null, $draft['body'] ?? null, (int) $a->user_id !== $id), 'saved' => $a->draft_at];
        }
        foreach ($this->rows($id, 'kb_versions', 'user_id', ['id', 'article_id', 'number', 'title', 'summary', 'body', 'created_at']) as $v) {
            $out['versions'][] = ['article' => $v->article_id, 'version' => $v->number, 'title' => $v->title, ...$this->text($v, $v->summary, $v->body), 'published' => $v->created_at];
        }
        foreach ($this->db->table('kb_sources')->where('user_id', $id)->orderBy('id')->get() as $s) {
            $out['your_words_in_articles'][] = ['article' => $s->article_id, 'from' => $s->source_type, 'number' => $s->source_id];
        }
        foreach ($this->db->table('kb_feedback')->where('user_id', $id)->orderBy('id')->get() as $f) {
            $out['was_it_helpful'][] = ['article' => $f->article_id, 'helpful' => (bool) $f->helpful, 'reason' => $f->reason, 'when' => $f->created_at];
        }

        return array_filter($out);
    }

    /**
     * Their rows of a table; `others` says whether someone else's words may be in one.
     *
     * @param  list<string>  $columns
     * @return LazyCollection<int, \stdClass>
     */
    private function rows(int $id, string $table, string $who, array $columns): LazyCollection
    {
        $article = $table === 'kb_versions' ? 'kb_versions.article_id' : 'kb_articles.id';
        $someoneElse = fn (Builder $q, string $column): Builder => $q->where(fn (Builder $w) => $w->whereNull($column)->orWhere($column, '!=', $id));
        $quoted = $someoneElse($this->db->table('kb_sources')->selectRaw('count(*)')->whereColumn('kb_sources.article_id', $article), 'kb_sources.user_id');
        $versions = fn (): Builder => $this->db->table('kb_versions as v')->selectRaw('count(*)')->whereColumn('v.article_id', $article);
        $published = $someoneElse($versions(), 'v.user_id')->when($table === 'kb_versions', fn (Builder $q) => $q->whereColumn('v.number', '<', 'kb_versions.number'));

        return $this->db->table($table)->where($who, $id)->select($columns)->selectSub($quoted, 'quoted')->selectSub($published, 'others')->selectSub($versions(), 'published')->lazyById(100);
    }

    /** @return array<string, string|null> */
    private function text(\stdClass $row, ?string $summary, ?string $body, bool $unsure = false): array
    {
        return $row->quoted > 0 || $row->others > 0 || $unsure ? ['left_out' => 'It has, or may have, other people’s words in it.']
            : ['summary' => $summary, 'html' => (string) $body, 'text' => RichText::plain((string) $body)];
    }
}
