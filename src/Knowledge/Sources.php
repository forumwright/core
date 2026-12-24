<?php

namespace Forumwright\Knowledge;

use Forumwright\Content\InlineImages;
use Forumwright\Models\KbArticle;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Forumwright\Settings\Settings;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;

/**
 * Which posts and replies an article's words came from and who wrote them, and what happens to the article when one goes:
 *
 *   its author erased their account and asked for their words to go   a draft is deleted; a published article leaves view
 *                                                                     at once, its versions and draft go, an editor decides
 *   a moderator took it down, or its author deleted that one post     the article stays; whoever looks after it is told
 */
final class Sources
{
    /** The notification "a post this article came from is gone"; `detail` is the article. */
    public const NOTICE = 'article_source';

    public function __construct(private readonly Connection $db, private readonly Settings $settings, private readonly InlineImages $images) {}

    public function add(KbArticle $article, Post|Reply $source): void
    {
        $this->db->table('kb_sources')->insertOrIgnore(['article_id' => $article->id, 'source_type' => $source instanceof Post ? 'post' : 'reply', 'source_id' => $source->id, 'user_id' => $source->user_id]);
    }

    /** Part of erasing an account with its posts: what quotes them leaves view in the same moment. */
    public function authorErased(int $userId): void
    {
        $sources = fn (): Builder => $this->db->table('kb_sources')->where('user_id', $userId);
        $ids = $this->inUse() ? $sources()->distinct()->pluck('article_id')->map(fn ($id) => (int) $id)->all() : [];
        if ($ids === []) {
            return;
        }
        $published = $this->db->table('kb_articles')->whereIn('id', $ids)->whereNotNull('published_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $writing = app(Writing::class);
        $writing->erase(array_values(array_diff($ids, $published)));
        $this->db->table('kb_versions')->whereIn('article_id', $published)->delete();
        $this->db->table('kb_articles')->whereIn('id', $published)->update([
            'draft' => null, 'draft_by' => null, 'draft_at' => null, 'draft_rev' => $this->db->raw($this->db->getQueryGrammar()->wrap('draft_rev').' + 1'),
            'attention' => KbArticle::ERASED, 'withheld_at' => now(),
        ]);
        $this->images->takeFrom($published, $userId);
        KbArticle::changed(...$published);
        $sources()->delete();
        app(Sections::class)->count();
    }

    /** One post or reply was taken down, or its author deleted it. The replies under a post go out of view with it. */
    public function gone(Post|Reply $source): void
    {
        if ($this->inUse() && $source->hidden_at !== null && $source->hidden_reason !== ModQueue::HELD) {
            $this->tell(fn (Builder $q) => $source instanceof Reply ? $q->where(['source_type' => 'reply', 'source_id' => $source->id])
                : $q->where(fn (Builder $w) => $w->where(['source_type' => 'post', 'source_id' => $source->id])
                    ->orWhere(fn (Builder $r) => $r->where('source_type', 'reply')->whereIn('source_id', fn (Builder $s) => $s->from('replies')->select('id')->where('post_id', $source->id)))));
        }
    }

    /** Something was removed for good, and the replies under it with it: whatever a source points at that isn't there now. */
    public function purged(): void
    {
        if ($this->inUse()) {
            foreach (['post' => 'posts', 'reply' => 'replies'] as $type => $table) {
                $this->tell(fn (Builder $q) => $q->where('source_type', $type)
                    ->whereNotExists(fn (Builder $e) => $e->from($table)->selectRaw('1')->whereColumn($table.'.id', 'kb_sources.source_id')));
            }
        }
    }

    /**
     * The article stays, goes on the list of what needs a look, and whoever looks after it hears about it once.
     *
     * @param  callable(Builder): Builder  $which
     */
    private function tell(callable $which): void
    {
        $sources = fn (): Builder => $which($this->db->table('kb_sources')->whereNull('gone_at'));
        $ids = $sources()->distinct()->pluck('article_id')->all();
        if ($ids === []) {
            return;
        }
        $sources()->update(['gone_at' => now()]);
        foreach (KbArticle::query()->with('author')->whereIn('id', $ids)->whereNull('attention')->get() as $article) {
            $article->forceFill(['attention' => KbArticle::SOURCE])->save();
            if ($article->author instanceof User && app(Articles::class)->canEdit($article->author, $article)) {
                MemberNotification::query()->create(['user_id' => $article->author->id, 'kind' => self::NOTICE, 'count' => 1, 'actors' => [], 'detail' => (string) $article->id, 'emailed_at' => now()]);
            }
        }
    }

    private function inUse(): bool
    {
        return (bool) $this->settings->get('kb.any', false);
    }
}
