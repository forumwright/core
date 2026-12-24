<?php

namespace Forumwright\Livewire;

use Forumwright\Members\Connections;
use Forumwright\Models\Connection;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Your connection requests: the ones waiting for you (accept, as another label, or decline) and the ones you sent. */
#[Layout('forumwright::layouts.app')]
#[Title('Connections')]
final class ConnectionRequests extends Component
{
    public function accept(int $connectionId, ?int $labelId, Connections $connections): void
    {
        if (($them = $this->other($connectionId)) !== null) {
            $connections->accept($this->me(), $them, $labelId === null ? null : $connections->askable()->get($labelId));
        }
    }

    public function withdraw(int $connectionId, Connections $connections): void
    {
        if (($them = $this->other($connectionId)) !== null) {
            $connections->withdraw($this->me(), $them);
        }
    }

    public function render(Connections $connections): View
    {
        $me = $this->me();
        $in = $connections->incoming($me, 50);
        $out = $connections->outgoing($me, 50);
        $people = User::query()->whereIn('id', $in->concat($out)->map(fn (Connection $c) => $c->otherThan($me->id))->all() ?: [0])
            ->get(['id', 'handle', 'display_name', 'avatar_path', 'bio'])->keyBy('id');
        $shared = $connections->connectedIds($me);

        return view('forumwright::livewire.connection-requests', [
            'incoming' => $in->filter(fn (Connection $c) => $people->has($c->otherThan($me->id)))->values(),
            'outgoing' => $out->filter(fn (Connection $c) => $people->has($c->otherThan($me->id)))->values(),
            'people' => $people, 'labels' => $connections->labels(), 'askable' => $connections->askable(), 'me' => $me, 'total' => count($shared),
        ]);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }

    /** The other member of one of MY pending requests, or null. */
    private function other(int $connectionId): ?User
    {
        $me = $this->me();
        $c = Connection::query()->whereKey($connectionId)->where('status', 'pending')
            ->where(fn ($q) => $q->where('user_id', $me->id)->orWhere('other_id', $me->id))->first();

        return $c === null ? null : User::query()->find($c->otherThan($me->id));
    }
}
