<?php

namespace Forumwright\Mail\Inbound;

use Forumwright\Access\AccessResolver;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Groups\Posting;
use Forumwright\Live\Live;
use Forumwright\Models\MemberNotification;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Connection;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What becomes of an email that came in. Who is answering comes from the reply address, never from the From line. It goes
 * up at once only when it was sent from the member's own mailbox, as their mail server confirms; anything else waits for
 * the member to say it was them. The rules of the discussion are the same as on the site.
 *
 *   posted     it's in the discussion
 *   started    it's a new discussion
 *   held       it waits for the member
 *   refused    it can't go up, and we wrote to the member why
 *   empty      we found nothing in it that somebody typed; a mailbox keeps it
 *   full       too much waits for the member already; a mailbox keeps it
 *   automatic  a machine sent it (out of office, a bounce, a list): never answered, or two machines would talk forever
 *   unknown    not an address of ours, or one that ran out
 *   repeat     we had it already
 *   test       the one we sent ourselves to see whether mail gets here
 */
final class Receiver
{
    public const WAIT_DAYS = 7;

    /** Anyone can write to the address discussions start at, so what waits there never takes the room of replies. */
    public const MAX_WAITING = ['replies' => 10, 'starts' => 5];

    /** Longer than any service keeps an email it couldn't hand over. */
    private const REMEMBER_DAYS = 60;

    public function __construct(
        private readonly Connection $db,
        private readonly ReplyAddresses $addresses,
        private readonly Posting $posting,
        private readonly Container $app,
        private readonly MailIn $setup,
        private readonly MailPictures $pictures,
        private readonly PostAccess $access,
        private readonly AccessResolver $can,
        private readonly TagAccess $tags,
        private readonly Live $live,
    ) {}

    public function receive(Arrived $mail): string
    {
        if ($this->setup->tested($mail)) {
            return 'test';
        }
        if ($this->db->table('mail_received')->where('hash', $mail->fingerprint())->exists()) {
            return 'repeat';
        }
        if ($mail->automatic !== null) {
            return $this->note($mail, 'automatic');
        }
        $grant = $this->addresses->find($mail->to);
        if ($grant !== null) {
            return $this->answer($mail, $grant);
        }
        $taken = $this->app->bound(TakesMail::class) ? $this->app->make(TakesMail::class)->take($mail) : null;
        if ($taken !== null) {
            return $taken;
        }
        // An answer to an email from long ago. Only a sender we can be sure of hears back.
        $member = $mail->aligned && $mail->sure && str_contains($mail->to, '+') ? User::query()->active()->where('email', $mail->from)->whereNotNull('email_verified_at')->first() : null;
        if ($member !== null) {
            $this->write($member, new NotPosted($member, __('forumwright::inbound.too_old', ['days' => ReplyAddresses::DAYS]), $mail->text, null));
        }

        return $this->note($mail, 'unknown');
    }

    /**
     * Save something with the note that this email was handled, both or neither: two workers can hold the same email, and
     * only one of them gets to post it.
     *
     * @template T
     *
     * @param  callable(): T  $save
     * @return T|null null when it was handled already
     */
    public function once(Arrived $mail, string $outcome, callable $save): mixed
    {
        return $this->db->transaction(fn () => $this->first($mail, $outcome) ? $save() : null);
    }

    /** @param object{id: int, user_id: int, post_id: int, reply_id: int|null} $grant */
    private function answer(Arrived $mail, object $grant): string
    {
        $user = User::query()->active()->find($grant->user_id);
        $post = Post::query()->find($grant->post_id);
        if ($user === null || $post === null) {
            return $this->note($mail, 'unknown');
        }
        [$text, $why] = self::read($user, $mail);
        $pictures = $mail->files !== [] && $this->can->can($user, 'upload.create', $this->access->place($post, 'upload.create'));
        $theirs = $this->theirs($user, $mail);
        if (! $this->setup->current()['reply']) {
            if ($theirs) {
                $this->write($user, new NotPosted($user, __('forumwright::inbound.replies_off'), $mail->text, $this->open($user, $post)));
            }

            return $this->note($mail, 'refused');
        }
        if ($text === '' && ! $pictures) {
            return $this->empty($mail, $theirs ? $user : null, $post);
        }
        if (! $theirs || $why !== null) {
            return $this->hold($user, $mail, $text, $pictures, $post, $grant->reply_id, $grant->id, why: $theirs ? $why : null);
        }
        try {
            $reply = $this->once($mail, 'posted', fn () => $this->post($user, $post, $text.($pictures ? $this->pictures->html($user, $mail->files) : ''), $grant->reply_id));
        } catch (AuthorizationException|ValidationException $e) {
            $this->write($user, new NotPosted($user, self::why($e), $mail->text, $this->open($user, $post)));

            return $this->note($mail, 'refused');
        }

        return $reply === null ? 'repeat' : 'posted';
    }

    /**
     * Start a discussion from an email. There's no secret address here, so everything rests on the sender: a member's
     * confirmed address, and the mail really came from there. When we can't tell, the member decides; when the sender's own
     * domain says it's a forgery, nobody hears about it.
     */
    public function start(Arrived $mail, Tag $tag): string
    {
        $user = $mail->from === null || $mail->refused || $mail->junk ? null
            : User::query()->active()->where('email', $mail->from)->whereNotNull('email_verified_at')->first();
        if ($user === null) {
            return $this->note($mail, 'unknown');
        }
        $sure = $mail->aligned && $mail->sure;
        $title = trim((string) preg_replace('/^\s*((re|fwd?|aw|wg|tr|rv)\s*:\s*)+/i', '', $mail->subject));
        [$text, $why] = self::read($user, $mail);
        $pictures = $mail->files !== [] && $this->can->can($user, 'upload.create', $this->tags->placeFor('upload.create', $tag));
        if ($text === '' && ! $pictures) {
            return $this->empty($mail, $sure ? $user : null, null);
        }
        if (! $sure || $why !== null) {
            return $this->hold($user, $mail, $text, $pictures, tag: $tag, title: $title, why: $sure ? $why : null);
        }
        try {
            $post = $this->once($mail, 'started', fn () => $this->discuss($user, $tag, $title, $text.($pictures ? $this->pictures->html($user, $mail->files) : '')));
        } catch (AuthorizationException|ValidationException $e) {
            $this->write($user, new NotPosted($user, self::why($e), $mail->text, null));

            return $this->note($mail, 'refused');
        }

        return $post === null ? 'repeat' : 'started';
    }

    /** From their confirmed address, or one they told us is theirs, and it really came from there. */
    private function theirs(User $user, Arrived $mail): bool
    {
        if ($mail->from === null || ! $mail->aligned || $mail->refused || $mail->junk) {
            return false;
        }

        return ($user->hasVerifiedEmail() && $mail->from === mb_strtolower($user->email))
            || $this->db->table('mail_senders')->where('user_id', $user->id)->where('email', $mail->from)->exists();
    }

    /**
     * What goes up, and why its writer should look at it first: it would show an address of theirs, or there's text both
     * above and below what they quoted.
     *
     * @return array{string, 'address'|'below'|null}
     */
    private static function read(User $user, Arrived $mail): array
    {
        $read = ReplyText::read($mail->text, (string) __('forumwright::inbound.marker'));
        $text = trim($read['text']."\n\n".$read['more']);

        return [ReplyText::html($text), ReplyText::tells($text, $user->email) ? 'address' : ($read['more'] !== '' ? 'below' : null)];
    }

    /** Nothing in it that we could read: maybe that's on us, so a mailbox keeps it. */
    private function empty(Arrived $mail, ?User $tell, ?Post $post): string
    {
        if ($tell !== null) {
            $this->write($tell, new NotPosted($tell, __('forumwright::inbound.nothing_typed'), $mail->text, $this->open($tell, $post)));
        }

        return $this->note($mail, 'empty');
    }

    /** What an email to them may name and link to: not a post that was closed to them since they got its address. */
    private function open(User $user, ?Post $post): ?Post
    {
        return $post !== null && $this->access->knows($user, $post) ? $post : null;
    }

    private function hold(User $user, Arrived $mail, string $text, bool $pictures, ?Post $post = null, ?int $under = null, ?int $token = null, ?Tag $tag = null, ?string $title = null, ?string $why = null): string
    {
        if ($mail->junk) {
            return $this->note($mail, 'refused');
        }
        $kind = $post === null ? 'starts' : 'replies';
        if ($this->db->table('mail_waiting')->where('user_id', $user->id)->whereNull('post_id', not: $kind === 'replies')->count() >= self::MAX_WAITING[$kind]) {
            if ($kind === 'replies') {
                $this->write($user, new NotPosted($user, __('forumwright::inbound.too_many_waiting'), $mail->text, $this->open($user, $post)));
            }

            $this->ring($user, $post);

            return $this->note($mail, 'full');
        }
        $id = $this->once($mail, 'held', function () use ($user, $mail, $text, $pictures, $post, $under, $token, $tag, $title, $why): int {
            $id = $this->db->table('mail_waiting')->insertGetId([
                'user_id' => $user->id, 'post_id' => $post?->id, 'reply_id' => $under, 'token_id' => $token, 'tag_id' => $tag?->id, 'title' => $title === null ? null : mb_substr($title, 0, 160),
                'sender' => mb_substr($mail->from ?? '', 0, 255), 'checked' => $mail->aligned && ! $mail->refused && ($post !== null || $mail->sure), 'why' => $why,
                'body' => mb_strcut($text, 0, 60000).($pictures ? $this->pictures->html($user, $mail->files) : ''), 'created_at' => now(),
            ]);
            $this->ring($user, $post);

            return $id;
        });
        if ($id === null) {
            return 'repeat';
        }
        $this->live->user($user->id);
        $this->write($user, new WasThisYou($user, $post === null ? $title : $this->open($user, $post)?->title, $mail->from ?? '', $mail->text, $why !== null));

        return 'held';
    }

    /** One line in the bell, however many wait. They have their own email, so the digest leaves it out. */
    private function ring(User $user, ?Post $post): void
    {
        MemberNotification::query()->where('user_id', $user->id)->where('kind', 'mail_waiting')->delete();
        MemberNotification::query()->create(['user_id' => $user->id, 'kind' => 'mail_waiting', 'post_id' => $post?->id, 'count' => 1, 'actors' => [], 'emailed_at' => now()]);
    }

    private function post(User $user, Post $post, string $body, ?int $under): Reply
    {
        $reply = $this->posting->reply($user, $post, $body, $under);
        $reply->forceFill(['by_email' => true])->saveQuietly();

        return $reply;
    }

    private function discuss(User $user, Tag $tag, string $title, string $body): Post
    {
        $post = $this->posting->discuss($user, $tag, [], $title, $body);
        $post->forceFill(['by_email' => true])->saveQuietly();

        return $post;
    }

    /** "Yes, that was me." The rules are checked again now. */
    public function confirm(User $user, int $id, bool $always = false): Post
    {
        return $this->db->transaction(function () use ($user, $id, $always): Post {
            $row = $this->db->table('mail_waiting')->where('user_id', $user->id)->where('id', $id)->lockForUpdate()->first();
            $post = $row?->post_id === null ? null : Post::query()->find($row->post_id);
            $tag = $row?->tag_id === null ? null : Tag::query()->find($row->tag_id);
            if ($row === null || ($post === null && $tag === null)) {
                throw new AuthorizationException(__('forumwright::inbound.gone'));
            }
            if ($post !== null) {
                $this->post($user, $post, $row->body, $row->reply_id);
            } else {
                $post = $this->discuss($user, $tag, (string) $row->title, $row->body);
            }
            $this->settled($user, $row);
            if ($always && $row->checked && $row->why === null && $row->sender !== '') {
                $this->db->table('mail_senders')->insertOrIgnore(['user_id' => $user->id, 'email' => $row->sender, 'created_at' => now()]);
            }

            return $post;
        });
    }

    /** "That wasn't me." Whoever sent it knows the reply address, so that stops working too, unless it was theirs after all. */
    public function discard(User $user, int $id): void
    {
        $row = $this->db->table('mail_waiting')->where('user_id', $user->id)->where('id', $id)->first();
        if ($row !== null) {
            if ($row->token_id !== null && $row->why === null) {
                $this->addresses->retire((int) $row->token_id);
            }
            $this->settled($user, $row);
        }
    }

    /** @return list<string> addresses besides their own that a member said are theirs */
    public function accepted(User $user): array
    {
        return array_values(array_map(strval(...), $this->db->table('mail_senders')->where('user_id', $user->id)->orderBy('email')->pluck('email')->all()));
    }

    /** One of them, or all: whoever gets an account back shouldn't have to know somebody added an address. */
    public function stopAccepting(User $user, ?string $email = null): void
    {
        $this->db->table('mail_senders')->where('user_id', $user->id)->when($email !== null, fn ($q) => $q->where('email', $email))->delete();
    }

    private function settled(User $user, object $row): void
    {
        $this->db->table('mail_waiting')->where('id', $row->id)->delete();
        if (! $this->db->table('mail_waiting')->where('user_id', $user->id)->exists()) {
            MemberNotification::query()->where('user_id', $user->id)->where('kind', 'mail_waiting')->delete();
        }
    }

    public function prune(): void
    {
        $this->db->table('mail_waiting')->where('created_at', '<', now()->subDays(self::WAIT_DAYS))->delete();
        MemberNotification::query()->where('kind', 'mail_waiting')->whereNotIn('user_id', $this->db->table('mail_waiting')->select('user_id'))->delete();
        $this->db->table('mail_received')->where('created_at', '<', now()->subDays(self::REMEMBER_DAYS))->delete();
        $this->db->table('mail_reply_tokens')->where('expires_at', '<', now())->delete();
    }

    /** A few an hour at most: an address someone keeps writing to mustn't fill the member's inbox. */
    public function write(User $user, Mailable $mail): void
    {
        $key = 'mail-in:'.$user->id;
        if (! $user->hasVerifiedEmail() || RateLimiter::tooManyAttempts($key, 5)) {
            return;
        }
        RateLimiter::hit($key, 3600);
        try {
            Mail::to($user->email, $user->display_name)->queue($mail);
        } catch (Throwable $e) {
            report($e); // what happened to their email is already saved
        }
    }

    public static function why(AuthorizationException|ValidationException $e): string
    {
        $said = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();

        return is_string($said) && $said !== '' ? $said : (string) __('forumwright::groups.cannot_post');
    }

    private function note(Arrived $mail, string $outcome): string
    {
        return $this->first($mail, $outcome) ? $outcome : 'repeat';
    }

    private function first(Arrived $mail, string $outcome): bool
    {
        return $this->db->table('mail_received')->insertOrIgnore(['hash' => $mail->fingerprint(), 'outcome' => $outcome, 'created_at' => now()]) === 1;
    }
}
