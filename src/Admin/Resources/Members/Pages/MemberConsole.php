<?php

namespace Forumwright\Admin\Resources\Members\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Access\AuditLog;
use Forumwright\Access\ResetSecondStep;
use Forumwright\Access\RoleEditor;
use Forumwright\Access\SignedOutElsewhere;
use Forumwright\Access\TrustLevels;
use Forumwright\Access\TwoFactor;
use Forumwright\Access\WayIn;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Admin\Pages\WhoDidWhat;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Audit\Trail;
use Forumwright\Federation\SentNotes;
use Forumwright\Joining\Answers;
use Forumwright\Mail\BounceReports;
use Forumwright\Mail\Delivery;
use Forumwright\Members\Anonymizer;
use Forumwright\Members\Connections;
use Forumwright\Members\EmailAddress;
use Forumwright\Members\Payers;
use Forumwright\Members\Zones;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/**
 * One member, everything in one place: who they are, their roles and trust, what happened (staff actions,
 * reports, sign-ins), notes only staff see, and every action, each checked against rank.
 *
 * @property-read User $record
 */
final class MemberConsole extends Page
{
    use InteractsWithRecord;

    protected static string $resource = MembersResource::class;

    protected string $view = 'forumwright::admin.member-console';

    public string $note = '';

    public string $giveRoleId = '';

    public string $giveUntil = '';

    public string $suspendReason = '';

    public bool $endPayments = false;

    public string $trustLevel = '0';

    public bool $trustLock = false;

    public string $newEmail = '';

    public string $addLabelId = '';

    public string $linkHandle = '';

    public string $linkLabelId = '';

    /** For a label that reads differently from each side: is the label this member ("me") or the other one? */
    public string $linkSubject = 'other';

    public function mount(int|string $record): void
    {
        $member = $this->resolveRecord($record);
        abort_unless($member instanceof User && $member->anonymized_at === null, 404);
        $this->record = $member;
        $this->trustLevel = (string) $member->trust_level;
        $this->trustLock = $member->trust_locked;
    }

    public static function canAccess(array $parameters = []): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'moderate.members');
    }

    public function getTitle(): string
    {
        return $this->record->display_name;
    }

    public function getBreadcrumbs(): array
    {
        return [MembersResource::getUrl() => 'Members', $this->record->display_name];
    }

    protected function getHeaderActions(): array
    {
        $u = $this->record;

        return [
            Action::make('message')->label('Message')->color('gray')->visible($u->isWaiting() && MembersResource::mayActOn($u) && $this->mayMessage())->url(route('forumwright.messages.new', ['to' => $u->handle]), shouldOpenInNewTab: true),
            Action::make('profile')->label('Profile')->color('gray')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->visible($u->email_verified_at !== null)->url($u->profileUrl(), shouldOpenInNewTab: true),
        ];
    }

    /** Would a message from the signed-in admin get through? If not, there's no button that leads nowhere. */
    private function mayMessage(): bool
    {
        return once(fn () => ! $this->me()->is($this->record) && app(Messenger::class)->whyNot($this->me(), $this->record) === null);
    }

    public function approve(): void
    {
        $this->act(fn () => app(Approvals::class)->approve($this->me(), $this->record), 'Approved.');
    }

    /** What they answered when they joined. */
    public function deleteAnswers(): void
    {
        $this->act(fn () => app(Answers::class)->delete($this->me(), $this->record), 'Deleted.');
    }

    public function giveRole(): void
    {
        $role = Role::query()->find((int) $this->giveRoleId);
        if ($role === null) {
            $this->addError('giveRoleId', 'Pick a role.');

            return;
        }
        $until = $this->giveUntil !== '' ? app(Zones::class)->dayEnds($this->giveUntil) : null;
        if ($until !== null && $until->isPast()) {
            $this->addError('giveUntil', 'Pick a date in the future, or leave it empty.');

            return;
        }
        $this->act(fn () => app(RoleEditor::class)->give($this->me(), $this->record, $role, $until), "Gave {$role->name}.");
        $this->giveRoleId = '';
        $this->giveUntil = '';
    }

    public function takeRole(int $roleId): void
    {
        $role = Role::query()->findOrFail($roleId);
        $this->act(fn () => app(RoleEditor::class)->take($this->me(), $this->record, $role), "Took {$role->name} away.");
    }

    /** A one-member label (a department) on this member. */
    public function addLabel(): void
    {
        $c = app(Connections::class);
        $label = $c->labels()->get((int) $this->addLabelId);
        if ($label === null || $label->kind !== 'member') {
            $this->addError('addLabelId', 'Pick a label.');

            return;
        }
        $this->act(function () use ($c, $label) {
            $c->setMemberLabels($this->record, [...$c->memberLabels($this->record)->pluck('id')->all(), $label->id]);
            app(AuditLog::class)->record($this->me(), 'member.label_add', 'user', $this->record->id, ['label' => $label->name]);
        }, "Added {$label->name}.");
        $this->addLabelId = '';
    }

    public function removeLabel(int $labelId): void
    {
        $c = app(Connections::class);
        $label = $c->labels()->get($labelId);
        $this->act(function () use ($c, $labelId, $label) {
            $c->setMemberLabels($this->record, $c->memberLabels($this->record)->pluck('id')->reject(fn ($id) => $id === $labelId)->values()->all());
            app(AuditLog::class)->record($this->me(), 'member.label_remove', 'user', $this->record->id, ['label' => $label?->name]);
        }, 'Label removed.');
    }

    /** What this member and another are to each other, set by staff (Manager), already accepted. */
    public function setLink(): void
    {
        $c = app(Connections::class);
        $label = $c->pairLabels()->get((int) $this->linkLabelId);
        $other = User::query()->active()->fromHere()->where('handle', ltrim(trim($this->linkHandle), '@'))->first();
        if ($label === null) {
            $this->addError('linkLabelId', 'Pick a label.');

            return;
        }
        if ($other === null || $other->is($this->record)) {
            $this->addError('linkHandle', 'No other member has that username.');

            return;
        }
        if (! MembersResource::mayActOn($other)) { // it's theirs as much: on their profile, and it lets the two write to each other
            $this->addError('linkHandle', 'You can only connect members below your own role.');

            return;
        }
        try {
            $this->act(function () use ($c, $label, $other) {
                $c->adminSet($this->record, $other, $label, $this->linkSubject === 'me' ? $this->record : $other);
                app(AuditLog::class)->record($this->me(), 'member.connection_set', 'user', $this->record->id, ['label' => $label->name, 'with' => $other->id]);
            }, "Connected with {$other->display_name} as {$label->name}.");
        } catch (\DomainException $e) {
            $this->addError('linkHandle', $e->getMessage());

            return;
        }
        $this->linkHandle = '';
        $this->linkLabelId = '';
        $this->linkSubject = 'other';
    }

    public function removeLink(int $otherId): void
    {
        $other = User::query()->find($otherId);
        if ($other === null) {
            return;
        }
        if (! MembersResource::mayActOn($other)) {
            Notification::make()->title('Not allowed')->body('You can only act on members below your own role.')->danger()->send();

            return;
        }
        $this->act(function () use ($other) {
            app(Connections::class)->adminRemove($this->record, $other);
            app(AuditLog::class)->record($this->me(), 'member.connection_remove', 'user', $this->record->id, ['with' => $other->id]);
        }, 'Connection removed.');
    }

    public function saveTrust(): void
    {
        $this->act(fn () => app(TrustLevels::class)->set($this->me(), $this->record, (int) $this->trustLevel, $this->trustLock), 'Trust level saved.');
    }

    public function suspend(): void
    {
        $reason = trim($this->suspendReason);
        if ($reason === '') {
            $this->addError('suspendReason', 'Say why: the member sees this.');

            return;
        }
        $this->act(fn () => MembersResource::suspend($this->record, mb_substr($reason, 0, 500), $this->endPayments), 'Suspended.');
        $this->suspendReason = '';
        $this->endPayments = false;
    }

    /** Suspended a while ago, and still paying. */
    public function endMemberships(): void
    {
        $this->act(function () {
            abort_if($this->record->suspended_at === null, 403);
            app(Payers::class)->end($this->me(), $this->record);
        }, 'Their memberships ended.');
    }

    public function unsuspend(): void
    {
        $this->act(function () {
            $this->record->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
            app(AuditLog::class)->record($this->me(), 'member.unsuspend', 'user', $this->record->id);
        }, 'Suspension lifted.');
    }

    public function confirmEmail(): void
    {
        $this->act(function () {
            $this->record->markEmailAsVerified();
            app(AuditLog::class)->record($this->me(), 'member.confirm_email', 'user', $this->record->id);
        }, 'Email marked confirmed.');
    }

    /** Their address bounced, or they marked us as spam: write to them again. */
    public function emailAgain(): void
    {
        $this->act(function () {
            app(Delivery::class)->tryAgain($this->record);
            $reports = app(BounceReports::class);
            $held = ! $reports->release($this->record->email);
            app(AuditLog::class)->record($this->me(), 'member.email_again', 'user', $this->record->id);
            if ($held) {
                Notification::make()->title('Their address may still be held')->body($reports->stillHeld($this->record->email))->warning()->persistent()->send();
            }
        }, 'We’ll email them again.');
    }

    /** A new address is the way into an account: only for people who run the site, and never to one that can do more than they can. */
    private function addressIsNotTheirs(): ?string
    {
        $access = app(AccessResolver::class);
        if (! $access->can($this->me(), 'settings.manage')) {
            return __('forumwright::access.address_needs_admin');
        }
        $more = array_unique(array_merge(...$access->rolesFor($this->record)->map(fn (Role $r) => $access->beyond($this->me(), $r))->all()));

        return $more === [] ? null : __('forumwright::access.address_beyond', ['list' => mb_strtolower(implode(', ', $more))]);
    }

    public function changeAddress(): void
    {
        if (($why = $this->addressIsNotTheirs()) !== null) {
            Notification::make()->title('Not allowed')->body($why)->danger()->send();

            return;
        }
        $this->act(function () {
            app(EmailAddress::class)->set($this->me(), $this->record, $this->newEmail);
            $this->newEmail = '';
        }, 'Changed. We sent the new address a link to confirm it.');
    }

    /** For the owner only, and only for someone below them: the second step and the password go, and the member gets a link. */
    public function resetTwoFactorAction(): Action
    {
        $name = $this->record->display_name;

        return Action::make('resetTwoFactor')->label('Reset two-factor sign-in')->size('sm')->visible(fn (): bool => $this->mayReset())
            ->modalHeading('Reset '.$name.'’s two-factor sign-in?')->modalWidth('lg')->modalSubmitActionLabel('Reset it')->color('danger')->outlined()
            ->modalContent(fn () => view('forumwright::admin.reset-two-factor', ['name' => $name, 'email' => $this->record->email, 'since' => $this->addressSince()]))
            ->schema([TextInput::make('password')->label('Your own password')->password()->revealable()->required()->maxLength(1000)->autocomplete('current-password')])
            ->action(function (array $data, Action $action): void {
                abort_unless($this->mayReset(), 403);
                $key = 'reset-two-factor:'.$this->me()->id;
                $wrong = fn (string $why) => throw ValidationException::withMessages(['mountedActions.0.data.password' => $why]);
                if (RateLimiter::tooManyAttempts($key, 5)) {
                    $wrong(__('forumwright::auth.throttle', ['seconds' => RateLimiter::availableIn($key)]));
                }
                RateLimiter::hit($key, 300);
                if (! Hash::check((string) $data['password'], $this->me()->getAuthPassword())) {
                    $wrong(__('forumwright::members.email_wrong_password'));
                }
                RateLimiter::clear($key);
                $done = app(ResetSecondStep::class)->byOwner($this->me(), $this->record);
                $this->record->refresh();
                Notification::make()->title($done ? 'Two-factor sign-in was reset' : 'There was nothing to reset')
                    ->body($done ? 'We’re emailing them a link to choose a new password.' : null)->success()->send();
            });
    }

    private function mayReset(): bool
    {
        return MembersResource::mayActOn($this->record) && BackupsAdmin::isOwner($this->me()) && $this->record->email_problem !== 'gone' && app(TwoFactor::class)->on($this->record);
    }

    /** When their address changed not long ago, someone else may have done it. */
    private function addressSince(): ?Carbon
    {
        $at = collect([$this->record->email_verified_at, DB::table('audit_log')->where('action', 'member.email_change')->where('about_id', $this->record->id)->max('created_at')])
            ->filter()->map(fn ($at) => Carbon::parse($at))->max();

        return $at instanceof Carbon && $at->greaterThan(now()->subDays(30)) ? Zones::atSite($at) : null;
    }

    public function signOutEverywhere(): void
    {
        $this->act(function () {
            app(WayIn::class)->signOutEverywhere($this->record);
            $this->record->forceFill(['remember_token' => null])->save();
            event(new SignedOutElsewhere($this->record));
            app(AuditLog::class)->record($this->me(), 'member.sign_out', 'user', $this->record->id);
        }, 'Signed out everywhere.');
    }

    public function addNote(): void
    {
        $body = trim($this->note);
        if ($body === '') {
            return;
        }
        $this->act(function () use ($body) {
            DB::table('member_notes')->insert(['user_id' => $this->record->id, 'author_id' => $this->me()->id, 'body' => mb_substr($body, 0, 2000), 'created_at' => now()]);
            $this->note = '';
            app(AuditLog::class)->record($this->me(), 'member.note', 'user', $this->record->id);
        }, 'Note saved.');
    }

    public function deleteMember(): mixed
    {
        if (! MembersResource::mayActOn($this->record)) {
            Notification::make()->title('Not allowed')->body('You can only act on members below your own role.')->danger()->send();

            return null;
        }
        app(AuditLog::class)->record($this->me(), 'member.delete', 'user', $this->record->id);
        app(Anonymizer::class)->anonymize($this->record);
        Notification::make()->title('Member deleted.')->success()->send();

        return $this->redirect(MembersResource::getUrl());
    }

    protected function getViewData(): array
    {
        $u = $this->record;
        $access = app(AccessResolver::class);
        $roles = $access->rolesFor($u);
        $assigned = DB::table('role_user')->where('user_id', $u->id)->pluck('expires_at', 'role_id');

        // Somebody at or above one's own rank: no address, sign-ins, IP addresses, notes or reports.
        $open = MembersResource::maySeeRecord($u);
        $sessions = WayIn::sessions()->where('user_id', $open ? $u->id : 0)->orderByDesc('last_activity')->limit(5)->get(['ip_address', 'user_agent', 'last_activity']);
        $ips = $sessions->pluck('ip_address')->filter()->unique()->values();
        $sameIp = $ips->isEmpty() ? 0 : (int) WayIn::sessions()->whereIn('ip_address', $ips->all())->where('user_id', '!=', $u->id)->whereNotNull('user_id')->distinct()->count('user_id');

        $timeline = collect();
        foreach (app(Trail::class)->lines($this->me(), DB::table('audit_log')->where('about_id', $u->id)->orderByDesc('id')->limit(15)->get()) as $line) {
            $timeline->push(['key' => $line['id'], 'at' => $line['at'], 'tone' => $line['bad'] ? 'bad' : 'staff', 'say' => $line['say'], 'more' => $line['more']]);
        }
        if ($u->email_verified_at) {
            $timeline->push(['key' => 'confirmed', 'at' => $u->email_verified_at, 'tone' => 'good', 'say' => ['Confirmed their email'], 'more' => null]);
        }
        if ($u->created_at) {
            $timeline->push(['key' => 'joined', 'at' => $u->created_at, 'tone' => 'plain', 'say' => ['Joined'], 'more' => null]);
        }

        $reports = DB::table('reports')->where('subject_user_id', $open ? $u->id : 0)->orderByDesc('id')->limit(5)->get(['reason', 'status', 'created_at']);
        $openReports = (int) DB::table('reports')->where('subject_user_id', $open ? $u->id : 0)->where('status', 'open')->count();
        $notes = DB::table('member_notes')->where('member_notes.user_id', $open ? $u->id : 0)
            ->leftJoin('users as authors', 'authors.id', '=', 'member_notes.author_id')
            ->orderByDesc('member_notes.id')->limit(20)->get(['member_notes.body', 'member_notes.created_at', 'authors.display_name as author']);

        $c = app(Connections::class);
        $links = $c->enabled() ? $c->people($u)->limit(30)->get() : collect();

        $online = $sessions->isNotEmpty() && (int) $sessions->first()->last_activity > now()->subMinutes(5)->getTimestamp();

        return [
            'hero' => $this->hero($u, $online, $openReports, $sameIp, $open),
            'closed' => ! $open,
            'elsewhere' => app(SentNotes::class)->count($this->record),
            'u' => $u,
            'joining' => app(Answers::class)->of($this->me(), $u),
            'connectionsOn' => $c->enabled(),
            'memberLabels' => $c->enabled() ? $c->memberLabels($u) : collect(),
            'memberLabelChoices' => $c->labels()->where('kind', 'member'),
            'pairLabels' => $c->pairLabels(),
            'allLabels' => $c->labels(),
            'links' => $links,
            'linkTotal' => $c->enabled() ? array_sum($c->counts($u)) : 0,
            'roles' => $roles,
            'assigned' => $assigned,
            'mayReset' => $this->mayReset(),
            'twoFactor' => BackupsAdmin::isOwner($this->me()) ? app(TwoFactor::class)->on($u) : null,
            'canAct' => MembersResource::mayActOn($u), 'canMessage' => $this->mayMessage(),
            'canChangeEmail' => MembersResource::mayActOn($u) && $this->addressIsNotTheirs() === null,
            'grantable' => MembersResource::grantableRoles($u),
            'removable' => MembersResource::removableRoles($u)->pluck('id')->all(),
            'progress' => $u->trust_level === 0 ? app(TrustLevels::class)->progressToOne($u) : [],
            'timeline' => $timeline->sortByDesc('at')->values(),
            'allOfIt' => WhoDidWhat::canAccess() ? WhoDidWhat::getUrl(['about' => '@'.$u->handle]) : null,
            'sessions' => $sessions,
            'reports' => $reports,
            'openReports' => $openReports,
            'sameIp' => $sameIp,
            'notes' => $notes,
            'counts' => [
                'messages' => (int) DB::table('messages')->where('user_id', $u->id)->count(),
                'conversations' => (int) DB::table('conversation_participants')->where('user_id', $u->id)->count(),
                'blockedBy' => (int) DB::table('user_blocks')->where('blocked_id', $u->id)->count(),
            ],
        ];
    }

    private function act(\Closure $do, string $done): void
    {
        if (! MembersResource::mayActOn($this->record)) {
            Notification::make()->title('Not allowed')->body('You can only act on members below your own role.')->danger()->send();

            return;
        }
        try {
            $do();
            $this->record->refresh();
            app(AccessResolver::class)->flush();
            Notification::make()->title($done)->success()->send();
        } catch (AuthorizationException $e) {
            Notification::make()->title('Not allowed')->body($e->getMessage())->danger()->send();
        } catch (ValidationException $e) {
            Notification::make()->title('Not allowed')->body((string) collect($e->errors())->flatten()->first())->danger()->send();
        }
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }

    private function hero(User $u, bool $online, int $openReports, int $sameIp, bool $open): Hero
    {
        $face = $u->avatar_path ? '<img src="'.e($u->avatarUrl()).'" alt="">' : e($u->initials());
        $rings = [['v' => $u->trust_level, 't' => $u->trust_locked ? 'trust level, locked' : 'trust level']];
        if ($openReports > 0) {
            $rings[] = ['v' => Hero::short($openReports), 'c' => 'wait', 't' => $openReports === 1 ? 'open report' : 'open reports'];
        }
        if ($sameIp > 0) {
            $rings[] = ['v' => Hero::short($sameIp), 'c' => 'wait', 't' => $sameIp === 1 ? 'shares its IP' : 'share its IP'];
        }
        if ($u->email_problem) {
            $rings[] = ['icon' => 'envelope', 'c' => 'wait', 't' => $u->email_problem === 'gone' ? 'email bounces' : 'marked us as spam'];
        }

        return new Hero('people', new HtmlString('<span class="fh-face">'.$face.'</span>'), $u->display_name,
            new HtmlString('<bdi dir="ltr">'.e('@'.$u->handle).'</bdi> · joined '.e($u->created_at?->diffForHumans()).($open ? ' · <bdi dir="ltr">'.e($u->email).'</bdi>' : '')),
            match (true) {
                $u->suspended_at !== null => ['off', 'Suspended'],
                $u->awaiting_approval_at !== null => ['wait', 'Needs approval'],
                $u->email_verified_at === null => ['off', 'Email not confirmed'],
                default => ['ok', $online ? 'Online now' : 'Active'],
            },
            $rings, cover: $u->banner_path ? $u->bannerUrl() : null, tint: $u->cover_color);
    }
}
