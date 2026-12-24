<?php

namespace Forumwright\Knowledge;

use Forumwright\Models\KbArticle;
use Forumwright\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Connection;

/**
 * "Was this helpful?" The article keeps the two counts. A member's answer is a row, so they can change it. For a guest
 * only the counts change and their own session remembers what they said: nothing that says who they are is stored.
 */
final class Feedback
{
    public function __construct(private readonly Connection $db) {}

    public function mine(?User $user, KbArticle $article, Session $session): ?bool
    {
        $mine = $user === null
            ? $session->get('kb_helpful.'.$article->id)
            : $this->db->table('kb_feedback')->where(['article_id' => $article->id, 'user_id' => $user->id])->value('helpful');

        return $mine === null ? null : (bool) $mine;
    }

    public function give(?User $user, KbArticle $article, bool $helpful, ?string $reason, Session $session): void
    {
        $reason = $helpful ? null : (trim(mb_substr((string) $reason, 0, 1000)) ?: null);
        $this->db->transaction(function () use ($user, $article, $helpful, $reason, $session) {
            $this->db->table('kb_articles')->where('id', $article->id)->lockForUpdate()->value('id'); // one answer at a time, so the counts stay right
            $before = $this->mine($user, $article, $session);
            if ($user !== null) {
                $this->db->table('kb_feedback')->upsert([['article_id' => $article->id, 'user_id' => $user->id, 'helpful' => $helpful, 'reason' => $reason, 'created_at' => now()]], ['article_id', 'user_id'], ['helpful', 'reason', 'created_at']);
            } elseif ($reason !== null && ! $session->has('kb_reason.'.$article->id)) {
                $this->db->table('kb_feedback')->insert(['article_id' => $article->id, 'user_id' => null, 'helpful' => false, 'reason' => $reason, 'created_at' => now()]);
                $session->put('kb_reason.'.$article->id, true);
            }
            if ($before !== $helpful) {
                $this->shift($article, $helpful, 1);
                if ($before !== null) {
                    $this->shift($article, $before, -1);
                }
            }
        });
        $session->put('kb_helpful.'.$article->id, $helpful);
        $article->refresh();
    }

    private function shift(KbArticle $article, bool $helpful, int $by): void
    {
        $column = $helpful ? 'helpful_yes' : 'helpful_no';
        $c = $this->db->getQueryGrammar()->wrap($column);
        $this->db->table('kb_articles')->where('id', $article->id)->update([$column => $this->db->raw($by > 0 ? "{$c} + 1" : "case when {$c} > 0 then {$c} - 1 else 0 end")]);
    }
}
