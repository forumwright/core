<?php

namespace Forumwright\Messaging;

use Closure;
use Forumwright\Models\Message;
use Forumwright\Models\User;

/**
 * Messages that are more than words (Pro: a call). Whoever adds a kind gives the view that draws it in a chat ("m" the
 * message, "me" the reader, "phone") and the short line for the list of chats. A kind nobody draws anymore is shown as
 * its words, like any message.
 */
final class MessageKinds
{
    /** @var array<string, array{view: string, line: Closure(Message, User): string}> */
    private array $kinds = [];

    /** @param Closure(Message, User): string $line */
    public function add(string $kind, string $view, Closure $line): void
    {
        $this->kinds[$kind] = ['view' => $view, 'line' => $line];
    }

    /** The view that draws it, or null: it's words. */
    public function view(Message $message): ?string
    {
        return $message->kind === null || $message->deleted_at !== null ? null : ($this->kinds[$message->kind]['view'] ?? null);
    }

    /** What the list of chats says about it to this reader, or null: it's words. */
    public function line(?Message $message, User $reader): ?string
    {
        return $message === null || $this->view($message) === null ? null : ($this->kinds[$message->kind]['line'])($message, $reader);
    }
}
