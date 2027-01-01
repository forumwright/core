<?php

namespace Forumwright\Admin\Resources\Members;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Access\AuditLog;
use Forumwright\Access\RoleEditor;
use Forumwright\Access\TrustLevels;
use Forumwright\Access\WayIn;
use Forumwright\Admin\Resources\Members\Pages\ManageMembers;
use Forumwright\Federation\Fed;
use Forumwright\Federation\SentNotes;
use Forumwright\Members\Anonymizer;
use Forumwright\Members\Payers;
use Forumwright\Members\Zones;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

use function Filament\Support\apply_search_constraint;
use function Filament\Support\generate_search_pattern;

/** Members: find anyone, act on one or many. Every action checks rank: nobody acts on someone at or above them. */
final class MembersResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Members';

    protected static ?string $modelLabel = 'member';

    protected static ?string $slug = 'members';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'display_name';

    public static function getNavigationBadge(): ?string
    {
        $n = self::waiting();

        return $n > 0 ? (string) $n : null;
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private static function whoWaits(Builder $query, bool $yes): Builder
    {
        return $yes ? $query->waiting() : $query->whereNot(fn (Builder $q) => $q->waiting());
    }

    /** Members waiting for a moderator's yes. */
    public static function waiting(): int
    {
        return User::query()->waiting()->count();
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('anonymized_at')->with('assignedRoles'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('display_name')->label('Member')->searchable(['display_name', 'handle'])->weight('semibold')
                    ->description(fn (User $u) => '@'.$u->handle),
                // Name and handle find everybody. An email address finds only somebody whose address is shown, or typing one would tell whether it's theirs.
                TextColumn::make('email')->label('Email')->state(fn (User $u): ?string => self::maySeeRecord($u) ? $u->email : null)->placeholder('—')->copyable()->toggleable(isToggledHiddenByDefault: true)
                    ->searchable(query: fn (Builder $query, string $search) => apply_search_constraint(self::seen($query), 'email', generate_search_pattern($search, true, true, $query->getConnection()), isSearchForcedCaseInsensitive: null)),
                ViewColumn::make('role_chips')->label('Roles')->view('forumwright::admin.columns.roles'),
                TextColumn::make('trust_level')->label('Trust')->sortable()->badge()->color('gray')
                    ->formatStateUsing(fn (int $state, User $u) => 'T'.$state.($u->trust_locked ? ' · locked' : '')),
                TextColumn::make('followers_count')->label('Followers')->numeric()->sortable()->toggleable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->getStateUsing(fn (User $u) => match (true) {
                        $u->suspended_at !== null => 'Suspended',
                        $u->awaiting_approval_at !== null => 'Needs approval',
                        $u->email_verified_at === null => 'Email not confirmed',
                        default => 'Active',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Suspended' => 'danger', 'Needs approval' => 'warning', 'Email not confirmed' => 'gray', default => 'success'
                    })
                    ->tooltip(fn (User $u) => $u->suspended_reason),
                TextColumn::make('created_at')->label('Joined')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Role')
                    ->options(fn () => Role::query()->whereNull('auto')->orderBy('position')->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereExists(fn ($s) => $s->from('role_user')->whereColumn('role_user.user_id', 'users.id')->where('role_user.role_id', (int) $data['value']))
                        : $query),
                SelectFilter::make('trust_level')->label('Trust level')->options(['0' => 'Level 0', '1' => 'Level 1', '2' => 'Level 2', '3' => 'Level 3', '4' => 'Level 4']),
                SelectFilter::make('from')->label('From')->options(['here' => 'This community', 'elsewhere' => 'Other networks'])->default('here')
                    ->indicateUsing(fn (array $data): ?string => ($data['value'] ?? null) === 'elsewhere' ? 'From other networks' : null) // the usual list needs no note
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'here' => $query->whereNull('fed_remote_actor_id'),
                        'elsewhere' => $query->whereNotNull('fed_remote_actor_id'),
                        default => $query,
                    }),
                TernaryFilter::make('awaiting')->label('Needs approval')->queries(
                    true: fn (Builder $query) => self::whoWaits($query, true),
                    false: fn (Builder $query) => self::whoWaits($query, false),
                ),
                TernaryFilter::make('suspended')->queries(
                    true: fn (Builder $query) => $query->whereNotNull('suspended_at'),
                    false: fn (Builder $query) => $query->whereNull('suspended_at'),
                ),
            ])
            ->recordActions([
                Action::make('approve')->label('Approve')->icon(Heroicon::OutlinedCheckBadge)->color('success')->button()
                    ->visible(fn (User $u) => $u->isWaiting() && self::mayActOn($u))
                    ->action(function (User $u) {
                        app(Approvals::class)->approve(self::me(), $u);
                        Notification::make()->title("@{$u->handle} is approved.")->success()->send();
                    }),
                Action::make('profile')->label('Profile')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->iconButton()
                    ->url(fn (User $u) => $u->email_verified_at ? $u->profileUrl() : null, shouldOpenInNewTab: true)
                    ->visible(fn (User $u) => $u->email_verified_at !== null),
                ActionGroup::make([
                    Action::make('give_role')->label('Give a role')->icon(Heroicon::OutlinedPlusCircle)
                        ->visible(fn (User $u) => self::grantableRoles($u)->isNotEmpty())
                        ->schema(fn (User $u) => [
                            Select::make('role')->label('Role')->required()->options(self::grantableRoles($u)->pluck('name', 'id')->all()),
                            DateTimePicker::make('until')->label('Until (leave empty for good)')->native(false)->timezone(app(Zones::class)->site())->minDate(now()),
                        ])
                        ->action(function (User $u, array $data) {
                            $role = Role::query()->findOrFail((int) $data['role']);
                            self::guarded(fn () => app(RoleEditor::class)->give(self::me(), $u, $role, filled($data['until'] ?? null) ? Carbon::parse($data['until']) : null));
                        }),
                    Action::make('take_role')->label('Take a role away')->icon(Heroicon::OutlinedMinusCircle)
                        ->visible(fn (User $u) => self::removableRoles($u)->isNotEmpty())
                        ->schema(fn (User $u) => [Select::make('role')->label('Role')->required()->options(self::removableRoles($u)->pluck('name', 'id')->all())])
                        ->action(function (User $u, array $data) {
                            $role = Role::query()->findOrFail((int) $data['role']);
                            self::guarded(fn () => app(RoleEditor::class)->take(self::me(), $u, $role));
                        }),
                    Action::make('trust')->label('Set trust level')->icon(Heroicon::OutlinedArrowTrendingUp)
                        ->visible(fn (User $u) => self::mayActOn($u))
                        ->fillForm(fn (User $u) => ['level' => (string) $u->trust_level, 'lock' => $u->trust_locked])
                        ->schema([
                            Select::make('level')->label('Trust level')->required()->options(['0' => '0 · New', '1' => '1 · Member', '2' => '2 · Regular', '3' => '3', '4' => '4']),
                            Toggle::make('lock')->label('Lock it (no automatic changes)'),
                        ])
                        ->action(fn (User $u, array $data) => self::guarded(fn () => app(TrustLevels::class)->set(self::me(), $u, (int) $data['level'], (bool) $data['lock']))),
                    Action::make('suspend')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->visible(fn (User $u) => $u->suspended_at === null && self::mayActOn($u))
                        ->modalDescription(fn (User $u) => ($n = app(SentNotes::class)->count($u)) > 0 ? trans_choice('forumwright::members.fed_takeback_suspend', $n, ['count' => number_format($n)]) : null)
                        ->modalSubmitActionLabel('Suspend')
                        ->schema(fn (User $u) => [
                            Textarea::make('reason')->label('Reason (the member sees this)')->required()->maxLength(500),
                            ...(($pays = app(Payers::class)->of($u))['count'] === 0 ? [] : [
                                Checkbox::make('end_payments')->label('End these memberships now')
                                    ->belowLabel(self::ENDING)
                                    ->aboveLabel(new HtmlString(view('forumwright::admin.pays-for', ['name' => $u->display_name, 'pays' => $pays])->render()))
                                    ->belowContent(self::NOT_ENDING),
                            ]),
                        ])
                        ->action(fn (User $u, array $data) => self::suspend($u, (string) $data['reason'], (bool) ($data['end_payments'] ?? false))),
                    Action::make('unsuspend')->label('Lift suspension')->icon(Heroicon::OutlinedCheckCircle)
                        ->visible(fn (User $u) => $u->suspended_at !== null && self::mayActOn($u))->requiresConfirmation()
                        ->action(function (User $u) {
                            $u->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
                            app(AuditLog::class)->record(self::me(), 'member.unsuspend', 'user', $u->id);
                        }),
                    Action::make('confirm_email')->label('Mark email confirmed')->icon(Heroicon::OutlinedEnvelope)
                        ->visible(fn (User $u) => $u->email_verified_at === null && self::mayActOn($u))->requiresConfirmation()
                        ->action(function (User $u) {
                            $u->markEmailAsVerified();
                            app(AuditLog::class)->record(self::me(), 'member.confirm_email', 'user', $u->id);
                        }),
                    Action::make('anonymize')->label('Delete member')->icon(Heroicon::OutlinedTrash)->color('danger')
                        ->visible(fn (User $u) => self::mayActOn($u))->requiresConfirmation()
                        ->modalDescription(Anonymizer::STAFF_WARNING)
                        ->action(function (User $u) {
                            app(AuditLog::class)->record(self::me(), 'member.delete', 'user', $u->id);
                            app(Anonymizer::class)->anonymize($u);
                            Notification::make()->title('Member deleted.')->success()->send();
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve_many')->label('Approve')->icon(Heroicon::OutlinedCheckBadge)->requiresConfirmation()
                        ->action(fn (Collection $users) => self::each($users->filter->isWaiting(), fn (User $u) => app(Approvals::class)->approve(self::me(), $u), 'forumwright::moderation.let_in')),
                    BulkAction::make('give_role_many')->label('Give a role')->icon(Heroicon::OutlinedPlusCircle)
                        ->schema([Select::make('role')->label('Role')->required()->options(fn () => self::grantableRoles(null)->pluck('name', 'id')->all())])
                        ->action(function (Collection $users, array $data) {
                            $role = Role::query()->findOrFail((int) $data['role']);
                            self::each($users, fn (User $u) => app(RoleEditor::class)->give(self::me(), $u, $role));
                        }),
                    BulkAction::make('suspend_many')->label('Suspend')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                        ->modalDescription(fn () => app(Fed::class)->enabled() ? 'Other servers will be asked to delete their copies of these members’ posts, but some may not. Lifting the suspension won’t post them there again.' : null)
                        ->schema([Textarea::make('reason')->label('Reason (each member sees this)')->required()->maxLength(500)])
                        ->action(fn (Collection $users, array $data) => self::each($users, fn (User $u) => self::suspend($u, (string) $data['reason']))),
                ]),
            ])
            ->checkIfRecordIsSelectableUsing(fn (User $u) => self::mayActOn($u))
            ->recordUrl(fn (User $u) => self::getUrl('view', ['record' => $u]));
    }

    public static function getPages(): array
    {
        return ['index' => ManageMembers::route('/'), 'view' => Pages\MemberConsole::route('/{record}')];
    }

    public static function canViewAny(): bool
    {
        return app(AccessResolver::class)->can(self::me(), 'moderate.members');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }

    public static function mayActOn(User $member): bool
    {
        $access = app(AccessResolver::class);

        return $access->can(self::me(), 'moderate.members') && $access->outranks(self::me(), $member);
    }

    /** Email address, sign-ins, IP addresses, notes and reports: of members below one's own rank, and one's own. An owner reads everybody's. */
    public static function maySeeRecord(User $member): bool
    {
        return self::me()->is($member) || self::owner() || app(AccessResolver::class)->outranks(self::me(), $member);
    }

    /**
     * The same as maySeeRecord(), asked of the database: only members whose record whoever asks may see.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public static function seen(Builder $query): Builder
    {
        if (self::owner()) {
            return $query;
        }
        $access = app(AccessResolver::class);
        $rank = $access->rank(self::me());
        $atOrAbove = $access->roles()->filter(fn (Role $r) => $r->position <= $rank); // somebody with one of these isn't below

        return $query->where(fn (Builder $q) => $q->where('users.id', self::me()->id)->orWhere(function (Builder $q) use ($atOrAbove) {
            $q->whereNotExists(fn ($s) => $s->from('role_user')->whereColumn('role_user.user_id', 'users.id')
                ->whereIn('role_user.role_id', $atOrAbove->filter(fn (Role $r) => $r->auto === null)->pluck('id')->all())
                ->where(fn ($l) => $l->whereNull('role_user.expires_at')->orWhere('role_user.expires_at', '>', now())));
            foreach ($atOrAbove as $r) {
                if ($r->auto === Role::AUTO_TRUST) {
                    $q->whereNot(fn (Builder $t) => $t->where('users.trust_level', '>=', (int) $r->trust_min)->when($r->trust_max !== null, fn (Builder $t) => $t->where('users.trust_level', '<=', $r->trust_max)));
                } elseif ($r->auto === Role::AUTO_PENDING) {
                    $q->whereNull('users.awaiting_approval_at');
                }
            }
        }));
    }

    private static function owner(): bool
    {
        return app(AccessResolver::class)->rolesFor(self::me())->contains(fn (Role $r) => $r->grants_all);
    }

    /** @return Collection<int, Role> roles the signed-in admin may give (to this member, if given) */
    public static function grantableRoles(?User $member): Collection
    {
        return self::grantableFor(self::me(), $member);
    }

    /** @return Collection<int, Role> */
    public static function grantableFor(User $me, ?User $member): Collection
    {
        $access = app(AccessResolver::class);
        if ($member !== null && ! $access->outranks($me, $member)) {
            return collect();
        }
        $has = $member ? $access->rolesFor($member)->pluck('id')->all() : [];

        return $access->roles()->filter(fn (Role $r) => ! in_array($r->id, $has, true) && $access->canManageRole($me, $r) && $access->beyond($me, $r) === [])->values();
    }

    /** @return Collection<int, Role> */
    public static function removableRoles(User $member): Collection
    {
        $access = app(AccessResolver::class);
        if (! $access->outranks(self::me(), $member)) {
            return collect();
        }

        return $access->rolesFor($member)->filter(fn (Role $r) => ! $r->isAutomatic() && $access->canManageRole(self::me(), $r) && $access->beyond(self::me(), $r, taking: true) === [])->values();
    }

    public const ENDING = 'They end today and nothing more is charged. Nothing is refunded by itself: money for the time that’s left is yours to give back in Stripe.';

    public const NOT_ENDING = 'Not ticked, they go on paying for groups they can’t open. For a short suspension that’s fine, and they keep their place. Then the email about the suspension has a link to cancel.';

    public static function suspend(User $u, string $reason, bool $endPayments = false): void
    {
        if (! self::mayActOn($u)) {
            return;
        }
        app(Payers::class)->suspending($endPayments, fn () => $u->forceFill(['suspended_at' => now(), 'suspended_reason' => $reason])->save());
        app(WayIn::class)->signOutEverywhere($u);
        app(AuditLog::class)->record(self::me(), 'member.suspend', 'user', $u->id, ['reason' => $reason]);
        if ($endPayments) {
            app(Payers::class)->end(self::me(), $u);
        }
    }

    private static function guarded(\Closure $do): void
    {
        try {
            $do();
            Notification::make()->title('Done.')->success()->send();
        } catch (AuthorizationException $e) {
            Notification::make()->title('Not allowed')->body($e->getMessage())->danger()->send();
        }
    }

    /**
     * Bulk: act on each member the admin may act on; report the rest.
     *
     * @param  Collection<int, User>  $users
     */
    private static function each(Collection $users, \Closure $do, ?string $said = null): void
    {
        $done = 0;
        $skipped = 0;
        foreach ($users as $u) {
            if (! self::mayActOn($u)) {
                $skipped++;

                continue;
            }
            try {
                $do($u);
                $done++;
            } catch (AuthorizationException) {
                $skipped++;
            }
        }
        $title = $said !== null && $done > 0
            ? trans_choice($said, $done).($skipped ? " {$skipped} skipped (at or above your role)." : '')
            : $done.' done'.($skipped ? ", {$skipped} skipped (at or above your role)" : '').'.';
        Notification::make()->title($title)->success()->send();
    }
}
