<?php

namespace Forumwright\Admin\Resources\Members\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Forumwright\Access\AccessResolver;
use Forumwright\Admin\HasHero;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Members\Handle;
use Forumwright\Members\RetiredHandles;
use Forumwright\Models\Role;
use Forumwright\Models\User;

final class ManageMembers extends ManageRecords
{
    use HasHero;

    protected static string $resource = MembersResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('release_handle')->label('Free up a @handle')->color('gray')
                ->visible(fn () => self::isOwner())->authorize(fn () => self::isOwner())
                ->modalHeading('Free up a @handle or a group’s address')
                ->modalDescription('When someone erases their account, nobody else can take their @handle, so old mentions never point at a stranger. The same goes for the address of a deleted group: for /groups/street, type street. If someone needs one again, free it here. Then anyone can take it.')
                ->schema([TextInput::make('handle')->label('Handle or group address')->prefix('@')->required()->maxLength(60)->autocomplete(false)])
                ->modalSubmitActionLabel('Free it up')
                ->action(function (array $data): void {
                    $me = auth()->user();
                    abort_unless($me instanceof User, 403);
                    $handle = Handle::normalize((string) $data['handle']);
                    RetiredHandles::release($me, $handle)
                        ? Notification::make()->title("@{$handle} can be used again.")->success()->send()
                        : Notification::make()->title("@{$handle} isn’t held.")->body('No erased member or deleted group had it, or it was already freed up.')->warning()->send();
                }),
        ];
    }

    private static function isOwner(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->rolesFor($me)->contains(fn (Role $r) => $r->grants_all);
    }

    protected function hero(): Hero
    {
        $here = fn () => User::query()->fromHere();
        $joined = Hero::count('members', $here()->whereNull('anonymized_at'));
        $waiting = Hero::number(fn () => MembersResource::waiting());

        return new Hero('people', 'users',
            $joined === null ? 'Everyone who has joined' : trans_choice('{1} 1 person has joined|[0,*] :count people have joined', $joined, ['count' => number_format($joined)]),
            $waiting > 0 ? 'Some are waiting for a moderator to approve them.' : 'Everyone with an account here.',
            chip: $waiting > 0 ? ['wait', 'Needs you'] : null,
            rings: [
                ['v' => Hero::short(Hero::count('members.active', $here()->active())), 't' => 'active', 'c' => 'ok'],
                ['v' => Hero::short($waiting), 't' => 'waiting', 'c' => $waiting > 0 ? 'wait' : 'off'],
            ]);
    }
}
