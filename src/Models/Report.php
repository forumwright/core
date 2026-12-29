<?php

namespace Forumwright\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $reporter_id
 * @property string $subject_type message (posts and profiles later)
 * @property int $subject_id
 * @property int|null $subject_user_id
 * @property string $reason spam | harassment | inappropriate | other
 * @property string|null $note
 * @property string $status open | resolved | dismissed
 * @property int|null $resolved_by
 * @property string|null $resolution
 * @property Carbon|null $created_at
 */
class Report extends Model
{
    public const REASONS = ['spam', 'harassment', 'inappropriate', 'other'];

    protected $fillable = ['reporter_id', 'subject_type', 'subject_id', 'subject_user_id', 'reason', 'note'];

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    /**
     * The reported message. subject_id is only a message's number when subject_type says so: without that check a
     * report on post 5 would show private message 5.
     */
    public function reportedMessage(): ?Message
    {
        return $this->subject_type === 'message' ? $this->message : null;
    }

    public function reportedPost(): Post|Reply|null
    {
        return match ($this->subject_type) {
            'post' => $this->post, 'reply' => $this->reply, default => null,
        };
    }

    /** The words somebody wrote in an invitation: only what was reported, like a message. */
    public function reportedInvite(): ?GroupInvite
    {
        return $this->subject_type === 'invite' ? $this->invite : null;
    }

    /** @return BelongsTo<GroupInvite, $this> for loading many at once; read it through reportedInvite() */
    public function invite(): BelongsTo
    {
        return $this->belongsTo(GroupInvite::class, 'subject_id');
    }

    /** @return BelongsTo<Message, $this> for loading many at once; read it through reportedMessage() */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'subject_id');
    }

    /** @return BelongsTo<Post, $this> for loading many at once; read it through reportedPost() */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'subject_id');
    }

    /** @return BelongsTo<Reply, $this> for loading many at once; read it through reportedPost() */
    public function reply(): BelongsTo
    {
        return $this->belongsTo(Reply::class, 'subject_id');
    }

    /** @return BelongsTo<User, $this> */
    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }
}
