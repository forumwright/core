<?php

namespace Forumwright\Admin\Resources\Members\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Access\AuditLog;
use Forumwright\Access\RoleEditor;
use Forumwright\Access\TrustLevels;
use Forumwright\Admin\Hero;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Federation\SentNotes;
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
            Action::make('message')->label('Message')->color('gray')->visible($u->awaiting_approval_at !== null && MembersResource::mayActOn($u) && $this->mayMessage())->url(route('forumwright.messages.new', ['to' => $u->handle]), shouldOpenInNewTab: true),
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
        $this->act(function () use ($c, $label, $other) {
            $c->adminSet($this->record, $other, $label, $this->linkSubject === 'me' ? $this->record : $other);
            app(AuditLog::class)->record($this->me(), 'member.connection_set', 'user', $this->record->id, ['label' => $label->name, 'with' => $other->id]);
        }, "Connected with {$other->display_name} as {$label->name}.");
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

    public function signOutEverywhere(): void
    {
        $this->act(function () {
            DB::table('sessions')->where('user_id', $this->record->id)->delete();
            $this->record->forceFill(['remember_token' => null])->save();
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

        $sessions = DB::table('sessions')->where('user_id', $u->id)->orderByDesc('last_activity')->limit(5)->get(['ip_address', 'user_agent', 'last_activity']);
        $ips = $sessions->pluck('ip_address')->filter()->unique()->values();
        $sameIp = $ips->isEmpty() ? 0 : (int) DB::table('sessions')->whereIn('ip_address', $ips->all())->where('user_id', '!=', $u->id)->whereNotNull('user_id')->distinct()->count('user_id');

        $audit = DB::table('audit_log')->where('subject_type', 'user')->where('subject_id', $u->id)->orderByDesc('id')->limit(15)->get();
        $actors = DB::table('users')->whereIn('id', $audit->pluck('actor_id')->filter()->unique()->all())->pluck('display_name', 'id');
        $timeline = collect();
        foreach ($audit as $row) {
            $details = json_decode((string) $row->details, true) ?: [];
            $timeline->push(['at' => Carbon::parse($row->created_at), 'tone' => str_contains($row->action, 'suspend') || str_contains($row->action, 'delete') ? 'bad' : 'staff',
                'text' => self::describe((string) $row->action, $details), 'by' => $row->actor_id ? ($actors[$row->actor_id] ?? 'Someone') : 'The site']);
        }
        if ($u->email_verified_at) {
            $timeline->push(['at' => $u->email_verified_at, 'tone' => 'good', 'text' => 'Confirmed their email', 'by' => null]);
        }
        if ($u->created_at) {
            $timeline->push(['at' => $u->created_at, 'tone' => 'plain', 'text' => 'Joined', 'by' => null]);
        }

        $reports = DB::table('reports')->where('subject_user_id', $u->id)->orderByDesc('id')->limit(5)->get(['reason', 'status', 'created_at']);
        $openReports = (int) DB::table('reports')->where('subject_user_id', $u->id)->where('status', 'open')->count();
        $notes = DB::table('member_notes')->where('member_notes.user_id', $u->id)
            ->leftJoin('users as authors', 'authors.id', '=', 'member_notes.author_id')
            ->orderByDesc('member_notes.id')->limit(20)->get(['member_notes.body', 'member_notes.created_at', 'authors.display_name as author']);

        $c = app(Connections::class);
        $links = $c->enabled() ? $c->people($u)->limit(30)->get() : collect();

        $online = $sessions->isNotEmpty() && (int) $sessions->first()->last_activity > now()->subMinutes(5)->getTimestamp();

        return [
            'hero' => $this->hero($u, $online, $openReports, $sameIp),
            'elsewhere' => app(SentNotes::class)->count($this->record),
            'u' => $u,
            'connectionsOn' => $c->enabled(),
            'memberLabels' => $c->enabled() ? $c->memberLabels($u) : collect(),
            'memberLabelChoices' => $c->labels()->where('kind', 'member'),
            'pairLabels' => $c->pairLabels(),
            'allLabels' => $c->labels(),
            'links' => $links,
            'linkTotal' => $c->enabled() ? array_sum($c->counts($u)) : 0,
            'roles' => $roles,
            'assigned' => $assigned,
            'canAct' => MembersResource::mayActOn($u), 'canMessage' => $this->mayMessage(),
            'canChangeEmail' => MembersResource::mayActOn($u) && $this->addressIsNotTheirs() === null,
            'grantable' => MembersResource::grantableRoles($u),
            'removable' => MembersResource::removableRoles($u)->pluck('id')->all(),
            'progress' => $u->trust_level === 0 ? app(TrustLevels::class)->progressToOne($u) : [],
            'timeline' => $timeline->sortByDesc('at')->values(),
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

    /** @param array<string, mixed> $d */
    private static function describe(string $action, array $d): string
    {
        return match ($action) {
            'member.role_give' => 'Given the '.($d['role'] ?? '?').' role'.(! empty($d['expires_at']) ? ' until '.Zones::atSite($d['expires_at'])?->isoFormat('LL') : ''),
            'member.role_take' => 'The '.($d['role'] ?? '?').' role was taken away',
            'member.trust' => 'Trust level set to '.($d['level'] ?? '?').(! empty($d['locked']) ? ' (locked)' : ''),
            'member.suspend' => 'Suspended: '.($d['reason'] ?? ''),
            'member.unsuspend' => 'Suspension lifted',
            'member.approve' => 'Approved',
            'member.held' => 'Held for approval',
            'member.confirm_email' => 'Email marked confirmed by staff',
            'member.email_again' => 'We started emailing them again',
            'member.email_change' => 'Their email was changed by staff',
            'member.sign_out' => 'Signed out everywhere',
            'member.label_add' => 'Given the '.($d['label'] ?? '?').' label',
            'member.label_remove' => 'The '.($d['label'] ?? '?').' label was taken away',
            'member.connection_set' => 'Connected with @'.($d['with'] ?? '?').' as '.($d['label'] ?? '?').' by staff',
            'member.connection_remove' => 'Connection with @'.($d['with'] ?? '?').' removed by staff',
            default => $action,
        };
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

    private function hero(User $u, bool $online, int $openReports, int $sameIp): Hero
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
            new HtmlString('<bdi dir="ltr">'.e('@'.$u->handle).'</bdi> · joined '.e($u->created_at?->diffForHumans()).' · <bdi dir="ltr">'.e($u->email).'</bdi>'),
            match (true) {
                $u->suspended_at !== null => ['off', 'Suspended'],
                $u->awaiting_approval_at !== null => ['wait', 'Needs approval'],
                $u->email_verified_at === null => ['off', 'Email not confirmed'],
                default => ['ok', $online ? 'Online now' : 'Active'],
            },
            $rings, cover: $u->banner_path ? $u->bannerUrl() : null, tint: $u->cover_color);
    }
}
